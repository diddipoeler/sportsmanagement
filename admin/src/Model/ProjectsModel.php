<?php
/**
 * Native Joomla 5/6 administrator projects list model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Factory;

/** Native Joomla 5/6 administrator projects list model. */
final class ProjectsModel extends SportsManagementListModel
{
    public string $_identifier = 'projects';

    /**
     * Register filterable and sortable fields for administrator projects.
     * Initialises Joomla's native list model with the approved project,
     * league, season, age-group and publication aliases while retaining
     * custom filter configuration supplied by the MVC factory.
     * @param array $config Joomla list-model construction options.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'p.name', 'name',
            'l.name', 'league',
            'l.country', 'country',
            's.name', 'season',
            'st.name', 'sportstype',
            'p.project_type', 'project_type',
            'p.master_template', 'master_template',
            'p.cr_project', 'cr_project',
            'p.published', 'published', 'state',
            'p.id', 'id',
            'p.ordering', 'ordering',
            'p.picture', 'picture',
            'ag.name', 'agegroup',
            'p.agegroup_id', 'agegroup_id',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Load the projects search-filter form from component definitions.
     * Registers the component's native form directory with Joomla Form
     * so migrated backend views can still display their search filters.
     * @param array $data Values to populate filter controls.
     * @param bool $loadData Whether saved filter state should be loaded.
     * @return mixed Native Joomla filter form result.
     */
    public function getFilterForm($data = [], $loadData = true)
    {
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/forms');

        return parent::getFilterForm($data, $loadData);
    }

