<?php
/**
 * Native Joomla 5/6 administrator CRUD service for individual match rows.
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

/** Administrator CRUD operations for individual match rows. */
final class IndividualMatchAdminService
{
    /**
     * Create the individual-match writer using Joomla's database abstraction.
     * Retains the database dependency used by inserted singles, state changes and transactional deletions.
     *
     * @param DatabaseInterface $db Joomla database driver.
     * @return void
     */
    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Insert a matrix pairing for a verified fixture and its eligible team rosters.
     * Existing pairs are successful no-ops; fixture context and date come from persistence.
     * @param array $data Submitted project, fixture and player identifiers.
     * @return bool Whether creation or an existing pairing succeeded.
     */
    public function addMatch(array $data): bool
    {
        $fixture = $this->fixture($data);
        $home = self::positiveId($data['teamplayer1_id'] ?? null);
        $away = self::positiveId($data['teamplayer2_id'] ?? null);

        if (!$fixture || !$home || !$away || $home === $away) {
            return false;
        }

        return $this->transaction(function () use ($fixture, $home, $away): bool {
            $this->lockFixture($fixture);
            [$homeRoster, $awayRoster] = $this->rosters($fixture);
            if (!isset($homeRoster[$home], $awayRoster[$away])) {
                return false;
            }
            if ($this->pairExists($fixture, $home, $away)) {
                return true;
            }

            $row = (object) [
                'match_date' => (string) ($fixture->match_date ?? ''),
                'projectteam1_id' => (int) $fixture->projectteam1_id,
                'projectteam2_id' => (int) $fixture->projectteam2_id,
                'match_id' => (int) $fixture->id,
                'teamplayer1_id' => $home,
                'teamplayer2_id' => $away,
                'published' => 1,
                'round_id' => (int) $fixture->round_id,
            ];
            if (!$this->db->insertObject('#__sportsmanagement_match_single', $row)) {
                throw new \RuntimeException('Individual match insertion failed.');
            }
            return true;
        });
    }

    /**
     * Insert one historical numbered pairing for an already authorised project.
     *
     * The fixture supplies the stored teams, round and date; submitted teams
     * only confirm that context. The same parent lock as the native edit and
     * generation services prevents duplicate or conflicting numbered games.
     * @param array $data Project, match, player, team and numbered game context.
     * @param int $modifiedBy Authenticated user.
     * @param string $modified SQL timestamp.
     * @return bool Whether the requested pairing exists or was inserted.
     */
    public function insertNumberedMatch(array $data, int $modifiedBy, string $modified): bool
    {
        $projectId = self::positiveId($data['project_id'] ?? null);
        $matchId = self::positiveId($data['match_id'] ?? null);
        $number = self::positiveId($data['match_number'] ?? null);
        $home = self::positiveId($data['teamplayer1_id'] ?? null);
        $away = self::positiveId($data['teamplayer2_id'] ?? null);
        $homeTeam = self::positiveId($data['projectteam1_id'] ?? null);
        $awayTeam = self::positiveId($data['projectteam2_id'] ?? null);

        if (!$projectId || !$matchId || !$number || !$home || !$away
            || !$homeTeam || !$awayTeam || $home === $away || $homeTeam === $awayTeam || $modifiedBy <= 0) {
            return false;
        }

        $fixture = $this->fixture($data);
        if (!$fixture || $homeTeam !== (int) $fixture->projectteam1_id
            || $awayTeam !== (int) $fixture->projectteam2_id) {
            return false;
        }

        return $this->transaction(function () use ($fixture, $projectId, $matchId, $number, $home, $away, $homeTeam, $awayTeam, $modifiedBy, $modified): bool {
            $this->lockFixture($fixture);
            $roster = new IndividualMatchRosterReadService($this->db);
            $homeRoster = $roster->registeredPlayerIds($projectId, (int) $fixture->season_id, $homeTeam);
            $awayRoster = $roster->registeredPlayerIds($projectId, (int) $fixture->season_id, $awayTeam);
            if (!isset($homeRoster[$home], $awayRoster[$away])) {
                return false;
            }

            $existing = (new IndividualMatchViewService($this->db))->getSingleMatches($matchId);
            $same = 0;
            foreach ($existing as $game) {
                if (self::positiveId($game->match_number ?? null) !== $number) {
                    continue;
                }
                if ((int) $game->projectteam1_id !== $homeTeam || (int) $game->projectteam2_id !== $awayTeam
                    || (int) $game->teamplayer1_id !== $home || (int) $game->teamplayer2_id !== $away) {
                    return false;
                }
                ++$same;
            }
            if ($same > 0) {
                return $same === 1;
            }

            $row = (object) [
                'match_id' => $matchId,
                'match_number' => (string) $number,
                'round_id' => (int) $fixture->round_id,
                'match_date' => (string) ($fixture->match_date ?? ''),
                'projectteam1_id' => $homeTeam,
                'projectteam2_id' => $awayTeam,
                'teamplayer1_id' => $home,
                'teamplayer2_id' => $away,
                'published' => 1,
                'modified' => $modified,
                'modified_by' => $modifiedBy,
            ];
            if (!$this->db->insertObject('#__sportsmanagement_match_single', $row)) {
                throw new \RuntimeException('Numbered individual match insertion failed.');
            }

            return true;
        });
    }

