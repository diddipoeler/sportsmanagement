<?php
/**
 * Native Joomla 5/6 list and compatibility model for project teams.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\ProjectRelationService;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 list and compatibility model for project teams.
 *
 * The historic public helper methods are intentionally retained because project,
 * match and modal views still call them directly.
 */
final class ProjectteamsModel extends SportsManagementListModel
{
    public static int $_project_id = 0;
    public static int $_division_id = 0;
    public static array $_pro_teams_in_used = [];

    public string $_identifier = 'pteams';
    public int $_season_id = 0;
    public int $project_art_id = 0;
    public int $sports_type_id = 0;

    private ?ProjectRelationService $relations = null;
    private ?object $project = null;

    /**
     * Initialise the project-team list model and Joomla list filters.
     *
     * @param mixed $config config input.
     * @param ?MVCFactoryInterface $factory factory input.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            't.name', 'name', 't.lastname', 'ppl.lastname', 'lastname',
            'tl.admin', 'pt.admin', 'd.name', 'division', 'obj.country', 'c.country', 'country',
            'tl.picture', 'pt.picture', 'tl.matches_finally', 'pt.matches_finally', 'matches_finally',
            'pt.start_points', 'start_points', 'pt.penalty_points', 'penalty_points',
            'pt.is_in_score', 'is_in_score', 'pt.use_finally', 'use_finally',
            'pt.published', 'published', 'state', 'tl.id', 'pt.id', 'id',
            'st.team_id', 'team_id', 'st.id', 'season_team_id',
            'tl.ordering', 'pt.ordering', 't.ordering',
        ];
        parent::__construct($config, $factory);
    }

    /**
     * Restore selected project, division and pagination filters.
     *
     * @param mixed $ordering ordering input.
     * @param mixed $direction direction input.
     * @return mixed
     */
    protected function populateState($ordering = 't.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $projectId = $input->getInt('pid', 0) ?: (int) $app->getUserState('com_sportsmanagement.pid', 0);
        $divisionId = $input->getInt('division', 0);

        self::$_project_id = $projectId;
        self::$_division_id = $divisionId;
        $this->setState('filter.pid', $projectId);

        if ($projectId > 0) {
            $app->setUserState('com_sportsmanagement.pid', $projectId);
        }

        foreach ([
            'search_nation' => 'filter_search_nation',
            'search_division' => 'filter_search_division',
            'playground_id' => 'filter_playground_id',
            'is_in_score' => 'filter_is_in_score',
            'use_finally' => 'filter_use_finally',
        ] as $state => $request) {
            if ((string) $this->getState('filter.' . $state) === '') {
                $value = $input->getString($request, '');

                if ($value !== '') {
                    $this->setState('filter.' . $state, $value);
                }
            }
        }

        $project = $this->getProjectContext();

        if ($project) {
            $this->_season_id = (int) $project->season_id;
            $this->project_art_id = (int) $project->project_art_id;
            $this->sports_type_id = (int) $project->sports_type_id;
            $app->setUserState('com_sportsmanagement.season_id', $this->_season_id);
            $app->setUserState('com_sportsmanagement.project_art_id', $this->project_art_id);
            $app->setUserState('com_sportsmanagement.sports_type_id', $this->sports_type_id);

            if ($this->project_art_id === 3 && (string) $this->getState('list.ordering') === 't.name') {
                $this->setState('list.ordering', 'ppl.lastname');
            }
        }
    }

