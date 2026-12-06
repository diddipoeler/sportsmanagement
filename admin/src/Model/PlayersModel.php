<?php
/**
 * Native Joomla 5/6 administrator list model for persons and players.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\Database\ParameterType;

/** Native Joomla 5/6 administrator list model for persons/players. */
final class PlayersModel extends SportsManagementListModel
{
    /**
     * Initialise the administrator players list with its default filters.
     *
     * @param mixed $config config value.
     */
    public function __construct($config = [])
    {
        $config['filter_fields'] = [
            'pl.lastname', 'pl.firstname', 'pl.nickname', 'pl.birthday', 'pl.country',
            'pl.position_id', 'pl.id', 'pl.picture', 'pl.ordering', 'pl.knvbnr',
            'pl.published', 'pl.modified', 'pl.modified_by', 'pl.checked_out',
            'pl.checked_out_time', 'pl.agegroup_id', 'ag.name', 'state',
            'sports_type', 'search_agegroup', 'search_nation',
        ];
        parent::__construct($config);
    }

    /**
     * Build the filtered query for persons and player assignments.
     * @return mixed
     */
    protected function getListQuery()
    {
        $app = $this->administratorApplication();
        $input = $app->getInput();
        $whichView = $input->getCmd('whichview');
        $layout = preg_replace('/_[34]$/', '', strtolower($input->getCmd('layout', 'default')));
        $assignLayout = in_array($layout, ['assignpersons', 'assignpersonsclub'], true);
        $assignClub = $input->getBool('assignclub') || $layout === 'assignpersonsclub';
        $option = 'com_sportsmanagement';

        $personType = $whichView === 'seasons' ? 0 : (int) $app->getUserState($option . '.persontype', 0);
        $projectId = $whichView === 'seasons' ? 0 : (int) $app->getUserState($option . '.pid', 0);
        $teamId = $whichView === 'seasons' ? 0 : (int) $app->getUserState($option . '.team_id', 0);
        $seasonId = $whichView === 'seasons' ? 0 : (int) $app->getUserState($option . '.season_id', 0);

        if ($assignLayout) {
            $seasonId = max(0, $input->getInt('season_id', $seasonId));
            $teamId = max(0, $input->getInt('team_id', $teamId));
            $personType = max(0, $input->getInt('persontype', $personType));
            $projectId = max(0, $input->getInt('project_id', $input->getInt('pid', $projectId)));
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('pl.*')
            ->select('pl.id AS id2')
            ->select('ag.name AS agegroup_name')
            ->select('uc.name AS editor')
            ->from($db->quoteName('#__sportsmanagement_person', 'pl'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_agegroup', 'ag') . ' ON ag.id = pl.agegroup_id')
            ->join('LEFT', $db->quoteName('#__users', 'uc') . ' ON uc.id = pl.checked_out');

        if ($assignLayout && $assignClub) {
            $query->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'sp') . ' ON sp.person_id = pl.id')
                ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON c.id = sp.club_id')
                ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON t.club_id = c.id');

            if ($seasonId > 0) {
                $query->where('sp.season_id = :assignClubSeasonId')
                    ->bind(':assignClubSeasonId', $seasonId, ParameterType::INTEGER);
            }

            if ($teamId > 0) {
                $query->where('t.id = :assignClubTeamId')
                    ->bind(':assignClubTeamId', $teamId, ParameterType::INTEGER);
            }
        } elseif ($assignLayout && $whichView !== 'seasons' && $seasonId > 0) {
            $query->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'sp') . ' ON sp.person_id = pl.id')
                ->where('sp.season_id = :assignSeasonPersonId')
                ->bind(':assignSeasonPersonId', $seasonId, ParameterType::INTEGER);
        }

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';

