<?php
/**
 * Native Joomla 5/6 administrator model for match editing and related match data.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\MatchTable;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 form model for one match.
 *
 * The large match-report/line-up/event workflows remain independent services;
 * this model owns the match row itself plus the small helpers used by the
 * native list mass-add/copy controller.
 */
final class MatchModel extends SportsManagementAdminModel
{
    /**
     * Return the native MatchTable for Joomla administrator editing.
     * Instantiates the component's match table with the current
     * database service, delegating other table types to the MVC parent.
     * @param string $type Requested table type.
     * @param string $prefix Legacy table namespace prefix.
     * @param array $config Optional Joomla table factory options.
     * @return mixed MatchTable or parent table.
     */
    public function getTable($type = 'Match', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'Match') === 0) {
            return new MatchTable($this->getDatabase(), true);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Normalise match-editor fields prior to Joomla model persistence.
     * Reads missing IDs from Joomla input, converts numeric match flags
     * and prepares match scheduling and media values in a form
     * accepted by the native match table.
     * @param array $data Submitted match editor values.
     * @return array Validated and transformed match data.
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $input = $this->administratorApplication()->getInput();

        if (!isset($data['id'])) {
            $data['id'] = $input->getInt('id', 0);
        }

        foreach (['playground_id', 'cancel', 'count_result', 'alt_decision', 'team_won', 'show_report', 'overtime', 'team1_legs', 'team2_legs', 'old_match_id', 'new_match_id'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== '') {
                $data[$field] = (int) $data[$field];
            }
        }

        foreach (['team1_bonus', 'team2_bonus', 'team1_result_decision', 'team2_result_decision'] as $field) {
            if (array_key_exists($field, $data) && trim((string) $data[$field]) === '') {
                $data[$field] = null;
            }
        }

        return parent::prepareSportsManagementData($data);
    }

    /**
     * Expose the exact database selected for related match-report services.
     * @return \Joomla\Database\DatabaseInterface Selected SportsManagement connection.
     */
    public function getSportsManagementDatabase(): \Joomla\Database\DatabaseInterface
    {
        return $this->getDatabase();
    }

    /**
     * Load a match with its project, round and home/away team context.
     * Joins the fixture to round and team records for the native
     * match editing and related data services.
     * @param int $matchId Match record identifier.
     * @return object|null Match with team context, or null.
     */
    public function getMatchData(int $matchId): ?object
    {
        if ($matchId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m') . '.*',
                $db->quoteName('r.project_id'),
                $db->quoteName('r.roundcode'),
                $db->quoteName('u.name', 'editor'),
                $db->quoteName('t1.name', 'hometeam'),
                $db->quoteName('t1.id', 't1id'),
                $db->quoteName('t2.name', 'awayteam'),
                $db->quoteName('t2.id', 't2id'),
                $db->quoteName('pg.name', 'playground_name'),
                $db->quoteName('pg.picture', 'playground_picture'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_playground', 'pg') . ' ON ' . $db->quoteName('pg.id') . ' = ' . $db->quoteName('m.playground_id'))
            ->join('LEFT', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('m.checked_out'))
            ->where($db->quoteName('m.id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $match = $db->loadObject();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return null;
        }

        if (!is_object($match) || self::normaliseSelectionIds([$match->id ?? null]) !== [$matchId]) {
            return null;
        }

        $match->hometeam = (string) ($match->hometeam ?? '');
        $match->awayteam = (string) ($match->awayteam ?? '');
        $match->team1_legs = (int) ($match->team1_legs ?? 0);
        $match->team2_legs = (int) ($match->team2_legs ?? 0);
        $match->playground_id = (int) ($match->playground_id ?? 0);

        return $match;
    }

    /**
     * Load individual games belonging to a match using the selected database.
     */
    public function getSingleMatchDatas(int $matchId = 0): array
    {
        if ($matchId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match_single'))
            ->where($db->quoteName('match_id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Return the persisted match and its team labels for the assignment editors.
     * A missing opponent is permitted for individual sports.
     */
    public function getMatchTeams(int $matchId = 0): ?object
    {
        $match = $this->getMatchData($matchId);
        if ($match === null) {
            return null;
        }
        $match->projectteam1_id = (int) ($match->projectteam1_id ?? 0);
        $match->projectteam2_id = (int) ($match->projectteam2_id ?? 0);
        $match->team1 = $match->hometeam;
        $match->team2 = $match->awayteam;

        return $match;
    }

    /**
     * Load published match choices for the given project.
     * Excludes validated match IDs and formats the fixture date and team names.
     * @param int $projectId Project identifier.
     * @param array $excludeMatchIds Match identifiers to omit.
     * @return array<int,object> Match selection options.
     */
    public function getMatchRelationsOptions(int $projectId, array $excludeMatchIds = []): array
    {
        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $excludeMatchIds = self::normaliseSelectionIds($excludeMatchIds);
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id', 'value'),
                $db->quoteName('m.match_date'),
                $db->quoteName('t1.name', 't1_name'),
                $db->quoteName('t2.name', 't2_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->where($db->quoteName('r.project_id') . ' = :projectId')
            ->where($db->quoteName('m.published') . ' = 1')
            ->order($db->quoteName('m.match_date') . ' DESC')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        if ($excludeMatchIds) {
            $query->whereNotIn($db->quoteName('m.id'), $excludeMatchIds, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            $matches = $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }

        $matches = is_array($matches) ? array_values(array_filter($matches, 'is_object')) : [];
        foreach ($matches as $match) {
            $rawDate = $match->match_date ?? '';
            $timestamp = is_string($rawDate) && !str_contains($rawDate, chr(0)) ? strtotime($rawDate) : false;
            $date = $timestamp === false ? '' : date('d.m.Y H:i', $timestamp);
            $home = is_string($match->t1_name ?? null) ? $match->t1_name : '';
            $away = is_string($match->t2_name ?? null) ? $match->t2_name : '';
            $match->text = '(' . $date . ') - ' . $home . ' - ' . $away;
        }

        return $matches;
    }

    /**
     * Load the project's round identifiers, codes and opening dates in round order.
     * @param int $projectId Project identifier.
     * @return array<int,object> Project round records.
     */
    public function getProjectRoundCodes(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('roundcode'),
                $db->quoteName('round_date_first'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :projectId')
            ->order($db->quoteName('roundcode') . ' ASC')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);

        $rows = $db->loadObjectList();

        return is_array($rows) ? array_values(array_filter($rows, 'is_object')) : [];
    }

    /**
     * Load fixture identifiers, participants and dates for a single round.
     * @param int $roundId Round identifier.
     * @return array<int,object> Match records ordered by identifier.
     */
    public function getRoundMatches(int $roundId): array
    {
        if ($roundId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('projectteam1_id'),
                $db->quoteName('projectteam2_id'),
                $db->quoteName('match_number'),
                $db->quoteName('match_date'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match'))
            ->where($db->quoteName('round_id') . ' = :roundId')
            ->order($db->quoteName('id') . ' ASC')
            ->bind(':roundId', $roundId, ParameterType::INTEGER);
        $db->setQuery($query);

        $rows = $db->loadObjectList();

        return is_array($rows) ? array_values(array_filter($rows, 'is_object')) : [];
    }

    /**
     * Load translated referee positions for the given project.
     * @param int $projectId Project identifier.
     * @return array<int,object> Positions keyed by project-position identifier.
     */
    public function getRefereePositions(int $projectId): array
    {
        return $this->getProjectPositionsOptions(0, 3, $projectId);
    }

    /** Load translated project position options using the resolved database. */
    public function getProjectPositionsOptions(int $positionId = 0, int $personType = 1, int $projectId = 0): array
    {
        if ($projectId <= 0 || !in_array($personType, [1, 2, 3], true) || $positionId < 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppos.id', 'value'),
                $db->quoteName('pos.id', 'position_id'),
                $db->quoteName('pos.id', 'posid'),
                $db->quoteName('pos.id', 'pposid'),
                $db->quoteName('pos.name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'ppos'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->where($db->quoteName('ppos.project_id') . ' = :projectId')
            ->where($db->quoteName('pos.persontype') . ' = :personType')
            ->bind(':personType', $personType, ParameterType::INTEGER)
            ->order($db->quoteName('pos.ordering') . ' ASC')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        if ($positionId > 0) {
            $query->where($db->quoteName('pos.id') . ' = :positionId')
                ->bind(':positionId', $positionId, ParameterType::INTEGER);
        }
        $db->setQuery($query);
        $positions = $db->loadObjectList('value') ?: [];

        $positions = is_array($positions) ? $positions : [];
        foreach ($positions as $key => $position) {
            if (!is_object($position) || !is_string($position->text ?? null)) {
                unset($positions[$key]);
                continue;
            }
            $position->text = Text::_($position->text);
        }

        return $positions;
    }

    /** Load published event types assigned to positions in the project. */
    public function getEventsOptions(int $projectId = 0, int $matchId = 0): array
    {
        if ($projectId <= 0 || $matchId < 0) {
            return [];
        }
        if ($matchId > 0 && (int) ($this->getMatchData($matchId)->project_id ?? 0) !== $projectId) {
            return [];
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('et.id', 'value'))
            ->select([$db->quoteName('et.name', 'text'), $db->quoteName('et.icon', 'icon')])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'ppos'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position_eventtype', 'pet') . ' ON ' . $db->quoteName('pet.position_id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_eventtype', 'et') . ' ON ' . $db->quoteName('et.id') . ' = ' . $db->quoteName('pet.eventtype_id'))
            ->where($db->quoteName('ppos.project_id') . ' = :projectId')
            ->where($db->quoteName('et.published') . ' = 1')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('et.id') . ' ASC');
        $db->setQuery($query);
        $events = $db->loadObjectList() ?: [];
        foreach ($events as $event) {
            $event->text = Text::_((string) $event->text);
        }

        return $events;
    }

    /**
     * Load eligible project referees or teams not yet assigned to the fixture.
     * @param int $projectId Project identifier.
     * @param int $matchId Match identifier, or zero for a new fixture.
     * @param bool $teamsAsReferees Whether teams officiate instead of people.
     * @return array<int,object> Available referee choices.
     */
    public function getAvailableRefereeOptions(int $projectId, int $matchId, bool $teamsAsReferees = false): array
    {
        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $assignedIds = $this->getAssignedRefereeIds($matchId);

        if ($teamsAsReferees) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('pt.id', 'value'),
                    $db->quoteName('t.name', 'team_name'),
                    $db->quoteName('t.short_name'),
                ])
                ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
                ->where($db->quoteName('pt.project_id') . ' = :projectId')
                ->order($db->quoteName('t.name') . ' ASC')
                ->bind(':projectId', $projectId, ParameterType::INTEGER);
        } else {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('pref.id', 'value'),
                    $db->quoteName('p.firstname'),
                    $db->quoteName('p.nickname'),
                    $db->quoteName('p.lastname'),
                ])
                ->from($db->quoteName('#__sportsmanagement_project_referee', 'pref'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'sp') . ' ON ' . $db->quoteName('sp.id') . ' = ' . $db->quoteName('pref.person_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('sp.person_id'))
                ->where($db->quoteName('pref.project_id') . ' = :projectId')
                ->where($db->quoteName('p.published') . ' = 1')
                ->order($db->quoteName('p.lastname') . ' ASC, ' . $db->quoteName('p.firstname') . ' ASC')
                ->bind(':projectId', $projectId, ParameterType::INTEGER);
        }

        if ($assignedIds) {
            $query->whereNotIn(
                $teamsAsReferees ? $db->quoteName('pt.id') : $db->quoteName('pref.id'),
                $assignedIds,
                ParameterType::INTEGER
            );
        }

        $db->setQuery($query);
        $options = $db->loadObjectList() ?: [];

        foreach ($options as $option) {
            if ($teamsAsReferees) {
                $option->text = trim((string) ($option->team_name ?? $option->short_name ?? ''));
            } else {
                $nickname = trim((string) ($option->nickname ?? ''));
                $option->text = trim(
                    (string) ($option->lastname ?? '') . ', '
                    . (string) ($option->firstname ?? '')
                    . ($nickname !== '' ? ' (' . $nickname . ')' : '')
                );
            }
        }

        return $options;
    }

    /**
     * Load the existing referee assignments grouped by project position.
     * Supports individual referees and teams while retaining legacy position IDs.
     * @param int $projectId Project identifier.
     * @param int $matchId Match identifier.
     * @param bool $teamsAsReferees Whether teams officiate instead of people.
     * @return array<int,array<int,object>> Assigned referees keyed by project position.
     */
    public function getAssignedReferees(int $projectId, int $matchId, bool $teamsAsReferees = false): array
    {
        if ($projectId <= 0 || $matchId <= 0) {
            return [];
        }

        $positions = $this->getRefereePositions($projectId);
        $positionKeyById = [];
        foreach ($positions as $key => $position) {
            $positionKeyById[(int) ($position->position_id ?? 0)] = (int) $key;
        }

        $db = $this->getDatabase();
        if ($teamsAsReferees) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('mr.project_referee_id', 'value'),
                    $db->quoteName('mr.project_position_id'),
                    $db->quoteName('mr.ordering'),
                    $db->quoteName('t.name', 'team_name'),
                    $db->quoteName('t.short_name'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_referee', 'mr'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.id') . ' = ' . $db->quoteName('mr.project_referee_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
                ->where($db->quoteName('mr.match_id') . ' = :matchId')
                ->order($db->quoteName('mr.project_position_id') . ' ASC, ' . $db->quoteName('mr.ordering') . ' ASC')
                ->bind(':matchId', $matchId, ParameterType::INTEGER);
        } else {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('mr.project_referee_id', 'value'),
                    $db->quoteName('mr.project_position_id'),
                    $db->quoteName('mr.ordering'),
                    $db->quoteName('p.firstname'),
                    $db->quoteName('p.nickname'),
                    $db->quoteName('p.lastname'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_referee', 'mr'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_project_referee', 'pref') . ' ON ' . $db->quoteName('pref.id') . ' = ' . $db->quoteName('mr.project_referee_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_season_person_id', 'sp') . ' ON ' . $db->quoteName('sp.id') . ' = ' . $db->quoteName('pref.person_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('sp.person_id'))
                ->where($db->quoteName('mr.match_id') . ' = :matchId')
                ->order($db->quoteName('mr.project_position_id') . ' ASC, ' . $db->quoteName('mr.ordering') . ' ASC')
                ->bind(':matchId', $matchId, ParameterType::INTEGER);
        }

        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];
        $assigned = [];

        foreach ($rows as $row) {
            $positionKey = $positionKeyById[(int) ($row->project_position_id ?? 0)] ?? 0;
            if ($positionKey <= 0) {
                continue;
            }

            if ($teamsAsReferees) {
                $row->text = trim((string) ($row->team_name ?? $row->short_name ?? ''));
            } else {
                $nickname = trim((string) ($row->nickname ?? ''));
                $row->text = trim(
                    (string) ($row->lastname ?? '') . ', '
                    . (string) ($row->firstname ?? '')
                    . ($nickname !== '' ? ' (' . $nickname . ')' : '')
                );
            }

            $assigned[$positionKey][] = $row;
        }

        return $assigned;
    }

    /**
     * Read assigned players or staff for a persisted fixture and season team.
     * Keep the historic result keys used by the lineup and statistic layouts.
     */
    public function getMatchPersons(int $projectTeamId = 0, int $projectPositionId = 0, int $matchId = 0, string $table = 'player'): array
    {
        if ($projectTeamId <= 0 || $projectPositionId < 0 || !in_array($table, ['player', 'staff'], true)) {
            return [];
        }
        $match = $this->getMatchTeams($matchId);
        if (!$match || !in_array($projectTeamId, [$match->projectteam1_id, $match->projectteam2_id], true)) {
            return [];
        }
        $projectId = (int) $match->project_id;
        $db = $this->getDatabase();
        $id = $table === 'player' ? 'teamplayer_id' : 'team_staff_id';
        $query = $db->createQuery()
            ->select([
                $db->quoteName('mp.' . $id),
                $db->quoteName('mp.project_position_id'),
                $db->quoteName('mp.match_id'),
                $db->quoteName('mp.id', 'update_id'),
                $db->quoteName('pt.id', 'projectteam_id'),
                $db->quoteName('sp.id', 'value'),
                $db->quoteName('pl.firstname'),
                $db->quoteName('pl.nickname'),
                $db->quoteName('pl.lastname'),
                $db->quoteName('pl.knvbnr'),
                $db->quoteName('pos.name', 'positionname'),
                $db->quoteName('mp.project_position_id', 'position_id'),
                $db->quoteName('ppos.id', 'pposid'),
                $db->quoteName('mp.ordering', 'playerordering'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match_' . $table, 'mp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON ' . $db->quoteName('sp.id') . ' = ' . $db->quoteName('mp.' . $id))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('sp.team_id') . ' AND ' . $db->quoteName('st.season_id') . ' = ' . $db->quoteName('sp.season_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'pl') . ' ON ' . $db->quoteName('pl.id') . ' = ' . $db->quoteName('sp.person_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ppos.position_id = mp.project_position_id AND ppos.project_id = pt.project_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->where($db->quoteName('mp.match_id') . ' = :personMatchId')
            ->where($db->quoteName('pt.id') . ' = :personTeamId')
            ->where($db->quoteName('pt.project_id') . ' = :personProjectId')
            ->where($db->quoteName('pl.published') . ' = 1')
            ->bind(':personMatchId', $matchId, ParameterType::INTEGER)
            ->bind(':personTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':personProjectId', $projectId, ParameterType::INTEGER)
            ->order('mp.project_position_id, mp.ordering, pl.lastname, pl.firstname, mp.id');
        if ($table === 'player') {
            $query->select([$db->quoteName('mp.teamplayer_id', 'tpid'), $db->quoteName('mp.trikot_number')]);
        }
        if ($projectPositionId > 0) {
            $query->where($db->quoteName('mp.project_position_id') . ' = :personPositionId')
                ->bind(':personPositionId', $projectPositionId, ParameterType::INTEGER);
        }
        $db->setQuery($query);
        $people = $db->loadObjectList($id) ?: [];
        foreach ($people as $person) {
            $person->text = (string) $person->firstname . ':' . (string) $person->lastname;
        }
        return $people;
    }

    /**
     * Load available season registrations for a project team.
     * The team must participate in the supplied match; exclude assigned IDs.
     */
    public function getTeamPersons(int $teamId, array $excludeIds, int $personType, int $matchId): array
    {
        $match = $this->getMatchTeams($matchId);
        if (!$match || $teamId <= 0 || !in_array($personType, [1, 2], true)
            || !in_array($teamId, [$match->projectteam1_id, $match->projectteam2_id], true)) {
            return [];
        }
        $projectId = (int) $match->project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['sp.id AS value', 'sp.person_id', 'sp.jerseynumber',
                'pl.firstname', 'pl.nickname', 'pl.lastname', 'pos.name AS positionname'])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.id = pt.team_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON sp.team_id = st.team_id AND sp.season_id = st.season_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'pl') . ' ON pl.id = sp.person_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON pos.id = pl.position_id')
            ->where('pt.id = :availableTeamId')
            ->where('pt.project_id = :availableProjectId')
            ->where('sp.persontype = :availablePersonType')
            ->where('pl.published = 1')
            ->bind(':availableTeamId', $teamId, ParameterType::INTEGER)
            ->bind(':availableProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':availablePersonType', $personType, ParameterType::INTEGER)
            ->order('pl.lastname, pl.firstname, sp.id');
        $excluded = self::normaliseSelectionIds($excludeIds);
        if ($excluded) {
            $query->whereNotIn('sp.id', $excluded, ParameterType::INTEGER);
        }
        $db->setQuery($query);
        return $db->loadObjectList('value') ?: [];
    }

    /**
     * Load starting players for the fixture's team and optional project position.
     * Match player rows store the base position ID, not the project position ID.
     */
    public function getRoster(int $teamId = 0, int $projectPositionId = 0, int $matchId = 0, mixed $positionValue = null): array
    {
        $match = $this->getMatchTeams($matchId);
        if (!$match || $teamId <= 0 || $projectPositionId < 0
            || !in_array($teamId, [$match->projectteam1_id, $match->projectteam2_id], true)) {
            return [];
        }
        $projectId = (int) $match->project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['mp.id AS table_id', 'mp.match_id', 'mp.teamplayer_id AS value',
                'mp.trikot_number', 'mp.captain', 'pl.firstname', 'pl.nickname', 'pl.lastname',
                'pl.info', 'pl.ordering', 'pl.position_id AS person_position_id',
                'pos.name AS positionname', 'pos.id AS position_position_id',
                'sp.jerseynumber', 'sp.project_position_id AS stp_project_position_id'])
            ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp') . ' ON sp.id = mp.teamplayer_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'pl') . ' ON pl.id = sp.person_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = sp.team_id AND st.season_id = sp.season_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ppos.position_id = mp.project_position_id AND ppos.project_id = pt.project_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON pos.id = ppos.position_id')
            ->where('mp.match_id = :rosterMatchId')
            ->where('pt.id = :rosterTeamId')
            ->where('pt.project_id = :rosterProjectId')
            ->where('mp.came_in = 0')
            ->where('pl.published = 1')
            ->bind(':rosterMatchId', $matchId, ParameterType::INTEGER)
            ->bind(':rosterTeamId', $teamId, ParameterType::INTEGER)
            ->bind(':rosterProjectId', $projectId, ParameterType::INTEGER)
            ->order('mp.ordering ASC, mp.id ASC');
        if ($projectPositionId > 0) {
            $query->where('ppos.id = :rosterPositionId')
                ->bind(':rosterPositionId', $projectPositionId, ParameterType::INTEGER);
        }
        $db->setQuery($query);
        return $db->loadObjectList('value') ?: [];
    }

    /**
     * Load substitutions for one of the persisted fixture participants.
     * Preserve the historical team-keyed result for the lineup template.
     */
    public function getSubstitutions(int $teamId = 0, int $matchId = 0): array
    {
        $result = [$teamId => []];
        $match = $this->getMatchTeams($matchId);
        if (!$match || $teamId <= 0 || !in_array($teamId, [$match->projectteam1_id, $match->projectteam2_id], true)) {
            return $result;
        }
        $projectId = (int) $match->project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['mp.id', 'mp.came_in', 'mp.teamplayer_id', 'mp.match_id', 'mp.in_out_time',
                'p1.firstname', 'p1.nickname', 'p1.lastname',
                'p2.firstname AS out_firstname', 'p2.nickname AS out_nickname', 'p2.lastname AS out_lastname',
                'pos.name AS in_position'])
            ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp1') . ' ON sp1.id = mp.teamplayer_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = sp1.team_id AND st.season_id = sp1.season_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_person', 'p1') . ' ON p1.id = sp1.person_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON pos.id = p1.position_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_person_id', 'sp2') . ' ON sp2.id = mp.in_for AND sp2.team_id = sp1.team_id AND sp2.season_id = sp1.season_id')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_person', 'p2') . ' ON p2.id = sp2.person_id')
            ->where('mp.match_id = :subMatchId')
            ->where('pt.id = :subTeamId')
            ->where('pt.project_id = :subProjectId')
            ->where('mp.came_in > 0')
            ->bind(':subMatchId', $matchId, ParameterType::INTEGER)
            ->bind(':subTeamId', $teamId, ParameterType::INTEGER)
            ->bind(':subProjectId', $projectId, ParameterType::INTEGER)
            ->order('(mp.in_out_time+0), mp.id');
        $db->setQuery($query);
        $result[$teamId] = $db->loadObjectList() ?: [];
        return $result;
    }

    /**
     * Load statistic definitions assigned to project positions.
     * Retain existing statistic class instances for the editor templates.
     */
    public function getInputStats(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }
        require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/statistics/base.php';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('stat.id'),
                $db->quoteName('stat.name'),
                $db->quoteName('stat.short'),
                $db->quoteName('stat.class'),
                $db->quoteName('stat.icon'),
                $db->quoteName('stat.calculated'),
                $db->quoteName('ppos.position_id', 'posid'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic', 'stat'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position_statistic', 'ps') . ' ON ' . $db->quoteName('ps.statistic_id') . ' = ' . $db->quoteName('stat.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('ps.position_id'))
            ->where($db->quoteName('ppos.project_id') . ' = :statsProjectId')
            ->bind(':statsProjectId', $projectId, ParameterType::INTEGER)
            ->order('stat.ordering, ps.ordering, stat.id, ppos.position_id');
        $db->setQuery($query);
        $stats = [];
        foreach ($db->loadObjectList() ?: [] as $row) {
            if (!is_string($row->class) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $row->class)) {
                throw new \UnexpectedValueException('Invalid statistic class identifier.');
            }
            $key = (int) $row->id . ':' . (int) $row->posid;
            if (isset($stats[$key])) {
                continue;
            }
            $stat = \SMStatistic::getInstance($row->class);
            $stat->bind($row);
            $stat->set('position_id', $row->posid);
            $stats[$key] = $stat;
        }
        return array_values($stats);
    }

    /**
     * Return saved player statistic values indexed by project team, player and statistic.
     */
    public function getMatchStatsInput(int $matchId, int $homeId, int $awayId): array
    {
        return $this->loadStatisticValues($matchId, $homeId, $awayId, false);
    }

    /** Return saved staff statistic values with the same grouping. */
    public function getMatchStaffStatsInput(int $matchId = 0, int $homeId = 0, int $awayId = 0): array
    {
        return $this->loadStatisticValues($matchId, $homeId, $awayId, true);
    }

    /**
     * Read only statistics belonging to the persisted fixture participants.
     * The table and person column are selected exclusively from fixed names.
     */
    private function loadStatisticValues(int $matchId, int $homeId, int $awayId, bool $staff): array
    {
        $values = [$homeId => [], $awayId => []];
        $match = $this->getMatchTeams($matchId);
        if (!$match || $homeId !== $match->projectteam1_id || $awayId !== $match->projectteam2_id) {
            return $values;
        }
        $teamIds = array_values(array_unique(array_filter([$homeId, $awayId], static fn (int $id): bool => $id > 0)));
        if (!$teamIds) {
            return $values;
        }

        $db = $this->getDatabase();
        $personColumn = $staff ? 'team_staff_id' : 'teamplayer_id';
        $table = $staff ? '#__sportsmanagement_match_staff_statistic' : '#__sportsmanagement_match_statistic';
        $query = $db->createQuery()
            ->select([$db->quoteName('projectteam_id'), $db->quoteName($personColumn), $db->quoteName('statistic_id'), $db->quoteName('value')])
            ->from($db->quoteName($table))
            ->where($db->quoteName('match_id') . ' = :statMatchId')
            ->bind(':statMatchId', $matchId, ParameterType::INTEGER)
            ->whereIn($db->quoteName('projectteam_id'), $teamIds, ParameterType::INTEGER);
        $db->setQuery($query);
        foreach ($db->loadObjectList() ?: [] as $row) {
            $values[(int) $row->projectteam_id][(int) $row->{$personColumn}][(int) $row->statistic_id] = $row->value;
        }

        return $values;
    }

    /**
     * Load saved events with player and team labels for a persisted fixture.
     * @param int $matchId Fixture identifier.
     * @return array Event rows ordered by time.
     */
    public function getMatchEvents(int $matchId): array
    {
        if ($matchId <= 0) {
            return [];
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['me.*', 't.name AS team', 'et.name AS event', 'p.firstname', 'p.nickname', 'p.lastname'])
            ->from($db->quoteName('#__sportsmanagement_match_event', 'me'))
            ->join('LEFT', '#__sportsmanagement_season_team_person_id AS sp ON sp.id = me.teamplayer_id')
            ->join('LEFT', '#__sportsmanagement_person AS p ON p.id = sp.person_id')
            ->join('LEFT', '#__sportsmanagement_team AS t ON t.id = sp.team_id')
            ->join('LEFT', '#__sportsmanagement_eventtype AS et ON et.id = me.event_type_id')
            ->where('me.match_id = :timelineMatchId')
            ->bind(':timelineMatchId', $matchId, ParameterType::INTEGER)
            ->order('me.event_time ASC, me.id ASC');
        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];
        foreach ($rows as $row) {
            $row->player1 = trim((string) ($row->firstname ?? '') . ' ' . (string) ($row->nickname ?? '') . ' ' . (string) ($row->lastname ?? ''));
        }
        return $rows;
    }

    /**
     * Index existing basketball events once for both team editors.
     * Preserve every row in each cell so duplicate events are not silently lost.
     * @param int $matchId Fixture identifier.
     * @return array<int,array<int,array<int,array<int,object>>>> Events by team, player and event type.
     */
    public function getBasketballEventIndex(int $matchId): array
    {
        if ($matchId <= 0) {
            return [];
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['id', 'projectteam_id', 'teamplayer_id', 'event_type_id', 'event_sum', 'event_time', 'notice'])
            ->from($db->quoteName('#__sportsmanagement_match_event'))
            ->where($db->quoteName('match_id') . ' = :basketballMatchId')
            ->bind(':basketballMatchId', $matchId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');
        $db->setQuery($query);
        $index = [];
        foreach ($db->loadObjectList() ?: [] as $row) {
            $index[(int) $row->projectteam_id][(int) $row->teamplayer_id][(int) $row->event_type_id][] = $row;
        }
        return $index;
    }

    /**
     * Persist selected basketball cells without overwriting unrelated events.
     * @param int $matchId Persisted fixture identifier.
     * @param array $post Existing basketball editor form fields.
     * @return bool Whether the complete selection was saved.
     */
    public function saveBasketballEvents(int $matchId, array $post): bool
    {
        $app = $this->administratorApplication();
        if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
            return false;
        }
        $match = $this->getMatchTeams($matchId);
        if (!$match || (int) $match->project_id <= 0) {
            return false;
        }
        $allowedEvents = array_fill_keys(array_map(static fn ($row) => (int) $row->value,
            $this->getEventsOptions((int) $match->project_id, $matchId)), true);
        $existing = $this->getBasketballEventIndex($matchId);
        $changes = [];
        foreach (['h' => (int) $match->projectteam1_id, 'a' => (int) $match->projectteam2_id] as $side => $teamId) {
            $players = $this->getTeamPersons($teamId, [], 1, $matchId);
            foreach ($post as $key => $selected) {
                if (!preg_match('/^cid_' . $side . '([0-9]{1,5})$/D', (string) $key, $parts)) {
                    continue;
                }
                $rowIndex = $parts[1];
                $playerId = filter_var($post['player_id_' . $side . '_' . $rowIndex] ?? null, FILTER_VALIDATE_INT);
                if ($selected !== 'cb_' . $side || !$playerId || !isset($players[$playerId])
                    || (string) ($post['team_id_' . $side . '_' . $rowIndex] ?? '') !== (string) $teamId) {
                    return false;
                }
                foreach ($post as $field => $rawType) {
                    if (!preg_match('/^event_type_id_' . $side . '_' . $rowIndex . '_([0-9]{1,5})$/D', (string) $field, $cell)) {
                        continue;
                    }
                    $suffix = $side . '_' . $rowIndex . '_' . $cell[1];
                    $typeId = filter_var($rawType, FILTER_VALIDATE_INT);
                    $rawId = $post['event_id_' . $suffix] ?? null;
                    $rawSum = $post['event_sum_' . $suffix] ?? null;
                    $rawTime = $post['event_time_' . $suffix] ?? null;
                    $notice = $post['notice_' . $suffix] ?? null;
                    if (!$typeId || !isset($allowedEvents[$typeId]) || !is_scalar($rawId)
                        || !is_scalar($rawSum) || !is_scalar($rawTime) || !is_string($notice)
                        || strlen($notice) > 64) {
                        return false;
                    }
                    $id = $rawId === '' ? 0 : filter_var($rawId, FILTER_VALIDATE_INT);
                    $sum = trim((string) $rawSum);
                    $time = trim((string) $rawTime);
                    $rows = $existing[$teamId][$playerId][$typeId] ?? [];
                    if ($id === false || $id < 0 || count($rows) > 1
                        || $id !== (int) ($rows[0]->id ?? 0)
                        || ($sum !== '' && (!is_numeric($sum) || !is_finite((float) $sum) || (float) $sum < 0))
                        || ($time !== '' && filter_var($time, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]) === false)) {
                        return false;
                    }
                    if ($id === 0 && $sum === '' && $time === '' && $notice === '') {
                        // An empty cell is not an implicit deletion.
                        continue;
                    }
                    if ($id > 0 && $sum === '' && $time === '' && $notice === '') {
                        // Clearing all fields must not implicitly delete an existing event.
                        continue;
                    }
                    $key = $teamId . ':' . $playerId . ':' . $typeId;
                    if (isset($changes[$key])) {
                        return false;
                    }
                    $changes[$key] = (object) [
                        'id' => $id,
                        'match_id' => $matchId,
                        'projectteam_id' => $teamId,
                        'teamplayer_id' => $playerId,
                        'event_type_id' => $typeId,
                        'event_sum' => $sum === '' ? null : (float) $sum,
                        'event_time' => $time === '' ? 0 : (int) $time,
                        'notice' => $notice,
                        'modified' => gmdate('Y-m-d H:i:s'),
                        'modified_by' => (int) $app->getIdentity()->id,
                    ];
                }
            }
        }
        $db = $this->getDatabase();
        $db->transactionStart();
        try {
            foreach ($changes as $row) {
                $saved = $row->id > 0
                    ? $db->updateObject('#__sportsmanagement_match_event', $row, 'id', true)
                    : $db->insertObject('#__sportsmanagement_match_event', $row, 'id');
                if (!$saved) {
                    throw new \RuntimeException('Basketball event write failed.');
                }
            }
            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            throw $e;
        }
    }

    /**
     * Load commentary for one fixture from the resolved database.
     * @param int $matchId Fixture identifier.
     * @return array Commentary rows.
     */
    public function getMatchCommentary(int $matchId): array
    {
        if ($matchId <= 0) {
            return [];
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match_commentary'))
            ->where($db->quoteName('match_id') . ' = :commentaryMatchId')
            ->bind(':commentaryMatchId', $matchId, ParameterType::INTEGER)
            ->order('event_time DESC, id DESC');
        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    /**
     * Load validated referee identifiers already assigned to a fixture.
     * @param int $matchId Match identifier.
     * @return array<int,int> Distinct positive referee identifiers.
     */
    private function getAssignedRefereeIds(int $matchId): array
    {
        if ($matchId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('project_referee_id'))
            ->from($db->quoteName('#__sportsmanagement_match_referee'))
            ->where($db->quoteName('match_id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        $rows = $db->loadColumn();

        return self::normaliseSelectionIds(is_array($rows) ? $rows : []);
    }

    /**
     * Validate match IDs before any destructive related-data delete.
     * Accepts positive decimal IDs and Joomla ID:alias slugs,
     * deduplicates selections and rejects malformed or overflowing IDs.
     * @param mixed $values Raw match selections from Joomla controller.
     * @return array<int> Valid unique match identifiers.
     */
    private static function normaliseSelectionIds(mixed $values): array
    {
        $ids = [];

        foreach ((array) $values as $value) {
            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            $raw = trim((string) $value);

            if (!preg_match('/^([0-9]+)(?::[^:\\s,;]+)?$/D', $raw, $matches)) {
                continue;
            }

            $digits = ltrim($matches[1], '0');

            if ($digits === '') {
                continue;
            }

            $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id !== false) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Delete matches and their linked events, rosters and statistics.
     * Rejects malformed match selections, starts a database transaction,
     * verifies native record-level deletion permissions before removing
     * any relation-table rows and delegates match-row
     * deletion to Joomla's native parent model, rolling back on errors.
     * @param mixed $pks Selected match identifiers, by reference.
     * @param bool $manageTransaction Whether to own the transaction; false only within a caller-managed transaction.
     * @return bool True when the deletion succeeds or nothing is selected.
     */
    public function delete(&$pks, bool $manageTransaction = true)
    {
        $ids = self::normaliseSelectionIds($pks);

        if (!$ids) {
            return true;
        }

        $db = $this->getDatabase();
        $availableTables = array_flip($db->getTableList());
        $childTables = [
            '#__sportsmanagement_match_statistic',
            '#__sportsmanagement_match_staff_statistic',
            '#__sportsmanagement_match_staff',
            '#__sportsmanagement_match_event',
            '#__sportsmanagement_match_referee',
            '#__sportsmanagement_match_player',
            '#__sportsmanagement_match_commentary',
            '#__sportsmanagement_match_single',
        ];

        $transactionStarted = false;
        try {
            if ($manageTransaction) {
                $db->transactionStart();
                $transactionStarted = true;
            }

            // Joomla's parent delete may skip records denied by canDelete.
            // Check every selected record before touching its dependent data.
            $matchTable = $this->getTable();
            foreach ($ids as $id) {
                if (!$matchTable->load($id) || !$this->canDelete($matchTable)) {
                    throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'));
                }
            }

            foreach ($childTables as $table) {
                $resolved = $db->replacePrefix($table);

                if (!isset($availableTables[$resolved])) {
                    continue;
                }

                $query = $db->createQuery()
                    ->delete($db->quoteName($table))
                    ->whereIn($db->quoteName('match_id'), $ids, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
            }

            $deleteIds = $ids;

            if (!parent::delete($deleteIds)) {
                throw new \RuntimeException((string) $this->getError());
            }

            if ($transactionStarted) {
                $db->transactionCommit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                }
            }

            $this->setError($e->getMessage());
            return false;
        }
    }
}