    /**
     * Build the project-team listing query using current filters.
     * @return mixed
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $project = $this->getProjectContext();
        $projectId = (int) ($project->id ?? 0);
        $seasonId = (int) ($project->season_id ?? 0);
        $individual = (int) ($project->project_art_id ?? 0) === 3;

        $query = $db->createQuery()
            ->select('pt.*')
            ->select([
                $db->quoteName('pt.id', 'projectteamid'),
                $db->quoteName('pt.team_id', 'season_relation_id'),
                $db->quoteName('u.name', 'editor'),
                $db->quoteName('u.email', 'email'),
                $db->quoteName('u.email', 'admin_email'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pt.admin')
            )
            ->where($db->quoteName('pt.project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        if ($projectId <= 0) {
            $query->where('1 = 0');
        }

        if ($individual) {
            $query->select([
                $db->quoteName('sp.id', 'season_team_id'),
                $db->quoteName('sp.person_id', 'team_id'),
                "CONCAT_WS(', ', ppl.lastname, ppl.firstname) AS " . $db->quoteName('name'),
                $db->quoteName('ppl.lastname'),
                $db->quoteName('ppl.firstname'),
                $db->quoteName('ppl.notes'),
                $db->quoteName('se.name', 'seasonname'),
                '0 AS ' . $db->quoteName('playercount'),
                '0 AS ' . $db->quoteName('staffcount'),
                '0 AS ' . $db->quoteName('club_id'),
                "'' AS " . $db->quoteName('clubname'),
                "'' AS " . $db->quoteName('club_email'),
                "'' AS " . $db->quoteName('club_logo'),
                "'' AS " . $db->quoteName('club_logo_small'),
                "'' AS " . $db->quoteName('club_logo_middle'),
                "'' AS " . $db->quoteName('country'),
                "'' AS " . $db->quoteName('latitude'),
                "'' AS " . $db->quoteName('longitude'),
                "'' AS " . $db->quoteName('location'),
                "'' AS " . $db->quoteName('address'),
                "'' AS " . $db->quoteName('zipcode'),
                "'' AS " . $db->quoteName('founded_year'),
                "'' AS " . $db->quoteName('unique_id'),
                "'' AS " . $db->quoteName('division_name'),
                "'' AS " . $db->quoteName('playground_name'),
                "'' AS " . $db->quoteName('playground_picture'),
            ])
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_person_id', 'sp')
                    . ' ON ' . $db->quoteName('sp.id') . ' = ' . $db->quoteName('pt.team_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_person', 'ppl')
                    . ' ON ' . $db->quoteName('ppl.id') . ' = ' . $db->quoteName('sp.person_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season', 'se')
                    . ' ON ' . $db->quoteName('se.id') . ' = ' . $db->quoteName('sp.season_id')
                );
        } else {
            // Joomla removes the SELECT expressions for pagination totals.
            // A bound parameter used only there would survive as an orphan.
            // The season ID was cast to int above, so an integer SQL literal is safe.
            $playerCount = '(SELECT COUNT(tp1.id) FROM '
                . $db->quoteName('#__sportsmanagement_season_team_person_id') . ' AS tp1'
                . ' WHERE tp1.team_id = st.team_id AND tp1.season_id = ' . $seasonId
                . ' AND tp1.persontype = 1 AND tp1.published = 1)';
            $staffCount = '(SELECT COUNT(tp2.id) FROM '
                . $db->quoteName('#__sportsmanagement_season_team_person_id') . ' AS tp2'
                . ' WHERE tp2.team_id = st.team_id AND tp2.season_id = ' . $seasonId
                . ' AND tp2.persontype = 2 AND tp2.published = 1)';

            $query->select([
                $db->quoteName('st.id', 'season_team_id'),
                $db->quoteName('st.team_id', 'team_id'),
                $db->quoteName('t.name'),
                $db->quoteName('t.short_name'),
                $db->quoteName('t.middle_name'),
                $db->quoteName('t.club_id'),
                $db->quoteName('t.info', 'team_info'),
                $db->quoteName('se.name', 'seasonname'),
                $db->quoteName('c.name', 'clubname'),
                $db->quoteName('c.email', 'club_email'),
                $db->quoteName('c.logo_big', 'club_logo'),
                $db->quoteName('c.logo_small', 'club_logo_small'),
                $db->quoteName('c.logo_middle', 'club_logo_middle'),
                $db->quoteName('c.country'),
                $db->quoteName('c.latitude'),
                $db->quoteName('c.longitude'),
                $db->quoteName('c.location'),
                $db->quoteName('c.address'),
                $db->quoteName('c.zipcode'),
                $db->quoteName('c.founded_year'),
                $db->quoteName('c.unique_id'),
                $db->quoteName('d.name', 'division_name'),
                $db->quoteName('plg.name', 'playground_name'),
                $db->quoteName('plg.picture', 'playground_picture'),
                $playerCount . ' AS ' . $db->quoteName('playercount'),
                $staffCount . ' AS ' . $db->quoteName('staffcount'),
            ])
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season', 'se')
                    . ' ON ' . $db->quoteName('se.id') . ' = ' . $db->quoteName('st.season_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_team', 't')
                    . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_club', 'c')
                    . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_division', 'd')
                    . ' ON ' . $db->quoteName('d.id') . ' = ' . $db->quoteName('pt.division_id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_playground', 'plg')
                    . ' ON ' . $db->quoteName('plg.id') . ' = ' . $db->quoteName('pt.standard_playground')
                );
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $token = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

            if ($individual) {
                $query->where(
                    '(LOWER(' . $db->quoteName('ppl.lastname') . ") LIKE LOWER(:personLastSearch) ESCAPE '!'"
                    . ' OR LOWER(' . $db->quoteName('ppl.firstname') . ") LIKE LOWER(:personFirstSearch) ESCAPE '!' )"
                )->bind(':personLastSearch', $token, ParameterType::STRING)
                    ->bind(':personFirstSearch', $token, ParameterType::STRING);
            } else {
                $query->where(
                    '(LOWER(' . $db->quoteName('t.name') . ") LIKE LOWER(:teamSearch) ESCAPE '!'"
                    . ' OR LOWER(' . $db->quoteName('c.name') . ") LIKE LOWER(:clubSearch) ESCAPE '!' )"
                )->bind(':teamSearch', $token, ParameterType::STRING)
                    ->bind(':clubSearch', $token, ParameterType::STRING);
            }
        }

        $state = $this->getState('filter.state');
        if ($state !== '' && is_numeric($state)) {
            $publishedState = (int) $state;
            $query->where($db->quoteName('pt.published') . ' = :publishedState')
                ->bind(':publishedState', $publishedState, ParameterType::INTEGER);
        }

        $inScore = $this->getState('filter.is_in_score');
        if ($inScore !== '' && is_numeric($inScore)) {
            $scoreState = (int) $inScore;
            $query->where($db->quoteName('pt.is_in_score') . ' = :scoreState')
                ->bind(':scoreState', $scoreState, ParameterType::INTEGER);
        }

        $useFinally = $this->getState('filter.use_finally');
        if ($useFinally !== '' && is_numeric($useFinally)) {
            $finallyState = (int) $useFinally;
            $query->where($db->quoteName('pt.use_finally') . ' = :finallyState')
                ->bind(':finallyState', $finallyState, ParameterType::INTEGER);
        }

        $division = (int) $this->getState('filter.search_division');
        if (!$individual && $division > 0) {
            $query->where($db->quoteName('pt.division_id') . ' = :divisionId')
                ->bind(':divisionId', $division, ParameterType::INTEGER);
        }

        $nation = trim((string) $this->getState('filter.search_nation'));
        if (!$individual && $nation !== '') {
            $query->where($db->quoteName('c.country') . ' = :country')
                ->bind(':country', $nation, ParameterType::STRING);
        }

        $playgroundFilter = $this->getState('filter.playground_id');
        if (!$individual && $playgroundFilter !== '' && is_numeric($playgroundFilter)) {
            $query->where(
                (int) $playgroundFilter === 1
                    ? $db->quoteName('pt.standard_playground') . ' IS NOT NULL AND '
                        . $db->quoteName('pt.standard_playground') . ' > 0'
                    : '(' . $db->quoteName('pt.standard_playground') . ' IS NULL OR '
                        . $db->quoteName('pt.standard_playground') . ' = 0)'
            );
        }

        $nameOrder = $individual ? $db->quoteName('ppl.lastname') : $db->quoteName('t.name');
        $map = [
            't.name' => $nameOrder,
            'name' => $nameOrder,
            't.lastname' => $nameOrder,
            'ppl.lastname' => $nameOrder,
            'lastname' => $nameOrder,
            'tl.admin' => $db->quoteName('pt.admin'),
            'pt.admin' => $db->quoteName('pt.admin'),
            'd.name' => $individual ? $db->quoteName('pt.id') : $db->quoteName('d.name'),
            'division' => $individual ? $db->quoteName('pt.id') : $db->quoteName('d.name'),
            'obj.country' => $individual ? $db->quoteName('pt.id') : $db->quoteName('c.country'),
            'c.country' => $individual ? $db->quoteName('pt.id') : $db->quoteName('c.country'),
            'country' => $individual ? $db->quoteName('pt.id') : $db->quoteName('c.country'),
            'tl.picture' => $db->quoteName('pt.picture'),
            'pt.picture' => $db->quoteName('pt.picture'),
            'tl.matches_finally' => $db->quoteName('pt.matches_finally'),
            'pt.matches_finally' => $db->quoteName('pt.matches_finally'),
            'matches_finally' => $db->quoteName('pt.matches_finally'),
            'pt.start_points' => $db->quoteName('pt.start_points'),
            'start_points' => $db->quoteName('pt.start_points'),
            'pt.penalty_points' => $db->quoteName('pt.penalty_points'),
            'penalty_points' => $db->quoteName('pt.penalty_points'),
            'pt.is_in_score' => $db->quoteName('pt.is_in_score'),
            'is_in_score' => $db->quoteName('pt.is_in_score'),
            'pt.use_finally' => $db->quoteName('pt.use_finally'),
            'use_finally' => $db->quoteName('pt.use_finally'),
            'pt.published' => $db->quoteName('pt.published'),
            'published' => $db->quoteName('pt.published'),
            'state' => $db->quoteName('pt.published'),
            'tl.id' => $db->quoteName('pt.id'),
            'pt.id' => $db->quoteName('pt.id'),
            'id' => $db->quoteName('pt.id'),
            'st.id' => $individual ? $db->quoteName('sp.id') : $db->quoteName('st.id'),
            'season_team_id' => $individual ? $db->quoteName('sp.id') : $db->quoteName('st.id'),
            'st.team_id' => $individual ? $db->quoteName('sp.person_id') : $db->quoteName('st.team_id'),
            'team_id' => $individual ? $db->quoteName('sp.person_id') : $db->quoteName('st.team_id'),
            'tl.ordering' => $db->quoteName('pt.ordering'),
            'pt.ordering' => $db->quoteName('pt.ordering'),
            't.ordering' => $individual ? $db->quoteName('ppl.ordering') : $db->quoteName('t.ordering'),
        ];

        $ordering = (string) $this->getState('list.ordering', $individual ? 'ppl.lastname' : 't.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($map[$ordering] ?? $nameOrder) . ' ' . $direction);

        return $query;
    }

    /**
     * Scope cached lists and pagination totals to the selected project and filters.
     * @param string $id Optional cache-purpose prefix.
     * @return string Project- and filter-specific Joomla cache key.
     */
    protected function getStoreId($id = '')
    {
        $filters = [];
        foreach (['pid', 'search', 'state', 'is_in_score', 'use_finally', 'search_division', 'search_nation', 'playground_id'] as $filter) {
            $value = $this->getState('filter.' . $filter);
            $filters[] = is_scalar($value) ? (string) $value : '';
        }

        return parent::getStoreId($id . ':' . serialize($filters));
    }