    /**
     * Generate verified pairings as one atomic batch.
     * Validates aligned arrays, fixture scope and both eligible team rosters before inserting;
     * skips existing combinations and rolls back all new games on a database failure.
     * @param array $data Submitted fixture and pairing arrays.
     * @param int $modifiedBy Authenticated administrator.
     * @param string $modified SQL timestamp.
     * @return array{0:int,1:int} Inserted and rejected counts.
     */
    public function generateSingles(array $data, int $modifiedBy, string $modified): array
    {
        $home = $data['teamplayer1_id'] ?? [];
        $away = $data['teamplayer2_id'] ?? [];
        $types = $data['match_type'] ?? [];
        if (!is_array($home) || !is_array($away) || !is_array($types) || count($home) > 500
            || array_keys($home) !== array_keys($away) || array_keys($home) !== array_keys($types)) {
            throw new \InvalidArgumentException('Invalid individual match pairings.', 400);
        }

        if (!$home) {
            return [0, 0];
        }

        $fixture = $this->fixture($data);
        if (!$fixture || $modifiedBy <= 0) {
            return [0, count($home)];
        }

        return $this->transaction(function () use ($fixture, $home, $away, $types, $modifiedBy, $modified): array {
            $this->lockFixture($fixture);
            [$homeRoster, $awayRoster] = $this->rosters($fixture);
            $pairs = [];
            foreach ($home as $index => $value) {
                $homeId = self::positiveId($value);
                $awayId = self::positiveId($away[$index]);
                $type = $types[$index];
                if (!$homeId || !$awayId || $homeId === $awayId
                    || !isset($homeRoster[$homeId], $awayRoster[$awayId])
                    || !in_array($type, ['SINGLE', 'DOUBLE'], true)) {
                    // Reject the whole submitted pairing card, never silently shift player arrays.
                    return [0, count($home)];
                }
                $pairs[] = [$homeId, $awayId, $type];
            }

            $inserted = 0;
            foreach ($pairs as [$homeId, $awayId, $type]) {
                if ($this->pairExists($fixture, $homeId, $awayId)) {
                    continue;
                }

                $row = (object) [
                    'projectteam1_id' => (int) $fixture->projectteam1_id,
                    'projectteam2_id' => (int) $fixture->projectteam2_id,
                    'match_id' => (int) $fixture->id,
                    'teamplayer1_id' => $homeId,
                    'teamplayer2_id' => $awayId,
                    'published' => 1,
                    'match_type' => $type,
                    'round_id' => (int) $fixture->round_id,
                    'modified' => $modified,
                    'modified_by' => $modifiedBy,
                ];
                if (!$this->db->insertObject('#__sportsmanagement_match_single', $row)) {
                    throw new \RuntimeException('Individual match insertion failed.');
                }
                ++$inserted;
            }

            return [$inserted, 0];
        });
    }

    /**
     * Change publication state within the verified parent fixture only.
     * @param array $ids Selected individual-game IDs.
     * @param int $state Publication state.
     * @param array $context Parent project and match context.
     * @return bool Whether the scoped selection was updated.
     */
    public function setPublished(array $ids, int $state, array $context = []): bool
    {
        return $this->mutateSelection($ids, $context, $state ? 1 : 0);
    }

