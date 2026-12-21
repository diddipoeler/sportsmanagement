<?php
/**
 * Project-scoped native save service for the administrator match-list editor.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class MatchShortSaveService
{
    private const SMALL_BORE = 'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION';

    /**
     * Use a single resolved SportsManagement connection for the entire operation.
     * @param DatabaseInterface $db Authorised database used for all reads and writes.
     */
    public function __construct(private DatabaseInterface $db)
    {
    }

    /**
     * Save selected fixtures, tournament links, referee assignments and rifle slots.
     * All submitted match, round and team IDs are scoped to the persisted project
     * before writes begin. Notifications are returned for delivery after commit.
     * @param array $post Inline match editor submission.
     * @return array{dates:array,referees:array} Committed notification work.
     */
    public function save(array $post): array
    {
        $ids = MatchShortForm::selection($post['cid'] ?? []);
        $notifications = ['dates' => [], 'referees' => []];
        if (!$ids) {
            return $notifications;
        }
        $projectId = MatchShortForm::id($post['project_id'] ?? null);
        $project = $projectId > 0 ? $this->project($projectId) : null;
        if (!$project) {
            throw new \InvalidArgumentException('Unknown match project.', 400);
        }

        $plans = [];
        foreach ($ids as $id) {
            $old = $this->fixture($id, $projectId);
            if (!$old) {
                throw new \InvalidArgumentException('Match does not belong to selected project.', 400);
            }
            $roundId = MatchShortForm::id($post['round_id' . $id] ?? $old->round_id);
            if ($roundId === 0) {
                $roundId = MatchShortForm::id($post['rid'] ?? $old->round_id);
            }
            $round = $this->round($roundId, $projectId);
            if (!$round) {
                throw new \InvalidArgumentException('Round does not belong to selected project.', 400);
            }
            $row = MatchShortForm::row($post, $old, $project, (int) $round->tournement === 1);
            $row->round_id = $roundId;
            $home = (int) ($row->projectteam1_id ?? $old->projectteam1_id);
            $away = (int) ($row->projectteam2_id ?? $old->projectteam2_id);
            foreach ([$home, $away] as $team) {
                if ($team > 0 && !$this->teamBelongs($team, $projectId)) {
                    throw new \InvalidArgumentException('Team does not belong to selected project.', 400);
                }
            }
            $referee = null;
            if ((int) ($project->teams_as_referees ?? 0) === 1 && array_key_exists('referee_id' . $id, $post)) {
                $referee = MatchShortForm::id($post['referee_id' . $id]);
                if ($referee > 0 && !$this->teamBelongs($referee, $projectId)) {
                    throw new \InvalidArgumentException('Referee team does not belong to selected project.', 400);
                }
            }
            $plans[] = [$old, $row, $round, $home, $away, $referee];
        }

        $this->db->transactionStart();
        try {
            foreach ($plans as [$old, $row, $round, $home, $away, $referee]) {
                if ($this->db->updateObject('#__sportsmanagement_match', $row, 'id', true) === false) {
                    throw new \RuntimeException('Match update failed.');
                }
                if ((int) $round->tournement === 1) {
                    $this->linkTournament($round, $projectId, (int) $row->id, $home, $away);
                }
                if ($referee !== null) {
                    $positions = $this->refereePositions($projectId);
                    $data = ['id' => $row->id, 'project_id' => $projectId, 'positions' => $positions];
                    if ($referee > 0) {
                        foreach ($positions as $position) {
                            $data['position' . $position->value] = [$referee];
                        }
                    }
                    $saved = (new MatchWriteService($this->db))->updateReferees($data, false);
                    if (!$saved['success']) {
                        throw new \RuntimeException('Match referee update failed.');
                    }
                    // Teams-as-referees IDs refer to project teams, not project_referee
                    // records. Do not send personal referee mail to a coincidentally matching ID.
                }
                if (($project->sports_type_name ?? '') === self::SMALL_BORE) {
                    $this->rifleSlots($project, (int) $row->id, (int) $row->round_id, $home, $away);
                }
                if (isset($row->match_date) && $row->match_date !== ($old->match_date ?? '')
                    && (int) ($project->fav_team ?? 0) > 0
                    && ((int) ($project->fav_team_send_mail ?? 0) === 1
                        || ((int) ($project->fav_team_send_mail ?? 0) === 2
                            && in_array((int) $project->fav_team, [(int) ($old->home_team_id ?? 0), (int) ($old->away_team_id ?? 0)], true)))) {
                    $notifications['dates'][] = [
                        'team' => (int) $project->fav_team, 'season' => (int) $project->season_id,
                        'old' => (string) ($old->match_date ?? ''), 'new' => $row->match_date,
                    ];
                }
            }
            $this->db->transactionCommit();
            return $notifications;
        } catch (\Throwable $error) {
            try {
                $this->db->transactionRollback();
            } catch (\Throwable) {
            }
            throw $error;
        }
    }

    /**
     * Read persisted sport and project settings from the same database as the fixture.
     * @param int $id Project identifier.
     * @return object|null Project settings or no matching record.
     */
    private function project(int $id): ?object
    {
        $db = $this->db;
        $query = $db->createQuery()->select('p.*, st.name AS sports_type_name')
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON st.id = p.sports_type_id')
            ->where('p.id = ' . $id);
        return $db->setQuery($query, 0, 1)->loadObject() ?: null;
    }

    /**
     * Load a selected fixture only if its current round belongs to the project.
     * @param int $id Match identifier.
     * @param int $projectId Selected project identifier.
     * @return object|null Scoped fixture, including physical home and away team IDs.
     */
    private function fixture(int $id, int $projectId): ?object
    {
        $db = $this->db;
        $query = $db->createQuery()->select('m.*, s1.team_id AS home_team_id, s2.team_id AS away_team_id')
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON r.id = m.round_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 't1') . ' ON t1.id = m.projectteam1_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 's1') . ' ON s1.id = t1.team_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 't2') . ' ON t2.id = m.projectteam2_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 's2') . ' ON s2.id = t2.team_id')
            ->where('m.id = ' . $id)->where('r.project_id = ' . $projectId);
        return $db->setQuery($query, 0, 1)->loadObject() ?: null;
    }

    /**
     * Retrieve a destination round within the selected project.
     * @param int $id Round identifier.
     * @param int $projectId Owning project.
     * @return object|null Scoped round.
     */
    private function round(int $id, int $projectId): ?object
    {
        $db = $this->db;
        $query = $db->createQuery()->select('id, roundcode, tournement')
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where('id = ' . $id)->where('project_id = ' . $projectId);
        return $db->setQuery($query, 0, 1)->loadObject() ?: null;
    }

    /**
     * Verify a project-team relationship before persisting a team or referee choice.
     * @param int $id Project-team identifier.
     * @param int $projectId Owning project.
     * @return bool Whether the project-team exists within this project.
     */
    private function teamBelongs(int $id, int $projectId): bool
    {
        $db = $this->db;
        $query = $db->createQuery()->select('id')->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where('id = ' . $id)->where('project_id = ' . $projectId);
        return (int) $db->setQuery($query, 0, 1)->loadResult() === $id;
    }

    /**
     * Link participants' matches from the nearest preceding tournament round.
     * @param object $round Destination round.
     * @param int $projectId Owning project.
     * @param int $matchId Destination fixture.
     * @param int $home Home project-team identifier.
     * @param int $away Away project-team identifier.
     * @return void
     */
    private function linkTournament(object $round, int $projectId, int $matchId, int $home, int $away): void
    {
        $teams = array_values(array_unique(array_filter([$home, $away])));
        if (!$teams) {
            return;
        }
        $db = $this->db;
        $query = $db->createQuery()->select('id')->from($db->quoteName('#__sportsmanagement_round'))
            ->where('project_id = ' . $projectId)->where('tournement = 1')
            ->where('roundcode < ' . (int) $round->roundcode)->order('roundcode DESC, id DESC');
        $previous = (int) $db->setQuery($query, 0, 1)->loadResult();
        if ($previous <= 0) {
            return;
        }
        $in = implode(',', $teams);
        $query = $db->createQuery()->update($db->quoteName('#__sportsmanagement_match'))
            ->set('next_match_id = ' . $matchId)->where('round_id = ' . $previous)
            ->where('(projectteam1_id IN (' . $in . ') OR projectteam2_id IN (' . $in . '))');
        if ($db->setQuery($query)->execute() === false) {
            throw new \RuntimeException('Tournament link update failed.');
        }
    }

    /**
     * Fetch the project's actual referee positions, indexed by project position ID.
     * @param int $projectId Owning project.
     * @return array Loaded position definitions.
     */
    private function refereePositions(int $projectId): array
    {
        $db = $this->db;
        $query = $db->createQuery()->select('pp.id AS value, p.name AS text')
            ->from($db->quoteName('#__sportsmanagement_project_position', 'pp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'p') . ' ON p.id = pp.position_id')
            ->where('pp.project_id = ' . $projectId)->where('p.persontype = 3')->order('p.ordering ASC');
        return $db->setQuery($query)->loadObjectList('value') ?: [];
    }

    /**
     * Create rifle match slots and fill only actually empty home-player positions.
     * Never overwrites a previously assigned shooter or inserts a duplicate roster.
     * @param object $project Persisted sport settings.
     * @param int $matchId Owning match.
     * @param int $roundId Selected round.
     * @param int $home Home project-team.
     * @param int $away Away project-team.
     * @return void
     */
    private function rifleSlots(object $project, int $matchId, int $roundId, int $home, int $away): void
    {
        if (!(new IndividualMatchSetupService($this->db))->ensureMatchSlots($project, $matchId, $roundId, $home, $away, false)) {
            throw new \RuntimeException('Individual match setup failed.');
        }
        if ($home <= 0) {
            return;
        }

        $db = $this->db;
        $query = $db->createQuery()->select('sp.id AS player_id, MIN(ppp.project_position_id) AS position_id')
            ->from($db->quoteName('#__sportsmanagement_season_team_person_id', 'sp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = sp.team_id AND st.season_id = sp.season_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON p.id = sp.person_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_person_project_position', 'ppp')
                . ' ON ppp.person_id = sp.person_id AND ppp.persontype = 1 AND ppp.project_id = ' . (int) $project->id)
            ->where('pt.id = ' . $home)->where('sp.season_id = ' . (int) $project->season_id)
            ->where('sp.persontype = 1')->where('p.published = 1')->group('sp.id')->order('sp.id ASC');
        $players = $db->setQuery($query)->loadObjectList() ?: [];

        $query = $db->createQuery()->select('teamplayer_id')->from($db->quoteName('#__sportsmanagement_match_player'))
            ->where('match_id = ' . $matchId);
        $existing = array_fill_keys(array_map('intval', $db->setQuery($query)->loadColumn() ?: []), true);
        $query = $db->createQuery()->select('id, teamplayer1_id')
            ->from($db->quoteName('#__sportsmanagement_match_single'))->where('match_id = ' . $matchId)
            ->where('projectteam1_id = ' . $home)->where('round_id = ' . $roundId)->order('id ASC');
        $free = $assigned = [];
        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $slot) {
            if ((int) $slot->teamplayer1_id > 0) {
                $assigned[(int) $slot->teamplayer1_id] = true;
            } else {
                $free[] = (int) $slot->id;
            }
        }
        foreach ($players as $player) {
            $id = (int) $player->player_id;
            if (!isset($existing[$id])) {
                $row = (object) ['match_id' => $matchId, 'teamplayer_id' => $id,
                    'project_position_id' => (int) $player->position_id];
                if ($db->insertObject('#__sportsmanagement_match_player', $row) === false) {
                    throw new \RuntimeException('Rifle roster insertion failed.');
                }
                $existing[$id] = true;
            }
            if (!isset($assigned[$id]) && $free) {
                $row = (object) ['id' => array_shift($free), 'teamplayer1_id' => $id];
                if ($db->updateObject('#__sportsmanagement_match_single', $row, 'id') === false) {
                    throw new \RuntimeException('Rifle slot assignment failed.');
                }
                $assigned[$id] = true;
            }
        }
    }
}