    /**
     * Load the selected project's competition and season context.
     * @return ?object
     */
    public function getProjectContext(): ?object
    {
        $projectId = (int) $this->getState('filter.pid');

        if ($this->project === null || (int) $this->project->id !== $projectId) {
            $this->project = $this->relationService()->getProject($projectId);
        }

        return $this->project;
    }

    /**
     * Find projects matching the selected league and season.
     *
     * @param int $seasonId seasonId input.
     * @param int $leagueId leagueId input.
     * @return array
     */
    public function getProjectsByLeagueSeason(int $seasonId, int $leagueId): array
    {
        if ($seasonId <= 0 || $leagueId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('name', 'info'),
                $db->quoteName('picture'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('season_id') . ' = :projectSeasonId')
            ->where($db->quoteName('league_id') . ' = :projectLeagueId')
            ->order($db->quoteName('name') . ' ASC')
            ->bind(':projectSeasonId', $seasonId, ParameterType::INTEGER)
            ->bind(':projectLeagueId', $leagueId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * List division options for the active project.
     * @return array
     */
    public function getDivisionOptions(): array
    {
        return $this->relationService()->getDivisions((int) $this->getState('filter.pid'));
    }

    /**
     * List playground options for assigning project teams.
     * @return array
     */
    public function getPlaygroundOptions(): array
    {
        return $this->relationService()->getPlaygrounds();
    }

    /**
     * Read one division-specific scoring field of a project team.
     *
     * @param mixed $project_id project id input.
     * @param mixed $projectteamid projectteamid input.
     * @param mixed $division_id division id input.
     * @param mixed $field field input.
     * @return mixed
     */
    public function getProjectTeamDivisionPoints($project_id = 0, $projectteamid = 0, $division_id = 0, $field = '')
    {
        $allowed = [
            'start_points', 'matches_finally', 'points_finally', 'neg_points_finally',
            'penalty_points', 'won_finally', 'draws_finally', 'lost_finally',
            'homegoals_finally', 'guestgoals_finally', 'diffgoals_finally',
        ];
        $field = (string) $field;

        if (!in_array($field, $allowed, true)) {
            return 0;
        }

        $projectId = (int) $project_id;
        $projectTeamId = (int) $projectteamid;
        $divisionId = (int) $division_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName($field))
            ->from($db->quoteName('#__sportsmanagement_project_team_division'))
            ->where($db->quoteName('project_id') . ' = :pointsProjectId')
            ->where($db->quoteName('team_id') . ' = :pointsProjectTeamId')
            ->where($db->quoteName('division_id') . ' = :pointsDivisionId')
            ->bind(':pointsProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':pointsProjectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':pointsDivisionId', $divisionId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return $db->loadResult() ?? 0;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return 0;
        }
    }

    /**
     * Check whether a project team is assigned to a division.
     *
     * @param mixed $projectteamid projectteamid input.
     * @param mixed $id id input.
     * @param mixed $project_id project id input.
     * @param mixed $team_id team id input.
     * @return bool
     */
    public function checkProjectTeamDivision($projectteamid = 0, $id = 0, $project_id = 0, $team_id = 0): bool
    {
        $projectTeamId = (int) $projectteamid;
        $projectId = (int) $project_id;

        if ($projectTeamId <= 0 || $projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();

        try {
            foreach ($this->relationService()->getDivisions($projectId) as $division) {
                $divisionId = (int) ($division->value ?? 0);

                if ($divisionId <= 0) {
                    continue;
                }

                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__sportsmanagement_project_team_division'))
                    ->where($db->quoteName('project_id') . ' = :divisionProjectId')
                    ->where($db->quoteName('team_id') . ' = :divisionProjectTeamId')
                    ->where($db->quoteName('division_id') . ' = :divisionId')
                    ->bind(':divisionProjectId', $projectId, ParameterType::INTEGER)
                    ->bind(':divisionProjectTeamId', $projectTeamId, ParameterType::INTEGER)
                    ->bind(':divisionId', $divisionId, ParameterType::INTEGER);
                $db->setQuery($query);

                if ((int) $db->loadResult() === 0) {
                    $databaseWriteRecord1 = (object) [
                        'project_id' => $projectId,
                        'team_id' => $projectTeamId,
                        'division_id' => $divisionId,
                    ];
                    $db->insertObject('#__sportsmanagement_project_team_division', $databaseWriteRecord1);
                }
            }

            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Add a team to the selected project using the season relation.
     *
     * @param mixed $team_id team id input.
     * @param mixed $project_id project id input.
     * @return bool
     */
    public function addNewProjectTeam($team_id, $project_id): bool
    {
        $teamId = (int) $team_id;
        $projectId = (int) $project_id;

        if ($teamId <= 0 || $projectId <= 0) {
            return false;
        }

        $context = $this->loadProjectSelectionContext($projectId);

        if (!$context || (int) $context->season_id <= 0) {
            return false;
        }

        $db = $this->getDatabase();

        try {
            $db->transactionStart();
            $seasonTeamId = $this->ensureSeasonTeamId($teamId, (int) $context->season_id);

            if ($seasonTeamId <= 0) {
                throw new \RuntimeException('Unable to create season-team relation.');
            }

            $this->ensureProjectTeamId($projectId, $seasonTeamId);
            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Store submitted project-team data while maintaining relations.
     *
     * @param mixed $data data input.
     * @return bool
     */
    public function store($data): bool
    {
        $projectId = (int) ($data['id'] ?? 0);
        $selected = $this->normaliseIds($data['project_teamslist'] ?? []);

        if ($projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();

        try {
            $query = $db->createQuery()
                ->select([$db->quoteName('id'), $db->quoteName('team_id')])
                ->from($db->quoteName('#__sportsmanagement_project_team'))
                ->where($db->quoteName('project_id') . ' = :storeProjectId')
                ->bind(':storeProjectId', $projectId, ParameterType::INTEGER);
            $db->setQuery($query);
            $current = $db->loadObjectList() ?: [];
            $currentByRelation = [];

            foreach ($current as $row) {
                $currentByRelation[(int) $row->team_id] = (int) $row->id;
            }

            $removeIds = [];
            foreach ($currentByRelation as $relationId => $projectTeamId) {
                if (!in_array($relationId, $selected, true)) {
                    $removeIds[] = $projectTeamId;
                }
            }

            $db->transactionStart();

            if ($removeIds) {
                foreach (['projectteam1_id', 'projectteam2_id'] as $field) {
                    $query = $db->createQuery();
                    $removePlaceholders = $query->bindArray($removeIds, ParameterType::INTEGER);
                    $query->update($db->quoteName('#__sportsmanagement_match'))
                        ->set($db->quoteName($field) . ' = NULL')
                        ->where($db->quoteName($field) . ' IN (' . implode(',', $removePlaceholders) . ')');
                    $db->setQuery($query);
                    $db->execute();
                }

                $query = $db->createQuery();
                $removePlaceholders = $query->bindArray($removeIds, ParameterType::INTEGER);
                $query->delete($db->quoteName('#__sportsmanagement_project_team'))
                    ->where($db->quoteName('id') . ' IN (' . implode(',', $removePlaceholders) . ')');
                $db->setQuery($query);
                $db->execute();
            }

            foreach ($selected as $seasonRelationId) {
                if (!isset($currentByRelation[$seasonRelationId])) {
                    $databaseWriteRecord2 = (object) ['project_id' => $projectId, 'team_id' => $seasonRelationId];
                    $db->insertObject('#__sportsmanagement_project_team', $databaseWriteRecord2);
                }
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Load country-specific teams and their picture metadata.
     * @return array
     */
    public function getCountryTeamsPicture(): array
    {
        $project = $this->getProjectContext();

        if (!$project) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([$db->quoteName('t.id'), $db->quoteName('c.logo_big', 'picture')])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_club', 'c')
                . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
            )
            ->order($db->quoteName('t.name') . ' ASC');

        if (!empty($project->country)) {
            $country = (string) $project->country;
            $query->where($db->quoteName('c.country') . ' = :pictureCountry')
                ->bind(':pictureCountry', $country, ParameterType::STRING);
        }

        try {
            $db->setQuery($query);
            return $db->loadAssocList('id', 'picture') ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * List teams belonging to the specified season.
     *
     * @param mixed $season_id season id input.
     * @return array
     */
    public function getCountryTeams($season_id = 0): array
    {
        $project = $this->getProjectContext();
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('t.id', 'value'),
                $db->quoteName('t.name', 'text'),
                $db->quoteName('t.short_name'),
                $db->quoteName('a.name', 'info'),
                $db->quoteName('c.logo_big', 'picture'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_club', 'c')
                . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_agegroup', 'a')
                . ' ON ' . $db->quoteName('a.id') . ' = ' . $db->quoteName('t.agegroup_id')
            )
            ->order($db->quoteName('t.name') . ' ASC');

        if ($project && !empty($project->country)) {
            $country = (string) $project->country;
            $query->where($db->quoteName('c.country') . ' = :teamCountry')
                ->bind(':teamCountry', $country, ParameterType::STRING);
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $row->text .= ' [' . (string) $row->short_name . '] (' . (string) $row->info . ')';
            }

            return $rows;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * List selectable teams, optionally filtered by country.
     *
     * @param mixed $country country input.
     * @return array
     */
    public function getTeams($country = ''): array
    {
        $project = $this->getProjectContext();

        if (!$project) {
            return [];
        }

        $db = $this->getDatabase();
        $country = trim((string) $country);
        $seasonId = (int) $project->season_id;
        $sportsTypeId = (int) $project->sports_type_id;

        if ((int) $project->project_art_id === 3) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('sp.id', 'value'),
                    "CONCAT_WS(' - ', p.lastname, p.firstname) AS " . $db->quoteName('text'),
                    $db->quoteName('p.info'),
                ])
                ->from($db->quoteName('#__sportsmanagement_person', 'p'))
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_person_id', 'sp')
                    . ' ON ' . $db->quoteName('sp.person_id') . ' = ' . $db->quoteName('p.id')
                )
                ->where($db->quoteName('sp.season_id') . ' = :personSeasonId')
                ->where($db->quoteName('p.sports_type_id') . ' = :personSportsTypeId')
                ->order($db->quoteName('p.lastname') . ' ASC')
                ->bind(':personSeasonId', $seasonId, ParameterType::INTEGER)
                ->bind(':personSportsTypeId', $sportsTypeId, ParameterType::INTEGER);
        } else {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('st.id', 'value'),
                    $db->quoteName('t.name', 'text'),
                    $db->quoteName('t.info'),
                ])
                ->from($db->quoteName('#__sportsmanagement_team', 't'))
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_club', 'c')
                    . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
                )
                ->where($db->quoteName('st.season_id') . ' = :teamSeasonId')
                ->where($db->quoteName('t.sports_type_id') . ' = :teamSportsTypeId')
                ->order($db->quoteName('t.name') . ' ASC')
                ->bind(':teamSeasonId', $seasonId, ParameterType::INTEGER)
                ->bind(':teamSportsTypeId', $sportsTypeId, ParameterType::INTEGER);

            if ($country !== '') {
                $query->where($db->quoteName('c.country') . ' = :selectedCountry')
                    ->bind(':selectedCountry', $country, ParameterType::STRING);
            }
        }

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * Assign a selected team to the active project.
     * @return bool
     */
    public function setNewTeamID(): bool
    {
        $input = $this->administratorApplication()->getInput();
        $oldIds = $this->normaliseIds($input->post->get('oldteamid', [], 'array'));
        $newIds = (array) $input->post->get('newteamid', [], 'array');
        $db = $this->getDatabase();

        try {
            foreach ($oldIds as $projectTeamId) {
                $newTeamId = (int) ($newIds[$projectTeamId] ?? 0);

                if ($newTeamId <= 0) {
                    continue;
                }

                $query = $db->createQuery()
                    ->select($db->quoteName('st.season_id'))
                    ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                        . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                    )
                    ->where($db->quoteName('pt.id') . ' = :replacementProjectTeamId')
                    ->bind(':replacementProjectTeamId', $projectTeamId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                $seasonId = (int) $db->loadResult();
                $seasonTeamId = $this->ensureSeasonTeamId($newTeamId, $seasonId);

                if ($seasonTeamId > 0) {
                    $databaseWriteRecord3 = (object) ['id' => $projectTeamId, 'team_id' => $seasonTeamId];
                    $db->updateObject('#__sportsmanagement_project_team', $databaseWriteRecord3, 'id');
                }
            }

            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Load the complete available team list for a project.
     *
     * @param mixed $pid pid input.
     * @return array
     */
    public function getAllTeams($pid): array
    {
        $projectId = (int) $pid;
        $db = $this->getDatabase();

        if ($projectId <= 0) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('t.id', 'value'),
                    "CONCAT(t.name, ' [', t.info, ']') AS " . $db->quoteName('text'),
                ])
                ->from($db->quoteName('#__sportsmanagement_team', 't'))
                ->order($db->quoteName('t.name') . ' ASC');

            try {
                $db->setQuery($query);
                return $db->loadObjectList() ?: [];
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());
                return [];
            }
        }

        $context = $this->loadProjectSelectionContext($projectId);

        if (!$context) {
            return [];
        }

        $seasonId = (int) $context->season_id;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('st.id', 'value'),
                "CONCAT(t.name, ' [', t.info, ']') AS " . $db->quoteName('text'),
                $db->quoteName('s.name', 'season_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_club', 'c')
                . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season', 's')
                . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('st.season_id')
            )
            ->where($db->quoteName('st.season_id') . ' = :availableSeasonId')
            ->order($db->quoteName('t.name') . ' ASC')
            ->bind(':availableSeasonId', $seasonId, ParameterType::INTEGER);

        $assigned = $this->assignedSeasonRelationIds($projectId);
        if ($assigned) {
            $assignedPlaceholders = $query->bindArray($assigned, ParameterType::INTEGER);
            $query->where($db->quoteName('st.id') . ' NOT IN (' . implode(',', $assignedPlaceholders) . ')');
        }

        if (!empty($context->country)) {
            $country = (string) $context->country;
            $query->where($db->quoteName('c.country') . ' = :availableCountry')
                ->bind(':availableCountry', $country, ParameterType::STRING);
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $row->name = Text::_((string) $row->text);
                $row->text .= ' (' . (string) $row->season_name . ')';
            }

            return $rows;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * Load project teams with usage and division filters.
     *
     * @param mixed $project_id project id input.
     * @param mixed $in_used in used input.
     * @param mixed $divisionid divisionid input.
     * @return array
     */
    public function getProjectTeams($project_id = 0, $in_used = false, $divisionid = 0): array
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return [];
        }

        $context = $this->loadProjectSelectionContext($projectId);
        $db = $this->getDatabase();

        if ($context && (int) $context->project_art_id === 3) {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('pt.id', 'value'),
                    "CONCAT_WS(' - ', p.lastname, p.firstname) AS " . $db->quoteName('text'),
                    $db->quoteName('p.notes'),
                    $db->quoteName('pt.info'),
                    $db->quoteName('sp.id', 'season_team_id'),
                ])
                ->from($db->quoteName('#__sportsmanagement_person', 'p'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_person_id', 'sp')
                    . ' ON ' . $db->quoteName('sp.person_id') . ' = ' . $db->quoteName('p.id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_team', 'pt')
                    . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('sp.id')
                )
                ->where($db->quoteName('pt.project_id') . ' = :individualProjectId')
                ->order($db->quoteName('p.lastname') . ' ASC')
                ->bind(':individualProjectId', $projectId, ParameterType::INTEGER);
        } else {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('pt.id', 'value'),
                    $db->quoteName('t.name', 'text'),
                    $db->quoteName('t.notes'),
                    $db->quoteName('pt.info'),
                    $db->quoteName('st.id', 'season_team_id'),
                ])
                ->from($db->quoteName('#__sportsmanagement_team', 't'))
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
                )
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_project_team', 'pt')
                    . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
                )
                ->where($db->quoteName('pt.project_id') . ' = :teamProjectId')
                ->order($db->quoteName('t.name') . ' ASC')
                ->bind(':teamProjectId', $projectId, ParameterType::INTEGER);

