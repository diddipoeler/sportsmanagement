<?php
/**
 * Joomla 5/6 setup service for individual Golf/Billard match rows.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Creates the historical five Golf/Billard single rows from numbered starters. */
final class IndividualMatchGolfSetupService
{
    /**
     * Create the golf and billiards individual-match setup service.
     * Stores the Joomla database driver used to read the nominated starters and create the corresponding five possible single games.
     *
     * @param DatabaseInterface $db Joomla database driver.
     * @return void
     */
    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Create up to five golf or billiards singles from home and away shirt numbers.
     * Checks the fixture identifiers, returns early when any singles already exist, then pairs shirt numbers one through five in a transaction and records the administrator and modification timestamp.
     *
     * @param int $matchId Parent fixture identifier.
     * @param int $roundId Round containing the fixture.
     * @param int $homeTeamId Home project-team identifier.
     * @param int $awayTeamId Away project-team identifier.
     * @param int $userId Administrator creating the rows.
     * @param string $modified SQL modification date for inserted games.
     * @return bool Whether existing rows are sufficient or setup completed successfully.
     * @throws \RuntimeException When a database insert returns failure; the transaction is rolled back.
     */
    public function ensureSingles(
        int $matchId,
        int $roundId,
        int $homeTeamId,
        int $awayTeamId,
        int $userId,
        string $modified
    ): bool {
        if ($matchId <= 0 || $roundId <= 0 || $homeTeamId <= 0 || $awayTeamId <= 0 || $homeTeamId === $awayTeamId) {
            return false;
        }

        // Preserve the administrator's historical initial-setup-only behaviour.
        $this->createSingles($matchId, $roundId, $homeTeamId, $awayTeamId, $userId, $modified, true);

        return true;
    }

    /**
     * Fill missing numbered Golf/Billard singles for a verified project fixture.
     * Resolve sport, round and both project teams from trusted persistence, never
     * from posted participant or team identifiers. Existing games are not changed.
     *
     * @param int $projectId Authorised project identifier.
     * @param int $matchId Authorised parent match identifier.
     * @param int $userId Authenticated editor.
     * @param string $modified UTC SQL modification timestamp.
     * @return int Number of newly inserted games.
     */
    public function ensureProjectSingles(int $projectId, int $matchId, int $userId, string $modified): int
    {
        if ($projectId <= 0 || $matchId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Invalid individual match setup context.');
        }

        $db = $this->db;
        $query = $db->createQuery()
            ->select(['m.id', 'm.round_id', 'm.projectteam1_id', 'm.projectteam2_id', 'st.name AS sport_name'])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON r.id = m.round_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON p.id = r.project_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON st.id = p.sports_type_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON pt1.id = m.projectteam1_id AND pt1.project_id = p.id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON pt2.id = m.projectteam2_id AND pt2.project_id = p.id')
            ->where('m.id = :matchId')
            ->where('p.id = :projectId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $match = $db->setQuery($query, 0, 1)->loadObject();

        if (!$match || (int) $match->id !== $matchId
            || $match->sport_name !== 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD'
            || (int) $match->round_id <= 0 || (int) $match->projectteam1_id <= 0
            || (int) $match->projectteam2_id <= 0 || (int) $match->projectteam1_id === (int) $match->projectteam2_id) {
            throw new \RuntimeException('Fixture is not a valid Golf/Billard match.');
        }

        return $this->createSingles(
            $matchId, (int) $match->round_id, (int) $match->projectteam1_id,
            (int) $match->projectteam2_id, $userId, $modified, false
        );
    }

    /**
     * Create only eligible numbered games under the same fixture transaction.
     * Serialises this setup on the parent fixture row on transactional engines
     * such as the supported MySQL/MariaDB InnoDB installation.
     * @param int $matchId Parent fixture.
     * @param int $roundId Actual round.
     * @param int $homeTeamId Actual home project team.
     * @param int $awayTeamId Actual away project team.
     * @param int $userId Editor.
     * @param string $modified UTC SQL modification time.
     * @param bool $onlyEmpty Preserve initial-only administrator behaviour.
     * @return int Number of inserted games.
     */
    private function createSingles(
        int $matchId, int $roundId, int $homeTeamId, int $awayTeamId,
        int $userId, string $modified, bool $onlyEmpty
    ): int {
        $db = $this->db;
        $db->transactionStart();

        try {
            // Fixed SQL lock clause, quoted identifiers and validated integer IDs.
            // Joomla's portable query builder has no MySQL FOR UPDATE method.
            $lock = 'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__sportsmanagement_match')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $matchId
                . ' AND ' . $db->quoteName('round_id') . ' = ' . $roundId
                . ' AND ' . $db->quoteName('projectteam1_id') . ' = ' . $homeTeamId
                . ' AND ' . $db->quoteName('projectteam2_id') . ' = ' . $awayTeamId . ' FOR UPDATE';
            if ((int) $db->setQuery($lock)->loadResult() !== $matchId) {
                throw new \RuntimeException('Individual match context changed before setup.');
            }

            $existing = $this->existingGames($matchId);
            if ($onlyEmpty && $existing !== []) {
                $db->transactionCommit();
                return 0;
            }

            $occupied = [];
            foreach ($existing as $game) {
                $number = (string) ($game->match_number ?? '');
                if (preg_match('/^0*[1-5]$/D', $number) === 1) {
                    $occupied[(int) $number] = true;
                }
            }

            $home = $this->startersByShirtNumber($homeTeamId, $matchId);
            $away = $this->startersByShirtNumber($awayTeamId, $matchId);
            $created = 0;
            for ($number = 1; $number <= 5; $number++) {
                if (isset($occupied[$number]) || !isset($home[$number], $away[$number])
                    || $home[$number] === $away[$number]) {
                    continue;
                }

                $row = (object) [
                    'match_id' => $matchId,
                    'round_id' => $roundId,
                    'match_number' => (string) $number,
                    'match_type' => 'SINGLE',
                    'summary' => '',
                    'preview' => '',
                    'projectteam1_id' => $homeTeamId,
                    'projectteam2_id' => $awayTeamId,
                    'teamplayer1_id' => $home[$number],
                    'teamplayer2_id' => $away[$number],
                    'published' => 1,
                    'modified' => $modified,
                    'modified_by' => $userId,
                ];
                if (!$db->insertObject('#__sportsmanagement_match_single', $row)) {
                    throw new \RuntimeException('Unable to create individual golf match.');
                }
                ++$created;
            }

            $db->transactionCommit();

            return $created;
        } catch (\Throwable $e) {
            try {
                $db->transactionRollback();
            } catch (\Throwable) {
                // Preserve the original failure for the caller's private logging.
            }

            throw $e;
        }
    }