        if ($search !== '') {
            $needle = '%' . strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where(
                '(LOWER(pl.lastname) LIKE :playerLastSearch ESCAPE \'!\''
                . ' OR LOWER(pl.firstname) LIKE :playerFirstSearch ESCAPE \'!\''
                . ' OR LOWER(pl.nickname) LIKE :playerNickSearch ESCAPE \'!\''
                . ' OR LOWER(pl.info) LIKE :playerInfoSearch ESCAPE \'!\''
                . ' OR LOWER(pl.knvbnr) LIKE :playerRegistrationSearch ESCAPE \'!\')'
            )
                ->bind(':playerLastSearch', $needle, ParameterType::STRING)
                ->bind(':playerFirstSearch', $needle, ParameterType::STRING)
                ->bind(':playerNickSearch', $needle, ParameterType::STRING)
                ->bind(':playerInfoSearch', $needle, ParameterType::STRING)
                ->bind(':playerRegistrationSearch', $needle, ParameterType::STRING);
        }

        $nation = trim((string) $this->getState('filter.search_nation'));

        if ($nation !== '' && $nation !== '0') {
            $query->where('pl.country = :playerCountry')
                ->bind(':playerCountry', $nation, ParameterType::STRING);
        }

        $agegroup = (int) $this->getState('filter.search_agegroup');
        if ($agegroup > 0) {
            $query->where('pl.agegroup_id = :playerAgeGroup')
                ->bind(':playerAgeGroup', $agegroup, ParameterType::INTEGER);
        }

        $sportType = (int) $this->getState('filter.sports_type');
        if ($sportType > 0) {
            $query->where('pl.sports_type_id = :playerSportsType')
                ->bind(':playerSportsType', $sportType, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');
        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where('pl.published = :playerPublished')
                ->bind(':playerPublished', $published, ParameterType::INTEGER);
        }

        if ($assignLayout && !$assignClub && $seasonId > 0) {
            $sub = $db->createQuery()->select('stp.person_id');

            switch ($personType) {
                case 1:
                case 2:
                    $sub->from($db->quoteName('#__sportsmanagement_season_team_person_id', 'stp'))
                        ->where('stp.team_id = :assignedTeamId')
                        ->where('stp.season_id = :assignedSeasonId')
                        ->where('stp.persontype = :assignedPersonType');
                    $query->bind(':assignedTeamId', $teamId, ParameterType::INTEGER)
                        ->bind(':assignedSeasonId', $seasonId, ParameterType::INTEGER)
                        ->bind(':assignedPersonType', $personType, ParameterType::INTEGER);
                    break;
                case 3:
                    $sub->from($db->quoteName('#__sportsmanagement_season_person_id', 'stp'))
                        ->join('INNER', $db->quoteName('#__sportsmanagement_project_referee', 'pr') . ' ON pr.person_id = stp.id')
                        ->where('stp.season_id = :assignedRefSeasonId')
                        ->where('stp.persontype = 3')
                        ->where('pr.project_id = :assignedRefProjectId');
                    $query->bind(':assignedRefSeasonId', $seasonId, ParameterType::INTEGER)
                        ->bind(':assignedRefProjectId', $projectId, ParameterType::INTEGER);
                    break;
                default:
                    $sub->from($db->quoteName('#__sportsmanagement_season_person_id', 'stp'))
                        ->where('stp.season_id = :assignedSeasonOnlyId');
                    $query->bind(':assignedSeasonOnlyId', $seasonId, ParameterType::INTEGER);
                    break;
            }

            $query->where('pl.id NOT IN (' . $sub . ')');
        }

        if ($assignLayout && $assignClub && $seasonId > 0 && in_array($personType, [1, 2, 3], true)) {
            $sub = $db->createQuery()->select('stp.person_id');

            if ($personType === 3) {
                $sub->from($db->quoteName('#__sportsmanagement_season_person_id', 'stp'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_project_referee', 'pr') . ' ON pr.person_id = stp.id')
                    ->where('stp.season_id = :clubRefSeasonId')
                    ->where('stp.persontype = 3')
                    ->where('pr.project_id = :clubRefProjectId');
                $query->bind(':clubRefSeasonId', $seasonId, ParameterType::INTEGER)
                    ->bind(':clubRefProjectId', $projectId, ParameterType::INTEGER);
            } else {
                $sub->from($db->quoteName('#__sportsmanagement_season_team_person_id', 'stp'))
                    ->where('stp.team_id = :clubAssignedTeamId')
                    ->where('stp.season_id = :clubAssignedSeasonId')
                    ->where('stp.persontype = :clubAssignedPersonType');
                $query->bind(':clubAssignedTeamId', $teamId, ParameterType::INTEGER)
                    ->bind(':clubAssignedSeasonId', $seasonId, ParameterType::INTEGER)
                    ->bind(':clubAssignedPersonType', $personType, ParameterType::INTEGER);
            }

            $query->where('pl.id NOT IN (' . $sub . ')');
        }

        $orderMap = [
            'pl.lastname' => 'pl.lastname', 'pl.firstname' => 'pl.firstname',
            'pl.nickname' => 'pl.nickname', 'pl.birthday' => 'pl.birthday',
            'pl.country' => 'pl.country', 'pl.position_id' => 'pl.position_id',
            'pl.id' => 'pl.id', 'pl.knvbnr' => 'pl.knvbnr',
            'pl.published' => 'pl.published', 'ag.name' => 'ag.name',
        ];
        $ordering = (string) $this->getState('list.ordering', 'pl.lastname');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC'));
        $query->order(($orderMap[$ordering] ?? 'pl.lastname') . ' ' . ($direction === 'DESC' ? 'DESC' : 'ASC'));

        return $query;
    }

    /**
     * List persons eligible for assignment to selected teams.
     * @return array
     */
    public function getPersonsToAssign(): array
    {
        $ids = self::normaliseSelectedIds(
            $this->administratorApplication()->getInput()->get('cid', [], 'array')
        );

        if (!$ids) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['pl.id', 'pl.firstname', 'pl.nickname', 'pl.lastname'])
            ->from($db->quoteName('#__sportsmanagement_person', 'pl'))
            ->whereIn($db->quoteName('pl.id'), $ids, ParameterType::INTEGER)
            ->where('pl.published = 1');

        return $db->setQuery($query)->loadObjectList();
    }

    /** Accept only positive, strictly decimal selected-person IDs. */
    private static function normaliseSelectedIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $valid = [];
        $max = (string) PHP_INT_MAX;

        foreach ($ids as $value) {
            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            $raw = trim((string) $value);

            if ($raw === '' || !ctype_digit($raw)) {
                continue;
            }

            $digits = ltrim($raw, '0');
            $digits = $digits === '' ? '0' : $digits;

            if ($digits === '0'
                || strlen($digits) > strlen($max)
                || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
                continue;
            }

            $id = (int) $digits;
            $valid[$id] = $id;
        }

        return array_values($valid);
    }

