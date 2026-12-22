<?php
/**
 * Shared Joomla 5/6 match roster, statistic and referee write service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Transactional match roster/statistic/referee writes shared by administrator and site clients.
 */
final class MatchWriteService
{
    private const MATCH_ROSTER_STARTER = 0;

    /**
     * Create the administrator match-write service with its Joomla database dependency.
     * Stores the connection and optional active Joomla client used for transactional player, staff, referee and statistics updates.
     *
     * @param DatabaseInterface $db Joomla database driver.
     * @param CMSApplicationInterface|null $application Active site or administrator application.
     * @return void
     */
    public function __construct(private DatabaseInterface $db, private ?CMSApplicationInterface $application = null)
    {
    }

    /**
     * Save submitted player and staff statistics for a particular match.
     * Validates every selected statistic and person identifier before deleting existing values; replaces each selected person's rows inside one transaction.
     *
     * @param array $data Submitted match ID, selected people and statistic form entries.
     * @return bool Whether the statistics update was accepted and committed.
     */
    public function saveStatistics(array $data): bool
    {
        $matchId = self::validPositiveId($data['match_id'] ?? null);
        if ($matchId === null
            || !self::validStatisticsSelection($data, 'cid', 'teamplayer_id', 'projectteam_id', 'stat')
            || !self::validStatisticsSelection($data, 'staffcid', 'team_staff_id', 'sprojectteam_id', 'staffstat')) {
            return false;
        }

        return $this->transaction(function () use ($data, $matchId): void {
            if (isset($data['cid'])) {
                foreach ((array) ($data['teamplayer_id'] ?? []) as $index => $teamPlayerId) {
                    if (!in_array((string) $index, array_map('strval', $data['cid']), true)) {
                        continue;
                    }
                    $teamPlayerId = (int) $teamPlayerId;
                    $projectTeamId = (int) (($data['projectteam_id'] ?? [])[$index] ?? 0);
                    if ($teamPlayerId <= 0) {
                        continue;
                    }

                    $this->deleteStatistics('#__sportsmanagement_match_statistic', $matchId, 'teamplayer_id', $teamPlayerId);
                    $pattern = '/^stat' . preg_quote((string) $teamPlayerId, '/') . '_([0-9]+)$/';

                    foreach ($data as $key => $value) {
                        if ($value === '' || !preg_match($pattern, (string) $key, $match)) {
                            continue;
                        }

                        $row = (object) [
                            'match_id' => $matchId,
                            'projectteam_id' => $projectTeamId,
                            'teamplayer_id' => $teamPlayerId,
                            'statistic_id' => (int) $match[1],
                            'value' => $value,
                        ];
                        if (!$this->db->insertObject('#__sportsmanagement_match_statistic', $row)) {
                            throw new \RuntimeException('Statistic insert failed.');
                        }
                    }
                }
            }

            if (isset($data['staffcid'])) {
                foreach ((array) ($data['team_staff_id'] ?? []) as $index => $teamStaffId) {
                    if (!in_array((string) $index, array_map('strval', $data['staffcid']), true)) {
                        continue;
                    }
                    $teamStaffId = (int) $teamStaffId;
                    $projectTeamId = (int) (($data['sprojectteam_id'] ?? [])[$index] ?? 0);
                    if ($teamStaffId <= 0) {
                        continue;
                    }

                    $this->deleteStatistics('#__sportsmanagement_match_staff_statistic', $matchId, 'team_staff_id', $teamStaffId);
                    $pattern = '/^staffstat' . preg_quote((string) $teamStaffId, '/') . '_([0-9]+)$/';

                    foreach ($data as $key => $value) {
                        if ($value === '' || !preg_match($pattern, (string) $key, $match)) {
                            continue;
                        }

                        $row = (object) [
                            'match_id' => $matchId,
                            'projectteam_id' => $projectTeamId,
                            'team_staff_id' => $teamStaffId,
                            'statistic_id' => (int) $match[1],
                            'value' => $value,
                        ];
                        if (!$this->db->insertObject('#__sportsmanagement_match_staff_statistic', $row)) {
                            throw new \RuntimeException('Statistic insert failed.');
                        }
                    }
                }
            }
        });
    }