    /**
     * Delete a complete verified selection within one fixture transaction.
     * @param array $ids Selected individual-game IDs.
     * @param array $context Parent project and match context.
     * @return bool Whether the scoped selection was deleted.
     */
    public function deleteSingles(array $ids, array $context = []): bool
    {
        return $this->mutateSelection($ids, $context, null);
    }

    /**
     * Load the fixture and season from trusted persistence.
     * @param array $context Submitted parent identifiers.
     * @return object|null Verified fixture with season, or null.
     */
    private function fixture(array $context): ?object
    {
        $projectId = self::positiveId($context['project_id'] ?? null);
        $matchId = self::positiveId($context['match_id'] ?? null);
        if (!$projectId || !$matchId) {
            return null;
        }
        $reader = new IndividualMatchViewService($this->db);
        $fixture = $reader->getFixture($projectId, $matchId);
        $project = $reader->getProject($projectId);
        if (!$fixture || !$project) {
            return null;
        }
        $fixture->season_id = (int) ($project->season_id ?? 0);
        return $fixture;
    }

    /**
     * Serialize changes to individual rows belonging to one parent match.
     * @param object $fixture Verified fixture.
     * @return void
     */
    private function lockFixture(object $fixture): void
    {
        $db = $this->db;
        $lock = 'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__sportsmanagement_match')
            . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $fixture->id
            . ' AND ' . $db->quoteName('round_id') . ' = ' . (int) $fixture->round_id
            . ' AND ' . $db->quoteName('projectteam1_id') . ' = ' . (int) $fixture->projectteam1_id
            . ' AND ' . $db->quoteName('projectteam2_id') . ' = ' . (int) $fixture->projectteam2_id . ' FOR UPDATE';
        if ((int) $db->setQuery($lock)->loadResult() !== (int) $fixture->id) {
            throw new \RuntimeException('Individual match context changed before writing.');
        }
    }

    /**
     * Index eligible player registrations for both fixture teams.
     * @param object $fixture Verified fixture and season.
     * @return array{0:array<int,bool>,1:array<int,bool>} Player ID sets.
     */
    private function rosters(object $fixture): array
    {
        $reader = new IndividualMatchRosterReadService($this->db);
        $home = $reader->getProjectTeamPlayers((int) $fixture->season_id, (int) $fixture->projectteam1_id);
        $away = $reader->getProjectTeamPlayers((int) $fixture->season_id, (int) $fixture->projectteam2_id);
        $first = $second = [];
        foreach ($home as $player) {
            $first[(int) $player->season_team_person_id] = true;
        }
        foreach ($away as $player) {
            $second[(int) $player->season_team_person_id] = true;
        }
        return [$first, $second];
    }

    /**
     * Check a pairing using the trusted fixture identifiers.
     * @param object $fixture Verified parent fixture.
     * @param int $home Eligible home player.
     * @param int $away Eligible away player.
     * @return bool Whether the pair is already present.
     */
    private function pairExists(object $fixture, int $home, int $away): bool
    {
        return $this->singleExists((int) $fixture->round_id, (int) $fixture->id,
            (int) $fixture->projectteam1_id, (int) $fixture->projectteam2_id, $home, $away);
    }

    /**
     * Verify every selected child before updating or deleting any of them.
     * @param array $ids Raw individual-game selection.
     * @param array $context Parent identifiers.
     * @param int|null $state New publication state, or null for deletion.
     * @return bool Whether the complete selection was processed.
     */
    private function mutateSelection(array $ids, array $context, ?int $state): bool
    {
        if (count($ids) > 500 || !($ids = $this->normaliseIds($ids))) {
            return false;
        }
        $fixture = $this->fixture($context);
        if (!$fixture) {
            return false;
        }

        return $this->transaction(function () use ($fixture, $ids, $state): bool {
            $this->lockFixture($fixture);
            $db = $this->db;
            $matchId = (int) $fixture->id;
            $idCondition = $db->quoteName('id') . ' IN (' . implode(',', $ids) . ')';
            $scope = $db->quoteName('match_id') . ' = :parentMatchId';
            $count = $db->createQuery()
                ->select('COUNT(DISTINCT ' . $db->quoteName('id') . ')')
                ->from($db->quoteName('#__sportsmanagement_match_single'))
                ->where($idCondition)->where($scope)
                ->bind(':parentMatchId', $matchId, ParameterType::INTEGER);
            if ((int) $db->setQuery($count)->loadResult() !== count($ids)) {
                return false;
            }

            $query = $db->createQuery();
            if ($state === null) {
                $query->delete($db->quoteName('#__sportsmanagement_match_single'));
            } else {
                $query->update($db->quoteName('#__sportsmanagement_match_single'))
                    ->set($db->quoteName('published') . ' = ' . $state);
            }
            $query->where($idCondition)->where($scope)
                ->bind(':parentMatchId', $matchId, ParameterType::INTEGER);
            if ($db->setQuery($query)->execute() === false) {
                throw new \RuntimeException('Individual match selection update failed.');
            }
            return true;
        });
    }

    /**
     * Parse positive identifiers without coercing booleans, arrays or overflowing numbers.
     * @param mixed $value Submitted identifier.
     * @return int Positive ID, or zero.
     */
    public static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            return 0;
        }
        return (int) filter_var(ltrim((string) $value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    /**
     * Check whether a specific pairing is already stored for its parent match.
     * Binds match, round, project-team and player identifiers and limits the lookup to one row to avoid duplicate inserts.
     *
     * @param int $roundId Round containing the match.
     * @param int $matchId Parent match identifier.
     * @param int $projectTeam1Id Home project-team identifier.
     * @param int $projectTeam2Id Away project-team identifier.
     * @param int $homePlayerId Home player identifier.
     * @param int $awayPlayerId Away player identifier.
     * @return bool True when the exact pairing already exists.
     */
    private function singleExists(
        int $roundId,
        int $matchId,
        int $projectTeam1Id,
        int $projectTeam2Id,
        int $homePlayerId,
        int $awayPlayerId
    ): bool {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__sportsmanagement_match_single'))
            ->where($this->db->quoteName('round_id') . ' = :roundId')
            ->where($this->db->quoteName('match_id') . ' = :matchId')
            ->where($this->db->quoteName('projectteam1_id') . ' = :projectTeam1Id')
            ->where($this->db->quoteName('projectteam2_id') . ' = :projectTeam2Id')
            ->where($this->db->quoteName('teamplayer1_id') . ' = :homePlayerId')
            ->where($this->db->quoteName('teamplayer2_id') . ' = :awayPlayerId')
            ->bind(':roundId', $roundId, ParameterType::INTEGER)
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind(':projectTeam1Id', $projectTeam1Id, ParameterType::INTEGER)
            ->bind(':projectTeam2Id', $projectTeam2Id, ParameterType::INTEGER)
            ->bind(':homePlayerId', $homePlayerId, ParameterType::INTEGER)
            ->bind(':awayPlayerId', $awayPlayerId, ParameterType::INTEGER);
        $this->db->setQuery($query, 0, 1);

        return (int) $this->db->loadResult() > 0;
    }

    /**
     * Validate and deduplicate untrusted IDs used in bulk match operations.
     * Accepts integers and decimal strings (including zero-padded ones), and rejects nonpositive, malformed or overflowing values instead of letting intval() turn arrays and booleans into unrelated record IDs.
     *
     * @param array $ids Raw selection values.
     * @return array<int,int> Unique positive record identifiers.
     */
    private function normaliseIds(array $ids): array
    {
        $normalised = [];

        foreach ($ids as $candidate) {
            if (!is_int($candidate) && !is_string($candidate)) {
                continue;
            }

            $raw = trim((string) $candidate);
            if ($raw === '' || preg_match('/^[0-9]+$/D', $raw) !== 1) {
                continue;
            }

            $digits = ltrim($raw, '0');
            if ($digits === '') {
                continue;
            }

            $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id !== false) {
                $normalised[$id] = $id;
            }
        }

        return array_values($normalised);
    }

    /**
     * Execute a database write callback within a Joomla transaction.
     * Commits a successful callback and attempts a rollback on any exception before rethrowing it to the caller.
     *
     * @param callable $callback Work performed inside the transaction.
     * @return mixed Callback result, preserving its return type.
     */
    private function transaction(callable $callback): mixed
    {
        $this->db->transactionStart();
        try {
            $result = $callback();
            $this->db->transactionCommit();
            return $result;
        } catch (\Throwable $e) {
            try {
                $this->db->transactionRollback();
            } catch (\Throwable) {
            }
            throw $e;
        }
    }
}