    /**
     * Load project teams for person assignment selection.
     * @return array
     */
    public function getProjectTeamList(): array
    {
        $projectId = (int) $this->administratorApplication()->getUserState('com_sportsmanagement.pid', 0);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('t.id AS value, t.name AS text')
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = t.id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->where('pt.project_id = :projectTeamListProjectId')
            ->bind(':projectTeamListProjectId', $projectId, ParameterType::INTEGER)
            ->order('t.name ASC');

        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * Resolve the display name of the specified team.
     *
     * @param mixed $teamId teamId value.
     * @return string
     */
    public function getTeamName($teamId): string
    {
        $teamId = max(0, (int) $teamId);
        if ($teamId === 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('name')
            ->from($db->quoteName('#__sportsmanagement_team'))
            ->where('id = :teamNameId')
            ->bind(':teamNameId', $teamId, ParameterType::INTEGER);
        return (string) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Resolve the display name of a project team.
     *
     * @param mixed $projectTeamId projectTeamId value.
     * @return string
     */
    public function getProjectTeamName($projectTeamId): string
    {
        $projectTeamId = max(0, (int) $projectTeamId);
        if ($projectTeamId === 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('t.name')
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = t.id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
            ->where('pt.id = :projectTeamNameId')
            ->bind(':projectTeamNameId', $projectTeamId, ParameterType::INTEGER);
        return (string) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Load all matching persons for the current list filters.
     * @return array
     */
    public function getPersons(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id AS value, lastname, firstname, info, weight, height, picture, birthday, notes, nickname, knvbnr, country, phone, mobile, email')
            ->from($db->quoteName('#__sportsmanagement_person'))
            ->where('published = 1')
            ->order('lastname ASC');
        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * Build person selection records for an administrator form.
     * @return array
     */
    public function getPersonListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id, id AS value, firstname, lastname, nickname, birthday, info')
            ->select('LOWER(lastname) AS low_lastname, LOWER(firstname) AS low_firstname, LOWER(nickname) AS low_nickname')
            ->from($db->quoteName('#__sportsmanagement_person'))
            ->where("firstname <> '!Unknown'")
            ->where("lastname <> '!Player'")
            ->where("nickname <> '!Ghost'")
            ->order('lastname ASC, firstname ASC');
        $results = $db->setQuery($query)->loadObjectList();

        foreach ($results as $person) {
            $text = $person->lastname . ',' . $person->firstname;
            if (!empty($person->nickname)) {
                $text .= " '" . $person->nickname . "'";
            }
            if (!empty($person->birthday) && $person->birthday !== '0000-00-00') {
                $text .= ' (' . $person->birthday . ')';
            }
            $person->text = $text;
        }

        return $results;
    }

    /**
     * List the available playing or staff positions.
     * @return array
     */
    public function getPositionOptions(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id AS value, name AS text')
            ->from($db->quoteName('#__sportsmanagement_position'))
            ->where('published = 1')
            ->order('name ASC');
        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * List age-group options for the active player filter.
     * @return array
     */
    public function getAgeGroupOptions(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('id AS value, name AS text')
            ->from($db->quoteName('#__sportsmanagement_agegroup'))
            ->where('published = 1')
            ->order('name ASC');
        return $db->setQuery($query)->loadObjectList();
    }

    /**
     * Resolve the selected project's display name.
     *
     * @param int $projectId projectId value.
     * @return string
     */
    public function getProjectName(int $projectId): string
    {
        if ($projectId <= 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('name')
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where('id = :playerProjectNameId')
            ->bind(':playerProjectNameId', $projectId, ParameterType::INTEGER);
        return (string) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * Restore player list filters and sorting from Joomla user state.
     *
     * @param mixed $ordering ordering value.
     * @param mixed $direction direction value.
     * @return mixed
     */
    protected function populateState($ordering = 'pl.lastname', $direction = 'ASC')
    {
        $ordering = $ordering ?: 'pl.lastname';
        $direction = $direction ?: 'ASC';
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        // Native search tools take precedence over explicitly submitted legacy filters.
        $input = $app->getInput();
        $native = $input->get('filter', [], 'array');
        $native = is_array($native) ? $native : [];
        $saved = $app->getUserState($this->context . '.filter', []);
        $saved = is_array($saved) ? $saved : [];
        foreach (['search', 'state', 'sports_type', 'search_nation', 'search_agegroup'] as $filter) {
            $legacy = 'filter_' . $filter;
            if (array_key_exists($filter, $native)) {
                $raw = $native[$filter];
            } elseif ($input->exists($legacy)) {
                $raw = $input->get($legacy, '', 'raw');
            } else {
                continue;
            }
            $value = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
            $this->setState('filter.' . $filter, $value);
            $saved[$filter] = $value;
        }
        $app->setUserState($this->context . '.filter', $saved);

        if ($input->exists('limit')) {
            $limit = max(0, $input->getInt('limit', (int) $app->get('list_limit', 20)));
            $this->setState('list.limit', $limit);
        }

        if ($input->exists('limitstart')) {
            $this->setState('list.start', max(0, $input->getInt('limitstart')));
        }

        if ($input->exists('filter_order')) {
            $order = $input->getCmd('filter_order', 'pl.lastname');
            $this->setState('list.ordering', in_array($order, $this->filter_fields, true) ? $order : 'pl.lastname');
        }

        if ($input->exists('filter_order_Dir')) {
            $dir = strtoupper($input->getCmd('filter_order_Dir', 'ASC'));
            $this->setState('list.direction', $dir === 'DESC' ? 'DESC' : 'ASC');
        }
    }
}