    /**
     * Find a project for one league within selected seasons.
     * Rejects invalid season and league identifiers, performs a
     * bound project lookup, and returns null when no matching project
     * exists or the database reports a failure. Exception messages are not
     * forwarded to the model error or log because database drivers may
     * embed connection credentials or private SQL in their diagnostics.
     *
     * @param mixed $season_ids Season IDs from Joomla administrator filters.
     * @param mixed $league_id League identifier to match.
     * @return int|null Matching project ID or null when unavailable.
     */
    public function existcurrentseason($season_ids = [], $league_id = 0): ?int
    {
        $seasonIds = $this->normaliseIds($season_ids);
        $leagueId = $this->normaliseIds([$league_id])[0] ?? 0;

        if (!$seasonIds || $leagueId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('p.id'))
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->where($db->quoteName('p.league_id') . ' = :currentSeasonLeagueId')
            ->whereIn($db->quoteName('p.season_id'), $seasonIds, ParameterType::INTEGER)
            ->bind(':currentSeasonLeagueId', $leagueId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $id = (int) $db->loadResult();

            return $id > 0 ? $id : null;
        } catch (\Throwable $e) {
            Log::add(
                __METHOD__ . ': project season lookup failed (' . get_class($e) . ').',
                Log::ERROR,
                'com_sportsmanagement'
            );
            $this->setError(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));

            return null;
        }
    }

    /**
     * Restore project filters and safe sort state in the administrator.
     * Reads legacy search, country, season, league, age-group and other
     * filters through Joomla input, synchronises shared user state and
     * avoids recursive lazy-state initialisation while populating.
     * @param string $ordering Default project ordering.
     * @param string $direction Default sort direction.
     * @return void
     */
    protected function populateState($ordering = 'p.name', $direction = 'ASC')
    {
        $app = $this->administratorApplication();
        $input = $app->getInput();
        $previousFilters = $app->getUserState($this->context . '.filter', []);
        $previousFilters = is_array($previousFilters) ? $previousFilters : [];
        $previousList = $app->getUserState($this->context . '.list', []);
        $previousList = is_array($previousList) ? $previousList : [];

        parent::populateState($ordering, $direction);

        // Joomla's native list[limit] makes ListModel use its modern list
        // state. The legacy grid.sort fields still override ordering for
        // the current request, but Joomla does not persist that override.
        // Store the resolved, validated ordering in both session formats.
        $sortColumn = $this->state->get('list.ordering',
            $previousList['ordering'] ?? $app->getUserState($this->context . '.ordercol', $ordering));
        $sortDirection = $this->state->get('list.direction',
            $previousList['direction'] ?? $app->getUserState($this->context . '.orderdirn', $direction));
        $sortColumn = is_string($sortColumn) && in_array($sortColumn, $this->filter_fields, true)
            ? $sortColumn : $ordering;
        $sortDirection = is_string($sortDirection) && in_array(strtoupper($sortDirection), ['ASC', 'DESC'], true)
            ? strtoupper($sortDirection) : $direction;

        $list = $app->getUserState($this->context . '.list', []);
        $list = is_array($list) ? $list : [];
        $list['ordering'] = $sortColumn;
        $list['direction'] = $sortDirection;
        $list['fullordering'] = $sortColumn . ' ' . $sortDirection;
        // A newly stored native list must also retain Joomla's page size.
        $list['limit'] = (int) $this->state->get('list.limit',
            $previousList['limit'] ?? $app->get('list_limit', 25));

        $this->setState('list.ordering', $sortColumn);
        $this->setState('list.direction', $sortDirection);
        $this->setState('list.fullordering', $list['fullordering']);
        $this->setState('list.limit', $list['limit']);
        $app->setUserState($this->context . '.list', $list);
        $app->setUserState($this->context . '.ordercol', $sortColumn);
        $app->setUserState($this->context . '.orderdirn', $sortDirection);

        $filters = [
            'search' => ['filter_search', 'string'],
            'state' => ['filter_state', 'string'],
            'search_nation' => ['filter_search_nation', 'string'],
            'association' => ['filter_association', 'int'],
            'season' => ['filter_season', 'int'],
            'copytoseason' => ['filter_copytoseason', 'int'],
            'search_league' => ['filter_search_league', 'int'],
            'sports_type' => ['filter_sports_type', 'int'],
            'search_association' => ['filter_search_association', 'int'],
            'project_type' => ['filter_project_type', 'string'],
            'userfields' => ['filter_userfields', 'int'],
            'search_agegroup' => ['filter_search_agegroup', 'int'],
            'unique_id' => ['filter_unique_id', 'int'],
            'search_associations_leagues' => ['filter_search_associations_leagues', 'int'],
            'show_notassign' => ['filter_show_notassign', 'int'],
        ];

        // Native search tools submit filter[search], whereas old layouts use
        // filter_search. An explicitly submitted native value (including an
        // empty string when clearing filters) must win over legacy input.
        // Read the submitted POST group first; a GET parameter must not
        // override the filter controls sent by the administrator form.
        $submitted = $input->post->get('filter', null, 'raw');
        if ($submitted === null) {
            $submitted = $input->get('filter', [], 'array');
        }
        $submitted = is_array($submitted) ? $submitted : [];
        $savedFilters = $app->getUserState($this->context . '.filter', []);
        $savedFilters = is_array($savedFilters) ? $savedFilters : [];
        $changed = false;
        $filterChanged = false;
        $nativeSubmitted = $submitted !== [];
        foreach ($filters as $state => [$request, $type]) {
            if (array_key_exists($state, $submitted)) {
                $raw = $submitted[$state];
            } elseif (!$nativeSubmitted && $input->exists($request)) {
                $raw = $input->get($request, null, 'raw');
            } elseif (!$nativeSubmitted && array_key_exists($state, $previousFilters)) {
                $raw = $previousFilters[$state];
            } else {
                $raw = '';
            }

            $value = $type === 'int'
                ? (is_scalar($raw) && preg_match('/^[0-9]+$/D', (string) $raw) ? (int) $raw : 0)
                : (is_string($raw) || is_int($raw) ? trim((string) $raw) : '');
            if ($state === 'search_nation') {
                $value = strtoupper($value);
            }
            $this->setState('filter.' . $state, $value);
            $savedFilters[$state] = $value;
            $changed = true;
            if ((string) ($previousFilters[$state] ?? '') !== (string) $value
                && !($type === 'int' && empty($previousFilters[$state]) && $value === 0)) {
                $filterChanged = true;
            }
        }
        if ($changed) {
            $app->setUserState($this->context . '.filter', $savedFilters);
        }

        if ($filterChanged) {
            // Reset pagination only when a filter value changes.
            $this->setState('list.start', 0);
            $app->setUserState($this->context . '.limitstart', 0);
        }

        // populateState() is still running here. Read the registry directly so
        // Joomla's lazy getState() initialisation cannot re-enter this method.
        $nation = (string) $this->state->get('filter.search_nation', '');
        $league = (int) $this->state->get('filter.search_league', 0);
        $association = (int) $this->state->get('filter.search_associations_leagues', 0);
        $app->setUserState('com_sportsmanagement.projects_search_nation', $nation);
        $app->setUserState('com_sportsmanagement.projects_search_league', $league);
        $app->setUserState('com_sportsmanagement.projects_search_associations_leagues', $association);
        $app->setUserState('com_sportsmanagement.projectnation', $nation);
        $input->set('projects_search_nation', $nation);
        $input->set('projects_search_league', $league);
        $input->set('projects_search_associations_leagues', $association);
    }

    /**
     * Build the filtered Joomla projects list query.
     * Joins project, league, sport, season and assignment information,
     * uses bound parameters for user filters and restricts ordering to
     * a trusted field map supported by the backend list view.
     * @return \Joomla\Database\DatabaseQuery Native project-list query.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $uniqueMode = (int) $this->getState('filter.unique_id', 0);

        $teamCount = $db->createQuery()
            ->select('COUNT(' . $db->quoteName('pt.id') . ')')
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->where($db->quoteName('pt.project_id') . ' = ' . $db->quoteName('p.id'));

        if ($uniqueMode === 1 || $uniqueMode === 2) {
            $teamCount
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'pst')
                    . ' ON ' . $db->quoteName('pst.id') . ' = ' . $db->quoteName('pt.team_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_team', 'ptm')
                    . ' ON ' . $db->quoteName('ptm.id') . ' = ' . $db->quoteName('pst.team_id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_club', 'pc')
                    . ' ON ' . $db->quoteName('pc.id') . ' = ' . $db->quoteName('ptm.club_id')
                );

            if ($uniqueMode === 1) {
                $teamCount->where(
                    '(' . $db->quoteName('pc.unique_id') . ' IS NULL OR '
                    . $db->quoteName('pc.unique_id') . ' = ' . $db->quote('') . ')'
                );
            } else {
                $teamCount
                    ->where($db->quoteName('pc.unique_id') . ' IS NOT NULL')
                    ->where($db->quoteName('pc.unique_id') . ' <> ' . $db->quote(''));
            }
        }

        $notAssigned = $db->createQuery()
            ->select('COUNT(' . $db->quoteName('co.id') . ')')
            ->from($db->quoteName('#__sportsmanagement_confidential', 'co'))
            ->where($db->quoteName('co.project') . ' = ' . $db->quoteName('p.id'))
            ->where($db->quoteName('co.team_id') . ' = 0');

        $query = $db->createQuery()
            ->select([
                $db->quoteName('p.id'),
                $db->quoteName('p.ordering'),
                $db->quoteName('p.published'),
                $db->quoteName('p.project_type'),
                $db->quoteName('p.name'),
                $db->quoteName('p.alias'),
                $db->quoteName('p.checked_out'),
                $db->quoteName('p.checked_out_time'),
                $db->quoteName('p.sports_type_id'),
                $db->quoteName('p.current_round'),
                $db->quoteName('p.picture'),
                $db->quoteName('p.agegroup_id'),
                $db->quoteName('p.master_template'),
                $db->quoteName('p.fast_projektteam'),
                $db->quoteName('p.league_id'),
                $db->quoteName('p.season_id'),
                $db->quoteName('p.use_leaguechampion'),
                $db->quoteName('p.cr_project'),
                $db->quoteName('p.project_live_update'),
                $db->quoteName('p.modified'),
                $db->quoteName('p.modified_by'),
                $db->quoteName('u1.username'),
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('s.name', 'season'),
                $db->quoteName('l.name', 'league'),
                $db->quoteName('l.country'),
                $db->quoteName('u.name', 'editor'),
                $db->quoteName('ag.name', 'agegroup'),
                '(' . $teamCount . ') AS ' . $db->quoteName('proteams'),
                '(' . $notAssigned . ') AS ' . $db->quoteName('notassign'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_season', 's')
                . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('p.season_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_league', 'l')
                . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('p.league_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('p.sports_type_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_agegroup', 'ag')
                . ' ON ' . $db->quoteName('ag.id') . ' = ' . $db->quoteName('p.agegroup_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('p.checked_out')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u1')
                . ' ON ' . $db->quoteName('u1.id') . ' = ' . $db->quoteName('p.modified_by')
            );

        $userFieldId = (int) $this->getState('filter.userfields', 0);
        if ($userFieldId > 0) {
            $userFieldTemplate = 'project';
            $query
                ->select([
                    $db->quoteName('ev.fieldvalue', 'user_fieldvalue'),
                    $db->quoteName('ev.id', 'user_field_id'),
                ])
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_user_extra_fields_values', 'ev')
                    . ' ON ' . $db->quoteName('ev.jl_id') . ' = ' . $db->quoteName('p.id')
                )
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_user_extra_fields', 'ef')
                    . ' ON ' . $db->quoteName('ef.id') . ' = ' . $db->quoteName('ev.field_id')
                )
                ->where($db->quoteName('ef.id') . ' = :userFieldId')
                ->where($db->quoteName('ef.template_backend') . ' = :userFieldTemplate')
                ->bind(':userFieldId', $userFieldId, ParameterType::INTEGER)
                ->bind(':userFieldTemplate', $userFieldTemplate, ParameterType::STRING);
        }

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';
        if ($search !== '') {
            // Percent is a user-controlled wildcard (zero or more characters).
            // Underscores and the SQL escape character remain literal.
            // Explicit ESCAPE avoids dependence on the server's SQL mode.
            $searchPattern = '%' . strtr($search, ['!' => '!!', '_' => '!_']) . '%';
            $query->where('LOWER(' . $db->quoteName('p.name') . ") LIKE LOWER(:projectSearch) ESCAPE '!'")
                ->bind(':projectSearch', $searchPattern, ParameterType::STRING);
        }

        // Joomla query parameters are bound by reference. Keep one stable value per placeholder.
        $filterValues = [];
        foreach ([
            'search_league' => ['p.league_id', ':filterLeagueId'],
            'sports_type' => ['p.sports_type_id', ':filterSportsTypeId'],
            'season' => ['p.season_id', ':filterSeasonId'],
            'search_agegroup' => ['p.agegroup_id', ':filterAgegroupId'],
            'search_association' => ['l.associations', ':filterAssociationId'],
            'search_associations_leagues' => ['l.associations', ':filterAssociationLeagueId'],
        ] as $state => [$column, $placeholder]) {
            $filterValues[$placeholder] = (int) $this->getState('filter.' . $state, 0);
            if ($filterValues[$placeholder] > 0) {
                $query->where($db->quoteName($column) . ' = ' . $placeholder)
                    ->bind($placeholder, $filterValues[$placeholder], ParameterType::INTEGER);
            }
        }

        $published = $this->getState('filter.state');
        if ($published !== '' && is_numeric($published)) {
            $published = (int) $published;
            $query->where($db->quoteName('p.published') . ' = :projectPublished')
                ->bind(':projectPublished', $published, ParameterType::INTEGER);
        }

        $nation = strtoupper(trim((string) $this->getState('filter.search_nation', '')));
        if ($nation !== '' && $nation !== '0') {
            $query->where($db->quoteName('l.country') . ' = :projectNation')
                ->bind(':projectNation', $nation, ParameterType::STRING);
        }

        $projectType = trim((string) $this->getState('filter.project_type', ''));
        if ($projectType !== '' && $projectType !== '0') {
            $query->where($db->quoteName('p.project_type') . ' = :projectType')
                ->bind(':projectType', $projectType, ParameterType::STRING);
        }

        if ((int) $this->getState('filter.show_notassign', 0) === 1) {
            $query->having($db->quoteName('notassign') . ' <> 0');
        }

        $map = [
            'p.name' => $db->quoteName('p.name'), 'name' => $db->quoteName('p.name'),
            'l.name' => $db->quoteName('l.name'), 'league' => $db->quoteName('l.name'),
            'l.country' => $db->quoteName('l.country'), 'country' => $db->quoteName('l.country'),
            's.name' => $db->quoteName('s.name'), 'season' => $db->quoteName('s.name'),
            'st.name' => $db->quoteName('st.name'), 'sportstype' => $db->quoteName('st.name'),
            'p.project_type' => $db->quoteName('p.project_type'), 'project_type' => $db->quoteName('p.project_type'),
            'p.master_template' => $db->quoteName('p.master_template'), 'master_template' => $db->quoteName('p.master_template'),
            'p.cr_project' => $db->quoteName('p.cr_project'), 'cr_project' => $db->quoteName('p.cr_project'),
            'p.published' => $db->quoteName('p.published'), 'published' => $db->quoteName('p.published'), 'state' => $db->quoteName('p.published'),
            'p.id' => $db->quoteName('p.id'), 'id' => $db->quoteName('p.id'),
            'p.ordering' => $db->quoteName('p.ordering'), 'ordering' => $db->quoteName('p.ordering'),
            'p.picture' => $db->quoteName('p.picture'), 'picture' => $db->quoteName('p.picture'),
            'ag.name' => $db->quoteName('ag.name'), 'agegroup' => $db->quoteName('ag.name'),
            'p.agegroup_id' => $db->quoteName('p.agegroup_id'), 'agegroup_id' => $db->quoteName('p.agegroup_id'),
        ];
        $ordering = (string) $this->getState('list.ordering', 'p.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($map[$ordering] ?? $map['p.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Include project-specific filters in the list cache key so changing
     * the search or another selection cannot reuse an unrelated result.
     * @param string $id Additional Joomla cache-key discriminator.
     * @return string List cache identifier.
     */
    protected function getStoreId($id = '')
    {
        foreach (['search', 'state', 'search_nation', 'search_league', 'sports_type',
            'season', 'search_agegroup', 'search_association', 'search_associations_leagues',
            'project_type', 'userfields', 'unique_id', 'show_notassign'] as $filter) {
            $id .= ':' . json_encode($this->getState('filter.' . $filter), JSON_INVALID_UTF8_SUBSTITUTE);
        }
        return parent::getStoreId($id);
    }

    /**
     * Convert raw season filter values to unique positive integers.
     * Accepts only whole decimal identifiers, tolerates padded numeric
     * strings and rejects partial casts, booleans, overflow or nested
     * values before the identifiers reach a database whereIn() clause.
     * @param mixed $ids Administrator selection of season IDs.
     * @return array<int> Unique validated season identifiers.
     */
    private function normaliseIds($ids): array
    {
        $valid = [];
        $maximum = (string) PHP_INT_MAX;

        foreach ((array) $ids as $value) {
            if (!is_int($value) && !is_string($value)) {
                continue;
            }

            $digits = trim((string) $value);

            if (!preg_match('/^[0-9]+$/D', $digits)) {
                continue;
            }

            $digits = ltrim($digits, '0');

            if ($digits === '' || strlen($digits) > strlen($maximum)
                || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
                continue;
            }

            $id = (int) $digits;
            $valid[$id] = $id;
        }

        return array_values($valid);
    }
}