            $divisionId = (int) $divisionid;
            if ($divisionId > 0) {
                $query->where($db->quoteName('pt.division_id') . ' = :projectDivisionId')
                    ->bind(':projectDivisionId', $divisionId, ParameterType::INTEGER);
            }

            if ($in_used && self::$_pro_teams_in_used) {
                $usedIds = $this->normaliseIds(self::$_pro_teams_in_used);
                if ($usedIds) {
                    $usedPlaceholders = $query->bindArray($usedIds, ParameterType::INTEGER);
                    $query->where(
                        $db->quoteName('pt.team_id') . ' NOT IN ('
                        . implode(',', $usedPlaceholders) . ')'
                    );
                }
            }
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            if (!$in_used) {
                self::$_pro_teams_in_used = [];
            }

            foreach ($rows as $row) {
                if (!empty($row->season_team_id)) {
                    self::$_pro_teams_in_used[] = (int) $row->season_team_id;
                }
            }

            self::$_pro_teams_in_used = array_values(array_unique(self::$_pro_teams_in_used));
            return $rows;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * Retrieve teams with optional division and ID restrictions.
     *
     * @param mixed $projectid projectid input.
     * @param mixed $divisionid divisionid input.
     * @param mixed $team_ids team ids input.
     * @param mixed $cfg_which_database cfg which database input.
     * @return array
     */
    public function getAllProjectTeams($projectid = 0, $divisionid = 0, $team_ids = null, $cfg_which_database = 0): array
    {
        $projectId = (int) $projectid;

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt.id', 'projectteamid'),
                $db->quoteName('pt.team_id'),
                $db->quoteName('pt.picture', 'projectteam_picture'),
                $db->quoteName('pt.project_id'),
                $db->quoteName('t.id'),
                $db->quoteName('t.name', 'team_name'),
                $db->quoteName('t.short_name'),
                $db->quoteName('t.middle_name'),
                $db->quoteName('t.club_id'),
                $db->quoteName('t.website', 'team_www'),
                $db->quoteName('t.picture', 'team_picture'),
                $db->quoteName('c.name', 'club_name'),
                $db->quoteName('c.address', 'club_address'),
                $db->quoteName('c.zipcode', 'club_zipcode'),
                $db->quoteName('c.state', 'club_state'),
                $db->quoteName('c.location', 'club_location'),
                $db->quoteName('c.email', 'club_email'),
                $db->quoteName('c.logo_big'),
                $db->quoteName('c.unique_id'),
                $db->quoteName('c.logo_small'),
                $db->quoteName('c.logo_middle'),
                $db->quoteName('c.country', 'club_country'),
                $db->quoteName('c.website', 'club_www'),
                $db->quoteName('c.latitude'),
                $db->quoteName('c.longitude'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_club', 'c')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->where($db->quoteName('pt.project_id') . ' = :allProjectTeamsProjectId')
            ->order($db->quoteName('t.name') . ' ASC')
            ->bind(':allProjectTeamsProjectId', $projectId, ParameterType::INTEGER);

        $teamIds = $this->normaliseIds($team_ids ?? []);
        if ($teamIds) {
            $query->whereIn($db->quoteName('st.team_id'), $teamIds, ParameterType::INTEGER);
        }

        $divisionId = (int) $divisionid;
        if ($divisionId > 0) {
            $query->where($db->quoteName('pt.division_id') . ' = :allProjectTeamsDivisionId')
                ->bind(':allProjectTeamsDivisionId', $divisionId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * Copy selected project-team assignments to another project.
     *
     * @param mixed $dest dest input.
     * @param mixed $ptids ptids input.
     * @return bool
     */
    public function copy($dest, $ptids): bool
    {
        $destinationProjectId = (int) $dest;
        $sourceIds = $this->normaliseIds($ptids);

        if ($destinationProjectId <= 0) {
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAMS_Destination_project_required'));
            return false;
        }

        if (!$sourceIds) {
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAMS_no_teams_to_copy'));
            return false;
        }

        $db = $this->getDatabase();
        $destination = $this->loadProjectSelectionContext($destinationProjectId);

        if (!$destination) {
            return false;
        }

        try {
            $db->transactionStart();

            foreach ($sourceIds as $sourceProjectTeamId) {
                $query = $db->createQuery()
                    ->select([
                        $db->quoteName('pt.team_id'),
                        $db->quoteName('pt.info'),
                        $db->quoteName('pt.picture'),
                        $db->quoteName('pt.standard_playground'),
                        $db->quoteName('pt.extended'),
                        $db->quoteName('st.team_id', 'raw_team_id'),
                    ])
                    ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                        . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                    )
                    ->where($db->quoteName('pt.id') . ' = :copySourceProjectTeamId')
                    ->bind(':copySourceProjectTeamId', $sourceProjectTeamId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                $source = $db->loadObject();

                if (!$source) {
                    continue;
                }

                $destinationSeasonTeamId = $this->ensureSeasonTeamId(
                    (int) $source->raw_team_id,
                    (int) $destination->season_id
                );
                $destinationProjectTeamId = $this->ensureProjectTeamId(
                    $destinationProjectId,
                    $destinationSeasonTeamId,
                    [
                        'info' => $source->info,
                        'picture' => $source->picture,
                        'standard_playground' => $source->standard_playground,
                        'extended' => $source->extended,
                    ]
                );

                if ($destinationProjectTeamId <= 0) {
                    continue;
                }

                $this->copyLegacyProjectTeamPeople(
                    '#__sportsmanagement_team_player',
                    ['person_id', 'jerseynumber', 'picture', 'extended', 'published'],
                    $sourceProjectTeamId,
                    $destinationProjectTeamId
                );
                $this->copyLegacyProjectTeamPeople(
                    '#__sportsmanagement_team_staff',
                    ['person_id', 'picture', 'extended', 'published'],
                    $sourceProjectTeamId,
                    $destinationProjectTeamId
                );
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transactionRollback();
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Count existing project-team assignments.
     *
     * @param mixed $project_id project id input.
     * @return int
     */
    public function getProjectTeamsCount($project_id): int
    {
        $projectId = (int) $project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('project_id') . ' = :countProjectId')
            ->bind(':countProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return 0;
        }
    }

    /**
     * Count matches belonging to a project or project team.
     *
     * @param mixed $project_id project id input.
     * @param mixed $projectteam_id projectteam id input.
     * @return int
     */
    public function getMatchesCount($project_id = 0, $projectteam_id = 0): int
    {
        $projectId = (int) $project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(m.id)')
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->where($db->quoteName('r.project_id') . ' = :matchesProjectId')
            ->bind(':matchesProjectId', $projectId, ParameterType::INTEGER);

        $projectTeamId = (int) $projectteam_id;
        if ($projectTeamId > 0) {
            $query->where(
                '(' . $db->quoteName('m.projectteam1_id') . ' = :homeProjectTeamId'
                . ' OR ' . $db->quoteName('m.projectteam2_id') . ' = :awayProjectTeamId)'
            )->bind([':homeProjectTeamId', ':awayProjectTeamId'], $projectTeamId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return 0;
        }
    }

    /**
     * Persist quick edits for selected project-team records.
     * @return bool
     */
    public function saveShort(): bool
    {
        $app = $this->administratorApplication();
        $post = $app->getInput()->post->getArray();
        $ids = $this->normaliseIds($post['cid'] ?? []);

        if (!$ids) {
            $this->setError(Text::_('JGLOBAL_NO_MATCHING_RESULTS'));
            return false;
        }

        $db = $this->getDatabase();
        $projectId = (int) $this->getState('filter.pid');
        $now = (new Date())->toSql();
        $userId = (int) $app->getIdentity()->id;
        $ok = true;
        $intFields = [
            'start_points', 'points_finally', 'neg_points_finally', 'matches_finally', 'won_finally',
            'draws_finally', 'lost_finally', 'homegoals_finally', 'guestgoals_finally', 'diffgoals_finally',
            'penalty_points', 'finaltablerank',
        ];
        $boolFields = ['is_in_score', 'use_finally', 'champion'];

        foreach ($ids as $id) {
            $current = $this->loadProjectTeam($id, $projectId);

            if (!$current) {
                $ok = false;
                continue;
            }

            $divisionId = $this->postedRowInt($post, 'division_id', $id, (int) ($current->division_id ?? 0));
            $playgroundId = $this->postedRowInt(
                $post,
                'standard_playground',
                $id,
                (int) ($current->standard_playground ?? 0)
            );

            if (!$this->relationService()->divisionBelongsToProject($divisionId, $projectId)
                || !$this->relationService()->playgroundExists($playgroundId)) {
                $ok = false;
                continue;
            }

            $object = (object) [
                'id' => $id,
                'division_id' => $divisionId ?: null,
                'standard_playground' => $playgroundId ?: null,
                'modified' => $now,
                'modified_by' => $userId,
            ];

            foreach ($intFields as $field) {
                $object->{$field} = $this->postedRowInt($post, $field, $id, 0);
            }

            foreach ($boolFields as $field) {
                $object->{$field} = $this->postedRowInt($post, $field, $id, 0) === 1 ? 1 : 0;
            }

            try {
                $db->updateObject('#__sportsmanagement_project_team', $object, 'id');
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * Update the publication state of selected project teams.
     *
     * @param int $state state input.
     * @return bool
     */
    public function setProjectTeamState(int $state): bool
    {
        return $this->updateSelectedFlag('published', $state, true);
    }

    /**
     * Toggle standings inclusion for selected project teams.
     *
     * @param int $value value input.
     * @return bool
     */
    public function setScoreFlag(int $value): bool
    {
        return $this->updateSelectedFlag('is_in_score', $value, false);
    }

    /**
     * Toggle use of final standings for selected project teams.
     *
     * @param int $value value input.
     * @return bool
     */
    public function setFinallyFlag(int $value): bool
    {
        return $this->updateSelectedFlag('use_finally', $value, false);
    }

    /**
     * Return project-team selection parameters used by list actions.
     * @return array
     */
    public function getContextParams(): array
    {
        return ['pid' => (int) $this->getState('filter.pid')];
    }

    /**
     * Update a whitelisted flag across selected project teams.
     *
     * @param string $field field input.
     * @param int $value value input.
     * @param bool $metadata metadata input.
     * @return bool
     */
    private function updateSelectedFlag(string $field, int $value, bool $metadata): bool
    {
        $app = $this->administratorApplication();
        $ids = $this->normaliseIds($app->getInput()->post->get('cid', [], 'array'));

        if (!$ids) {
            return false;
        }

        $db = $this->getDatabase();
        $projectId = (int) $this->getState('filter.pid');
        $ok = true;

        foreach ($ids as $id) {
            if (!$this->projectTeamBelongsToProject($id, $projectId)) {
                $ok = false;
                continue;
            }

            $object = (object) ['id' => $id, $field => $value];

            if ($metadata) {
                $object->modified = (new Date())->toSql();
                $object->modified_by = (int) $app->getIdentity()->id;
            }

            try {
                $db->updateObject('#__sportsmanagement_project_team', $object, 'id');
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * Verify that a project-team record belongs to the selected project.
     *
     * @param int $id id input.
     * @param int $projectId projectId input.
     * @return bool
     */
    private function projectTeamBelongsToProject(int $id, int $projectId): bool
    {
        return $this->loadProjectTeam($id, $projectId) !== null;
    }

    /**
     * Load a project-team record with matching project ownership.
     *
     * @param int $id id input.
     * @param int $projectId projectId input.
     * @return ?object
     */
    private function loadProjectTeam(int $id, int $projectId): ?object
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('division_id'),
                $db->quoteName('standard_playground'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('id') . ' = :loadProjectTeamId')
            ->where($db->quoteName('project_id') . ' = :loadProjectId')
            ->bind(':loadProjectTeamId', $id, ParameterType::INTEGER)
            ->bind(':loadProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return $db->loadObject() ?: null;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return null;
        }
    }

    /**
     * Load competition context for the selected project.
     *
     * @param int $projectId projectId input.
     * @return ?object
     */
    private function loadProjectSelectionContext(int $projectId): ?object
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p.id'),
                $db->quoteName('p.season_id'),
                $db->quoteName('p.project_art_id'),
                $db->quoteName('p.sports_type_id'),
                $db->quoteName('p.use_nation'),
                $db->quoteName('l.country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_league', 'l')
                . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('p.league_id')
            )
            ->where($db->quoteName('p.id') . ' = :selectionProjectId')
            ->bind(':selectionProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return $db->loadObject() ?: null;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return null;
        }
    }

    /**
     * Resolve or create a season-team relation for a project team.
     *
     * @param int $teamId teamId input.
     * @param int $seasonId seasonId input.
     * @return int
     */
    private function ensureSeasonTeamId(int $teamId, int $seasonId): int
    {
        if ($teamId <= 0 || $seasonId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_season_team_id'))
            ->where($db->quoteName('team_id') . ' = :ensureTeamId')
            ->where($db->quoteName('season_id') . ' = :ensureSeasonId')
            ->bind(':ensureTeamId', $teamId, ParameterType::INTEGER)
            ->bind(':ensureSeasonId', $seasonId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $id = (int) $db->loadResult();

        if ($id > 0) {
            return $id;
        }

        $databaseWriteRecord4 = (object) ['team_id' => $teamId, 'season_id' => $seasonId];
        $db->insertObject('#__sportsmanagement_season_team_id', $databaseWriteRecord4);

        return (int) $db->insertid();
    }

    /**
     * Resolve or create a project-team relation with optional defaults.
     *
     * @param int $projectId projectId input.
     * @param int $seasonRelationId seasonRelationId input.
     * @param array $defaults defaults input.
     * @return int
     */
    private function ensureProjectTeamId(int $projectId, int $seasonRelationId, array $defaults = []): int
    {
        if ($projectId <= 0 || $seasonRelationId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('project_id') . ' = :ensureProjectId')
            ->where($db->quoteName('team_id') . ' = :ensureRelationId')
            ->bind(':ensureProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':ensureRelationId', $seasonRelationId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $id = (int) $db->loadResult();

        if ($id > 0) {
            return $id;
        }

        $record = (object) array_merge(
            ['project_id' => $projectId, 'team_id' => $seasonRelationId],
            $defaults
        );
        $db->insertObject('#__sportsmanagement_project_team', $record);

        return (int) $db->insertid();
    }

    /**
     * List season-team relations assigned to the project.
     *
     * @param int $projectId projectId input.
     * @return array
     */
    private function assignedSeasonRelationIds(int $projectId): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('team_id'))
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('project_id') . ' = :assignedProjectId')
            ->bind(':assignedProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $this->normaliseIds($db->loadColumn() ?: []);
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }
    }

    /**
     * Copy linked player or staff entries between project teams.
     *
     * @param string $table table input.
     * @param array $fields fields input.
     * @param int $sourceProjectTeamId sourceProjectTeamId input.
     * @param int $destinationProjectTeamId destinationProjectTeamId input.
     * @return void
     */
    private function copyLegacyProjectTeamPeople(
        string $table,
        array $fields,
        int $sourceProjectTeamId,
        int $destinationProjectTeamId
    ): void {
        $db = $this->getDatabase();
        $physical = $db->replacePrefix($table);

        if (!in_array($physical, $db->getTableList(), true)) {
            return;
        }

        $query = $db->createQuery()
            ->select(array_map([$db, 'quoteName'], $fields))
            ->from($db->quoteName($table))
            ->where($db->quoteName('projectteam_id') . ' = :legacySourceProjectTeamId')
            ->bind(':legacySourceProjectTeamId', $sourceProjectTeamId, ParameterType::INTEGER);
        $db->setQuery($query);
        $rows = $db->loadAssocList() ?: [];

        foreach ($rows as $row) {
            $personId = (int) ($row['person_id'] ?? 0);
            $existsQuery = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName($table))
                ->where($db->quoteName('projectteam_id') . ' = :legacyDestinationProjectTeamId')
                ->where($db->quoteName('person_id') . ' = :legacyPersonId')
                ->bind(':legacyDestinationProjectTeamId', $destinationProjectTeamId, ParameterType::INTEGER)
                ->bind(':legacyPersonId', $personId, ParameterType::INTEGER);
            $db->setQuery($existsQuery);

            if ((int) $db->loadResult() > 0) {
                continue;
            }

            $row['projectteam_id'] = $destinationProjectTeamId;
            $databaseWriteRecord5 = (object) $row;
            $db->insertObject($table, $databaseWriteRecord5);
        }
    }

    /**
     * Read a submitted per-row integer with a default value.
     *
     * @param array $post post input.
     * @param string $field field input.
     * @param int $id id input.
     * @param int $default default input.
     * @return int
     */
    private function postedRowInt(array $post, string $field, int $id, int $default): int
    {
        if (isset($post[$field]) && is_array($post[$field]) && array_key_exists($id, $post[$field])) {
            return (int) $post[$field][$id];
        }

        $legacyKey = $field . $id;

        return array_key_exists($legacyKey, $post) ? (int) $post[$legacyKey] : $default;
    }

    /** Validate selected project-team IDs before building write queries. */
    private function normaliseIds($ids): array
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
     * Create the project-team relation service used for assignments.
     * @return ProjectRelationService
     */
    private function relationService(): ProjectRelationService
    {
        return $this->relations ??= new ProjectRelationService($this->getDatabase());
    }
}