    /**
     * Return existing game numbers for the locked parent match.
     * @param int $matchId Parent fixture identifier.
     * @return array<int,object> Existing individual game numbers.
     */
    private function existingGames(int $matchId): array
    {
        $db = $this->db;
        $query = $db->createQuery()
            ->select($db->quoteName('match_number'))
            ->from($db->quoteName('#__sportsmanagement_match_single'))
            ->where($db->quoteName('match_id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    /**
     * Load the starting lineup indexed by shirt numbers one through five.
     * Joins match-player entries to the nominated project-team roster, excludes substitutes and returns the season-team-person IDs keyed by shirt number.
     *
     * @param int $projectTeamId Project-team identifier to inspect.
     * @param int $matchId Parent fixture identifier.
     * @return array<int,int> Starter person IDs indexed by shirt number.
     */
    private function startersByShirtNumber(int $projectTeamId, int $matchId): array
    {
        $db = $this->db;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('mp.teamplayer_id'),
                $db->quoteName('mp.trikot_number'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp') . ' ON tp.id = mp.teamplayer_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = tp.team_id AND st.season_id = tp.season_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->where($db->quoteName('pt.id') . ' = :projectTeamId')
            ->where($db->quoteName('mp.match_id') . ' = :matchId')
            ->where($db->quoteName('mp.came_in') . ' = 0')
            ->where($db->quoteName('mp.trikot_number') . ' BETWEEN 1 AND 5')
            ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':matchId', $matchId, ParameterType::INTEGER);
        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $result = [];

        foreach ($rows as $row) {
            $number = (int) $row->trikot_number;
            $player = (int) $row->teamplayer_id;
            if ($number < 1 || $number > 5 || $player <= 0) {
                continue;
            }
            // Ambiguous shirt numbers must never silently select a different player.
            if (array_key_exists($number, $result) && $result[$number] !== $player) {
                $result[$number] = null;
            } else {
                $result[$number] = $player;
            }
        }

        return array_filter($result, static fn (?int $player): bool => $player !== null);
    }
}