    /**
     * Validate person and statistic identifiers for a submitted statistics section.
     * Checks the matching player or staff arrays, team assignments and every matching statistic field before any existing values are removed.
     *
     * @param array $data Submitted form values.
     * @param string $flag Form flag indicating that this section was supplied.
     * @param string $personField Key containing selected person identifiers.
     * @param string $teamField Key containing corresponding project-team IDs.
     * @param string $prefix Prefix used by that section's statistic input names.
     * @return bool Whether every selected statistic has valid identifiers and scalar values.
     */
    private static function validStatisticsSelection(
        array $data,
        string $flag,
        string $personField,
        string $teamField,
        string $prefix
    ): bool {
        if (!isset($data[$flag])) {
            return true;
        }

        if (!is_array($data[$flag]) || !is_array($data[$personField] ?? null) || !is_array($data[$teamField] ?? null)) {
            return false;
        }

        foreach ($data[$flag] as $selectedIndex) {
            $index = self::validPositiveId($selectedIndex, true);
            if ($index === null || !array_key_exists($index, $data[$personField]) || !array_key_exists($index, $data[$teamField])) {
                return false;
            }
        }
        foreach ($data[$personField] as $index => $rawId) {
            $personId = self::validPositiveId($rawId, true);
            if ($personId === null) {
                return false;
            }
            if ($personId === 0) {
                continue;
            }
            if (self::validPositiveId($data[$teamField][$index] ?? null) === null) {
                return false;
            }

            $pattern = '/^' . preg_quote($prefix . $personId, '/') . '_([0-9]+)$/';
            foreach ($data as $name => $value) {
                if (!is_string($name) || preg_match($pattern, $name, $matches) !== 1) {
                    continue;
                }
                if (self::validPositiveId($matches[1]) === null
                    || ($value !== '' && !is_scalar($value))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Parse a strictly decimal record identifier without coercing invalid values.
     * Rejects booleans, partial numeric strings, leading-zero variants and integer overflow; zero can be permitted for intentionally empty selections.
     *
     * @param mixed $value Candidate ID from an incoming form.
     * @param bool $allowZero Whether the unassigned identifier zero is allowed.
     * @param bool $allowPadding Whether the historical numbered editor accepts zero-padded decimal IDs.
     * @return int|null Parsed identifier, or null if invalid.
     */
    private static function validPositiveId(mixed $value, bool $allowZero = false, bool $allowPadding = false): ?int
    {
        $minimum = $allowZero ? 0 : 1;

        if (is_int($value)) {
            return $value >= $minimum ? $value : null;
        }
        if ($allowPadding && is_string($value)) {
            $value = trim($value);
            if (ctype_digit($value)) {
                $value = ltrim($value, '0');
                $value = $value === '' ? '0' : $value;
            }
        }
        if (!is_string($value)
            || !preg_match($allowZero ? '/^(?:0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', $value)) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);

        return $id === false ? null : $id;
    }

    /**
     * Save starting players and staff as one unit. A rejected staff submission
     * must roll back any preceding player writes.
     * Staff can be omitted for sports whose lineup editor has no staff tab.
     */
    public function saveLineup(array $post, bool $includeStaff = true): bool
    {
        try {
            return $this->transaction(function () use ($post, $includeStaff): void {
                if (!$this->updateRoster($post, false)) {
                    throw new \DomainException('Invalid player lineup.');
                }
                if ($includeStaff && !$this->updateStaff($post, false)) {
                    throw new \DomainException('Invalid staff lineup.');
                }
            });
        } catch (\DomainException $e) {
            return false;
        }
    }

    /**
     * Fill unoccupied Golf/Billard lineup slots for one verified fixture team.
     * Existing assignments displayed as read-only by the editor are retained.
     * A repeated POST is a no-op; invalid players, occupied conflicting slots
     * and failed inserts leave the entire roster unchanged.
     * @param array $post Submitted fixture, team and numbered lineup slots.
     * @return bool Whether all submitted additions succeeded.
     */
    public function saveBillardRoster(array $post): bool
    {
        $matchId = self::validPositiveId($post['id'] ?? null, false, true);
        $projectId = self::validPositiveId($post['project_id'] ?? null, false, true);
        $teamId = self::validPositiveId($post['team'] ?? null, false, true);
        if ($matchId === null || $projectId === null || $teamId === null) {
            return false;
        }

        $groups = [
            'roster' => ['name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_PLAYER', 'slot' => null],
            'rosterc' => ['name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_CAPTAIN', 'slot' => 100],
            'rosterr' => ['name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_RESERVE', 'slot' => 50],
        ];
        $selected = $players = [];
        foreach ($groups as $field => $group) {
            $entries = $post[$field] ?? [];
            if (!is_array($entries) || count($entries) > ($group['slot'] === null ? 5 : 1)) {
                return false;
            }
            foreach ($entries as $key => $raw) {
                $slot = $group['slot'] ?? self::validPositiveId($key, false, true);
                if ($slot === null || ($group['slot'] === null && ($slot < 1 || $slot > 5))) {
                    return false;
                }
                if ($raw === '' || $raw === null) {
                    continue;
                }
                $player = self::validPositiveId($raw, true, true);
                if ($player === 0) {
                    continue;
                }
                if ($player === null || isset($selected[$slot]) || isset($players[$player])) {
                    return false;
                }
                $selected[$slot] = ['player' => $player, 'role' => $group['name']];
                $players[$player] = true;
            }
        }

        $db = $this->db;
        $query = $db->createQuery()
            ->select(['m.id', 'm.round_id', 'm.projectteam1_id', 'm.projectteam2_id', 'p.season_id', 'st.name AS sport_name'])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON r.id = m.round_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON p.id = r.project_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON st.id = p.sports_type_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.project_id = r.project_id AND (pt.id = m.projectteam1_id OR pt.id = m.projectteam2_id)')
            ->where('m.id = :matchId')->where('r.project_id = :projectId')->where('pt.id = :teamId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->bind(':teamId', $teamId, ParameterType::INTEGER);
        $fixture = $db->setQuery($query, 0, 1)->loadObject();
        if (!$fixture || ($fixture->sport_name ?? '') !== 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD') {
            return false;
        }
        if (!$selected) {
            return true;
        }

        try {
            return $this->transaction(function () use ($db, $fixture, $matchId, $projectId, $teamId, $selected, $players): void {
                $lock = 'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__sportsmanagement_match')
                    . ' WHERE ' . $db->quoteName('id') . ' = ' . $matchId
                    . ' AND ' . $db->quoteName('round_id') . ' = ' . (int) $fixture->round_id
                    . ' AND ' . $db->quoteName('projectteam1_id') . ' = ' . (int) $fixture->projectteam1_id
                    . ' AND ' . $db->quoteName('projectteam2_id') . ' = ' . (int) $fixture->projectteam2_id . ' FOR UPDATE';
                if ((int) $db->setQuery($lock)->loadResult() !== $matchId) {
                    throw new \RuntimeException('Billiards fixture changed before writing.');
                }

                $registered = (new IndividualMatchRosterReadService($db))->registeredPlayerIds($projectId, (int) $fixture->season_id, $teamId);
                if (array_diff_key($players, $registered)) {
                    throw new \DomainException('Foreign billiards player.');
                }

                $query = $db->createQuery()
                    ->select(['pos.id', 'pos.name'])
                    ->from($db->quoteName('#__sportsmanagement_project_position', 'ppos'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON pos.id = ppos.position_id')
                    ->where('ppos.project_id = :projectId')
                    ->bind(':projectId', $projectId, ParameterType::INTEGER);
                $positions = [];
                foreach ($db->setQuery($query)->loadObjectList() ?: [] as $position) {
                    $positions[(string) $position->name] = (int) $position->id;
                }
                $query = $db->createQuery()
                    ->select(['mp.teamplayer_id', 'mp.project_position_id', 'mp.trikot_number'])
                    ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON sp.id = mp.teamplayer_id')
                    ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = sp.team_id AND st.season_id = sp.season_id')
                    ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
                    ->where('mp.match_id = :matchId')->where('pt.id = :teamId')
                    ->bind(':matchId', $matchId, ParameterType::INTEGER)
                    ->bind(':teamId', $teamId, ParameterType::INTEGER);
                $occupied = $assigned = [];
                foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
                    $slot = (int) $row->trikot_number;
                    $player = (int) $row->teamplayer_id;
                    $occupied[$slot][] = [$player, (int) $row->project_position_id];
                    $assigned[$player] = true;
                }

                $pending = [];
                foreach ($selected as $slot => $item) {
                    $position = $positions[$item['role']] ?? 0;
                    $player = $item['player'];
                    if ($position <= 0) {
                        throw new \DomainException('Missing billiards project position.');
                    }
                    if (isset($occupied[$slot])) {
                        if ($occupied[$slot] === [[$player, $position]]) {
                            continue;
                        }
                        throw new \DomainException('Billiards lineup slot already occupied.');
                    }
                    if (isset($assigned[$player])) {
                        throw new \DomainException('Billiards player already assigned.');
                    }
                    $pending[] = [$slot, $player, $position];
                }

                if (!$pending) {
                    return;
                }
                [$modified, $modifiedBy] = $this->auditData();
                foreach ($pending as [$slot, $player, $position]) {
                    $row = (object) [
                        'match_id' => $matchId, 'teamplayer_id' => $player,
                        'project_position_id' => $position, 'came_in' => self::MATCH_ROSTER_STARTER,
                        'ordering' => $slot, 'trikot_number' => $slot,
                        'modified' => $modified, 'modified_by' => $modifiedBy,
                    ];
                    if (!$db->insertObject('#__sportsmanagement_match_player', $row)) {
                        throw new \RuntimeException('Billiards lineup insertion failed.');
                    }
                }
            });
        } catch (\DomainException) {
            return false;
        }
    }

    /**
     * Replace the starting-player assignments for a given fixture and project team.
     * Validates position, person, ordering, shirt and captain fields before removing existing starter rows and inserting selected players with audit metadata.
     *
     * @param array $post Submitted fixture ID, project team, roster positions and shirt details.
     * @return bool Whether the starting roster was successfully updated.
     */
    public function updateRoster(array $post, bool $manageTransaction = true): bool
    {
        $matchId = self::validPositiveId($post['id'] ?? null);
        $projectTeamId = self::validPositiveId($post['team'] ?? null);
        $positions = $post['positions'] ?? [];

        if ($matchId === null || $projectTeamId === null || !is_array($positions)
            || !self::validLineupSelection($post, $positions, 'position')) {
            return false;
        }
        $shirtNumbers = $post['trikot_number'] ?? [];
        $captains = $post['captain'] ?? [];
        if (!is_array($shirtNumbers) || !is_array($captains)) {
            return false;
        }

        foreach ($positions as $positionKey => $position) {
            foreach ($post['position' . $positionKey] ?? [] as $teamPlayerId) {
                $personId = self::validPositiveId($teamPlayerId, true);
                if ($personId === null || $personId === 0) {
                    continue;
                }

                $shirt = $shirtNumbers[$personId] ?? null;
                $captain = $captains[$personId] ?? 0;
                if (($shirt !== null && !is_scalar($shirt))
                    || self::validPositiveId($captain, true) === null) {
                    return false;
                }
            }
        }

        if (!$this->validateTeamLineup($post, $matchId, $projectTeamId, $positions, 'position', 1)) {
            return false;
        }
        [$modified, $modifiedBy] = $this->auditData();

        $write = function () use (
            $post,
            $matchId,
            $projectTeamId,
            $positions,
            $shirtNumbers,
            $captains,
            $modified,
            $modifiedBy
        ): void {
            $ids = $this->assignedIds('#__sportsmanagement_match_player', 'teamplayer_id', $matchId, $projectTeamId, true);
            $this->deleteIds('#__sportsmanagement_match_player', $ids);

            foreach ($positions as $positionKey => $position) {
                $positionId = $this->positionId($position, (int) $positionKey);
                if ($positionId <= 0) {
                    continue;
                }

                foreach ((array) ($post['position' . $positionKey] ?? []) as $ordering => $teamPlayerId) {
                    $teamPlayerId = (int) $teamPlayerId;
                    if ($teamPlayerId <= 0) {
                        continue;
                    }

                    $row = (object) [
                        'match_id' => $matchId,
                        'teamplayer_id' => $teamPlayerId,
                        'project_position_id' => $positionId,
                        'came_in' => self::MATCH_ROSTER_STARTER,
                        'trikot_number' => $shirtNumbers[$teamPlayerId] ?? null,
                        'captain' => (int) ($captains[$teamPlayerId] ?? 0),
                        'ordering' => (int) $ordering,
                        'modified' => $modified,
                        'modified_by' => $modifiedBy,
                    ];
                    if (!$this->db->insertObject('#__sportsmanagement_match_player', $row)) {
                        throw new \RuntimeException('Lineup insert failed.');
                    }
                }
            }
        };
        if ($manageTransaction) {
            return $this->transaction($write);
        }
        $write();
        return true;
    }

    /**
     * Replace the nominated match staff for a project team in a transaction.
     * Checks that staff and position identifiers match the authoritative list, removes old assignments and inserts the new ordered staff rows.
     *
     * @param array $post Submitted match ID, project team and staff positions.
     * @return bool Whether the replacement staff roster was committed.
     */
    public function updateStaff(array $post, bool $manageTransaction = true): bool
    {
        $matchId = self::validPositiveId($post['id'] ?? null);
        $projectTeamId = self::validPositiveId($post['team'] ?? null);
        $positions = $post['staffpositions'] ?? [];

        if ($matchId === null || $projectTeamId === null || !is_array($positions)
            || !self::validLineupSelection($post, $positions, 'staffposition')) {
            return false;
        }
        if (!$this->validateTeamLineup($post, $matchId, $projectTeamId, $positions, 'staffposition', 2)) {
            return false;
        }
        [$modified, $modifiedBy] = $this->auditData();

        $write = function () use ($post, $matchId, $projectTeamId, $positions, $modified, $modifiedBy): void {
            $ids = $this->assignedIds('#__sportsmanagement_match_staff', 'team_staff_id', $matchId, $projectTeamId, false);
            $this->deleteIds('#__sportsmanagement_match_staff', $ids);

            foreach ($positions as $positionKey => $position) {
                $positionId = $this->positionId($position, (int) $positionKey);
                if ($positionId <= 0) {
                    continue;
                }

                foreach ((array) ($post['staffposition' . $positionKey] ?? []) as $ordering => $teamStaffId) {
                    $teamStaffId = (int) $teamStaffId;
                    if ($teamStaffId <= 0) {
                        continue;
                    }

                    $row = (object) [
                        'match_id' => $matchId,
                        'team_staff_id' => $teamStaffId,
                        'project_position_id' => $positionId,
                        'ordering' => (int) $ordering,
                        'modified' => $modified,
                        'modified_by' => $modifiedBy,
                    ];
                    if (!$this->db->insertObject('#__sportsmanagement_match_staff', $row)) {
                        throw new \RuntimeException('Lineup insert failed.');
                    }
                }
            }
        };
        if ($manageTransaction) {
            return $this->transaction($write);
        }
        $write();
        return true;
    }

    /**
     * Synchronise a fixture's project-referee assignments without losing retained records.
     * Checks the submitted referee positions, deletes unselected assignments, updates retained rows and inserts new rows, returning only successfully added referees.
     *
     * @param array $post Submitted match ID, referee positions and selected project referee IDs.
     * @param bool $manageTransaction Whether to own the transaction or join the match-list transaction.
     * @return array{success:bool,added:array<int,array{project_referee_id:int,project_position_id:int}>} Update result and newly added assignments.
     */
    public function updateReferees(array $post, bool $manageTransaction = true): array
    {
        $matchId = self::validPositiveId($post['id'] ?? null);
        $positions = $post['positions'] ?? [];
        if ($matchId === null || !is_array($positions)
            || !self::validLineupSelection($post, $positions, 'position')) {
            return ['success' => false, 'added' => []];
        }
        $selected = [];
        foreach ($positions as $positionKey => $position) {
            foreach ((array) ($post['position' . $positionKey] ?? []) as $ordering => $projectRefereeId) {
                $projectRefereeId = (int) $projectRefereeId;
                if ($projectRefereeId <= 0) {
                    continue;
                }
                $selected[] = [
                    'project_referee_id' => $projectRefereeId,
                    'project_position_id' => $this->positionId($position, (int) $positionKey),
                    'ordering' => (int) $ordering,
                ];
            }
        }

        $added = [];
        $write = function () use ($matchId, $selected, &$added): void {
            $selectedIds = array_values(array_unique(array_column($selected, 'project_referee_id')));
            $query = $this->db->createQuery()
                ->delete($this->db->quoteName('#__sportsmanagement_match_referee'))
                ->where($this->db->quoteName('match_id') . ' = ' . $matchId);
            if ($selectedIds) {
                $query->where($this->db->quoteName('project_referee_id') . ' NOT IN (' . implode(',', array_map('intval', $selectedIds)) . ')');
            }
            if ($this->db->setQuery($query)->execute() === false) {
                throw new \RuntimeException('Referee assignment delete failed.');
            }

            foreach ($selected as $assignment) {
                if ($assignment['project_position_id'] <= 0) {
                    continue;
                }

                $query = $this->db->createQuery()
                    ->select($this->db->quoteName('id'))
                    ->from($this->db->quoteName('#__sportsmanagement_match_referee'))
                    ->where($this->db->quoteName('match_id') . ' = ' . $matchId)
                    ->where($this->db->quoteName('project_referee_id') . ' = ' . (int) $assignment['project_referee_id']);
                $this->db->setQuery($query, 0, 1);
                $id = (int) $this->db->loadResult();

                if ($id > 0) {
                    $row = (object) [
                        'id' => $id,
                        'project_position_id' => (int) $assignment['project_position_id'],
                        'ordering' => (int) $assignment['ordering'],
                    ];
                    if ($this->db->updateObject('#__sportsmanagement_match_referee', $row, 'id') === false) {
                        throw new \RuntimeException('Referee assignment update failed.');
                    }
                    continue;
                }

                $row = (object) [
                    'match_id' => $matchId,
                    'project_referee_id' => (int) $assignment['project_referee_id'],
                    'project_position_id' => (int) $assignment['project_position_id'],
                    'ordering' => (int) $assignment['ordering'],
                ];
                if ($this->db->insertObject('#__sportsmanagement_match_referee', $row) === false) {
                    throw new \RuntimeException('Referee assignment insert failed.');
                }
                $added[] = [
                    'project_referee_id' => (int) $assignment['project_referee_id'],
                    'project_position_id' => (int) $assignment['project_position_id'],
                ];
            }
        };
        if ($manageTransaction) {
            $success = $this->transaction($write);
        } else {
            $write();
            $success = true;
        }

        return ['success' => $success, 'added' => $success ? $added : []];
    }

    /**
     * Remove a participant's stored statistics for one match before replacement.
     * Deletes from the trusted player- or staff-statistic table with the match and participant identifier scoped together.
     *
     * @param string $table Internal statistics table to update.
     * @param int $matchId Parent match identifier.
     * @param string $personColumn Participant ID column in the selected table.
     * @param int $personId Player or staff record identifier.
     * @return void
     */
    private function deleteStatistics(string $table, int $matchId, string $personColumn, int $personId): void
    {
        $query = $this->db->createQuery()
            ->delete($this->db->quoteName($table))
            ->where($this->db->quoteName('match_id') . ' = ' . $matchId)
            ->where($this->db->quoteName($personColumn) . ' = ' . $personId);
        if ($this->db->setQuery($query)->execute() === false) {
            throw new \RuntimeException('Statistic delete failed.');
        }
    }

    /**
     * Find existing roster row IDs belonging to the specified match and project team.
     * Joins participant registrations to their season and project-team relationships and optionally restricts the result to starting players.
     *
     * @param string $table Trusted match-player or match-staff table.
     * @param string $personColumn Participant foreign-key column.
     * @param int $matchId Parent match identifier.
     * @param int $projectTeamId Owning project-team identifier.
     * @param bool $startersOnly Whether to exclude substitution rows.
     * @return array<int,int> Existing roster record identifiers.
     */
    private function assignedIds(string $table, string $personColumn, int $matchId, int $projectTeamId, bool $startersOnly): array
    {
        $query = $this->db->createQuery()
            ->select($this->db->quoteName('mp.id'))
            ->from($this->db->quoteName($table, 'mp'))
            ->join('INNER', $this->db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON ' . $this->db->quoteName('sp.id') . ' = ' . $this->db->quoteName('mp.' . $personColumn))
            ->join('INNER', $this->db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $this->db->quoteName('st.team_id') . ' = ' . $this->db->quoteName('sp.team_id') . ' AND ' . $this->db->quoteName('st.season_id') . ' = ' . $this->db->quoteName('sp.season_id'))
            ->join('LEFT', $this->db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $this->db->quoteName('pt.team_id') . ' = ' . $this->db->quoteName('st.id'))
            ->where($this->db->quoteName('mp.match_id') . ' = ' . $matchId)
            ->where($this->db->quoteName('pt.id') . ' = ' . $projectTeamId);

        if ($startersOnly) {
            $query->where($this->db->quoteName('mp.came_in') . ' = ' . self::MATCH_ROSTER_STARTER);
        }

        $this->db->setQuery($query);
        return array_values(array_filter(array_map('intval', $this->db->loadColumn() ?: [])));
    }

    /**
     * Delete a collection of existing rows from an internal roster table.
     * Returns without SQL for an empty list; otherwise deletes only the supplied integer record identifiers.
     *
     * @param string $table Trusted roster table to update.
     * @param array<int,int> $ids Existing row identifiers to remove.
     * @return void
     */
    private function deleteIds(string $table, array $ids): void
    {
        if (!$ids) {
            return;
        }

        $query = $this->db->createQuery()
            ->delete($this->db->quoteName($table))
            ->where($this->db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')');
        if ($this->db->setQuery($query)->execute() === false) {
            throw new \RuntimeException('Lineup delete failed.');
        }
    }

    /**
     * Check submitted roster or referee positions against the authoritative form definition.
     * Rejects invalid person IDs, ordering keys, malformed position references and extra fields for unknown positions before any assigned rows are deleted.
     *
     * @param array $post Complete lineup form submission.
     * @param array $positions Position definitions made available by the project.
     * @param string $prefix Name prefix of selected player, staff or referee fields.
     * @return bool Whether the lineup selection may safely replace existing records.
     */
    private static function validLineupSelection(array $post, array $positions, string $prefix): bool
    {
        foreach ($positions as $key => $position) {
            $field = $prefix . $key;
            $entries = $post[$field] ?? [];
            if (!is_array($entries)) {
                return false;
            }

            foreach ($entries as $ordering => $personId) {
                if ($personId === '' || $personId === null) {
                    continue;
                }

                if (self::validPositiveId($personId, true) === null
                    || self::validPositiveId($ordering, true) === null) {
                    return false;
                }

                if (self::validPositiveId($personId, true) > 0
                    && self::positionId($position, (int) $key) <= 0) {
                    return false;
                }
            }
        }

        // Reject assignments for a position not supplied by the project's
        // authoritative list, instead of silently deleting the existing team.
        foreach ($post as $name => $value) {
            if (is_string($name)
                && preg_match('/^' . preg_quote($prefix, '/') . '[0-9]+$/D', $name)
                && !array_key_exists(substr($name, strlen($prefix)), $positions)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Verify the fixture, its project, and the season registration of each
     * selected player or staff member before replacing existing assignments.
     */
    private function validateTeamLineup(array $post, int $matchId, int $teamId, array $positions, string $prefix, int $personType): bool
    {
        $db = $this->db;
        $query = $db->createQuery()
            ->select(['r.project_id', 'pt.id AS team_id'])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON r.id = m.round_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.project_id = r.project_id AND (pt.id = m.projectteam1_id OR pt.id = m.projectteam2_id)')
            ->where('m.id = ' . $matchId)
            ->where('pt.id = ' . $teamId);
        $fixture = $db->setQuery($query, 0, 1)->loadObject();
        $projectId = (int) ($fixture->project_id ?? 0);
        if ($projectId <= 0 || self::validPositiveId($post['project_id'] ?? null) !== $projectId) {
            return false;
        }

        $query = $db->createQuery()
            ->select(['ppos.id', 'ppos.position_id'])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'ppos'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON pos.id = ppos.position_id')
            ->where('ppos.project_id = ' . $projectId)
            ->where('pos.persontype = ' . $personType);
        $actualPositions = $db->setQuery($query)->loadObjectList('id') ?: [];
        if (count($actualPositions) !== count($positions)) {
            return false;
        }

        $selected = [];
        foreach ($positions as $key => $position) {
            if (!isset($actualPositions[$key]) || self::positionId($position, (int) $key) !== (int) $actualPositions[$key]->position_id) {
                return false;
            }
            foreach ($post[$prefix . $key] ?? [] as $raw) {
                $id = (int) $raw;
                if ($id === 0) {
                    continue;
                }
                if (isset($selected[$id])) {
                    return false;
                }
                $selected[$id] = $id;
            }
        }
        if (!$selected) {
            return true;
        }

        $query = $db->createQuery()
            ->select('DISTINCT sp.id')
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.id = pt.team_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON sp.team_id = st.team_id AND sp.season_id = st.season_id')
            ->where('pt.id = ' . $teamId)
            ->where('pt.project_id = ' . $projectId)
            ->where('sp.persontype = ' . $personType)
            ->where('sp.id IN (' . implode(',', $selected) . ')');
        $allowed = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
        return !array_diff($selected, $allowed);
    }

    /**
     * Resolve the project-position identifier from a form position descriptor.
     * Accepts an object or array containing posid, pposid or value and otherwise uses the provided fallback; invalid positions become zero.
     *
     * @param mixed $position Position descriptor from the form or project model.
     * @param int $fallback Identifier implied by the position key.
     * @return int Positive project-position identifier, or zero.
     */
    private static function positionId(mixed $position, int $fallback): int
    {
        if (is_object($position)) {
            $id = $position->posid ?? $position->pposid ?? $position->value ?? $fallback;
        } elseif (is_array($position)) {
            $id = $position['posid'] ?? $position['pposid'] ?? $position['value'] ?? $fallback;
        } else {
            $id = $fallback;
        }

        return self::validPositiveId($id) ?? 0;
    }

    /**
     * Resolve the active Joomla administrator application for match auditing.
     * Uses the component's central administrator application resolver instead of deprecated global application access.
     *
     * @return CMSApplicationInterface Current Joomla administrator application.
     */
    private static function administratorApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    /**
     * Read the active client user ID and current SQL timestamp for persisted edits.
     * Captures the modifying identity once so all rows in a transaction receive consistent audit fields.
     *
     * @return array{0:string,1:int} Modification time and user identifier.
     */
    private function auditData(): array
    {
        $app = $this->application ?? self::administratorApplication();
        return [Factory::getDate()->toSql(), (int) $app->getIdentity()->id];
    }

    /**
     * Execute a match-write callback atomically using Joomla's database driver.
     * Commits after successful execution and attempts rollback on failure before propagating the exception to the caller.
     *
     * @param callable $callback Match mutation performed inside a database transaction.
     * @return bool True after a successful commit.
     */
    private function transaction(callable $callback): bool
    {
        $this->db->transactionStart();
        try {
            $callback();
            $this->db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            try {
                $this->db->transactionRollback();
            } catch (\Throwable) {
            }
            throw $e;
        }
    }
}
