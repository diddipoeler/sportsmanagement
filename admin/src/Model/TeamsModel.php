<?php
/**
 * Native Joomla 5/6 administrator list model for teams.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

final class TeamsModel extends SportsManagementListModel
{
    /**
     * Configure sortable fields for the native team administration list.
     * Registers team, club, country, age-group and sports-type columns
     * with Joomla ListModel while retaining user-provided filter settings.
     * @param array $config Joomla list model configuration.
     * @param MVCFactoryInterface|null $factory Native MVC factory or null.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            't.name', 'name',
            't.sports_type_id', 'sports_type',
            't.website', 'website',
            't.email', 'email',
            't.middle_name', 'middle_name',
            't.short_name', 'short_name',
            't.info', 'info',
            't.alias', 'alias',
            't.picture', 'picture',
            't.id', 'id',
            't.ordering', 'ordering',
            't.checked_out', 'checked_out',
            't.checked_out_time', 'checked_out_time',
            't.agegroup_id', 'agegroup_id',
            't.published', 'published', 'state',
            'c.name', 'clubname',
            'c.country', 'country',
            'ag.name', 'agename',
            'st.name', 'sportstype',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Restore legacy team search, country and age-group filters.
     * Reads the Joomla administrator input, adds compatibility state for
     * old filter parameter names and leaves sorting to approved columns.
     * @param string $ordering Default team ordering.
     * @param string $direction Default list direction.
     * @return void
     */
    protected function populateState($ordering = 't.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();

        $legacy = [
            'search_nation' => 'filter_search_nation',
            'search_agegroup' => 'filter_search_agegroup',
            'sports_type' => 'filter_sports_type',
        ];

        foreach ($legacy as $stateName => $inputName) {
            if ((string) $this->state->get('filter.' . $stateName, '') === '') {
                $value = $input->getString($inputName, '');

                if ($value !== '') {
                    $this->setState('filter.' . $stateName, $value);
                }
            }
        }

        $clubId = $input->post->getInt('club_id', 0);

        if ($clubId <= 0) {
            $clubId = $input->getInt('club_id', 0);
        }

        $layout = preg_replace('/_[34]$/', '', $input->getCmd('layout', ''));
        $seasonId = $layout === 'assignteams' ? $input->getInt('season_id', 0) : 0;

        $this->setState('filter.club_id', max(0, $clubId));
        $this->setState('layout', $layout);
        $this->setState('season.id', max(0, $seasonId));
        $app->setUserState('com_sportsmanagement.club_id', max(0, $clubId));

        $globalLimit = (int) $app->getUserStateFromRequest('com_sportsmanagement.limit', 'limit', 0, 'int');

        if ($globalLimit > 0) {
            $this->setState('list.limit', $globalLimit);
        }
    }

    /**
     * Create a filtered list query for team management.
     * Joins clubs, age groups and sports types, applies search, state,
     * club and season-assignment criteria and validates ORDER BY fields.
     * @return \Joomla\Database\DatabaseQuery Team administration query.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('t') . '.*',
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('ag.name', 'agename'),
                $db->quoteName('c.name', 'clubname'),
                $db->quoteName('c.country'),
                $db->quoteName('uc.name', 'editor'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('t.sports_type_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_agegroup', 'ag')
                . ' ON ' . $db->quoteName('ag.id') . ' = ' . $db->quoteName('t.agegroup_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_club', 'c')
                . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'uc')
                . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('t.checked_out')
            );

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';

        if ($search !== '') {
            $token = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where(
                '('
                . 'LOWER(' . $db->quoteName('t.name') . ') LIKE LOWER(:teamNameSearch) ESCAPE \'!\''
                . ' OR LOWER(' . $db->quoteName('t.short_name') . ') LIKE LOWER(:teamShortSearch) ESCAPE \'!\''
                . ' OR LOWER(' . $db->quoteName('t.middle_name') . ') LIKE LOWER(:teamMiddleSearch) ESCAPE \'!\''
                . ')'
            )
                ->bind(':teamNameSearch', $token, ParameterType::STRING)
                ->bind(':teamShortSearch', $token, ParameterType::STRING)
                ->bind(':teamMiddleSearch', $token, ParameterType::STRING);
        }

        $country = trim((string) $this->getState('filter.search_nation'));

        if ($country !== '' && $country !== '0') {
            $query->where($db->quoteName('c.country') . ' = :teamCountry')
                ->bind(':teamCountry', $country, ParameterType::STRING);
        }

        $sportsType = (int) $this->getState('filter.sports_type');

        if ($sportsType > 0) {
            $query->where($db->quoteName('t.sports_type_id') . ' = :teamSportsType')
                ->bind(':teamSportsType', $sportsType, ParameterType::INTEGER);
        }

        $ageGroup = (int) $this->getState('filter.search_agegroup');

        if ($ageGroup > 0) {
            $query->where($db->quoteName('t.agegroup_id') . ' = :teamAgeGroup')
                ->bind(':teamAgeGroup', $ageGroup, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where($db->quoteName('t.published') . ' = :teamPublished')
                ->bind(':teamPublished', $published, ParameterType::INTEGER);
        }

        $clubId = (int) $this->getState('filter.club_id');

        if ($clubId > 0) {
            $query->where($db->quoteName('t.club_id') . ' = :teamClubId')
                ->bind(':teamClubId', $clubId, ParameterType::INTEGER);
        }

        if ((string) $this->getState('layout') === 'assignteams') {
            $seasonId = (int) $this->getState('season.id');

            if ($seasonId > 0) {
                $subQuery = $db->createQuery()
                    ->select('1')
                    ->from($db->quoteName('#__sportsmanagement_season_team_id', 'stp'))
                    ->where($db->quoteName('stp.team_id') . ' = ' . $db->quoteName('t.id'))
                    ->where($db->quoteName('stp.season_id') . ' = ' . $seasonId);

                // NULL values in imported season relations must not hide all teams.
                $query->where('NOT EXISTS (' . $subQuery . ')');
            }
        }

        $map = [
            't.name' => $db->quoteName('t.name'),
            'name' => $db->quoteName('t.name'),
            't.sports_type_id' => $db->quoteName('t.sports_type_id'),
            'sports_type' => $db->quoteName('t.sports_type_id'),
            't.website' => $db->quoteName('t.website'),
            'website' => $db->quoteName('t.website'),
            't.email' => $db->quoteName('t.email'),
            'email' => $db->quoteName('t.email'),
            't.middle_name' => $db->quoteName('t.middle_name'),
            'middle_name' => $db->quoteName('t.middle_name'),
            't.short_name' => $db->quoteName('t.short_name'),
            'short_name' => $db->quoteName('t.short_name'),
            't.info' => $db->quoteName('t.info'),
            'info' => $db->quoteName('t.info'),
            't.alias' => $db->quoteName('t.alias'),
            'alias' => $db->quoteName('t.alias'),
            't.picture' => $db->quoteName('t.picture'),
            'picture' => $db->quoteName('t.picture'),
            't.id' => $db->quoteName('t.id'),
            'id' => $db->quoteName('t.id'),
            't.ordering' => $db->quoteName('t.ordering'),
            'ordering' => $db->quoteName('t.ordering'),
            't.checked_out' => $db->quoteName('t.checked_out'),
            'checked_out' => $db->quoteName('t.checked_out'),
            't.checked_out_time' => $db->quoteName('t.checked_out_time'),
            'checked_out_time' => $db->quoteName('t.checked_out_time'),
            't.agegroup_id' => $db->quoteName('t.agegroup_id'),
            'agegroup_id' => $db->quoteName('t.agegroup_id'),
            't.published' => $db->quoteName('t.published'),
            'published' => $db->quoteName('t.published'),
            'state' => $db->quoteName('t.published'),
            'c.name' => $db->quoteName('c.name'),
            'clubname' => $db->quoteName('c.name'),
            'c.country' => $db->quoteName('c.country'),
            'country' => $db->quoteName('c.country'),
            'ag.name' => $db->quoteName('ag.name'),
            'agename' => $db->quoteName('ag.name'),
            'st.name' => $db->quoteName('st.name'),
            'sportstype' => $db->quoteName('st.name'),
        ];

        $ordering = (string) $this->getState('list.ordering', 't.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($map[$ordering] ?? $map['t.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Load backend selector options needed by inline team editing.
     * Queries the allowed related lookup tables and provides option
     * collections used by the teams list's editable fields.
     * @return array<string,array> Options for inline team controls.
     */
    public function getInlineOptions(): array
    {
        $db = $this->getDatabase();

        $load = static function ($db, string $table): array {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('id', 'value'),
                    $db->quoteName('name', 'text'),
                ])
                ->from($db->quoteName($table))
                ->order($db->quoteName('name') . ' ASC');
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        };

        $sportsTypes = $load($db, '#__sportsmanagement_sports_type');

        foreach ($sportsTypes as $sportsType) {
            $sportsType->text = Text::_((string) $sportsType->text);
        }

        return [
            'sportstypes' => $sportsTypes,
            'agegroups' => $load($db, '#__sportsmanagement_agegroup'),
        ];
    }

    /**
     * Load team names and metadata for Joomla backend selectors.
     * Returns team identifiers and display fields, including club and
     * short-name properties, ordered for stable dropdown rendering.
     * @return array<int,object> Team selector records.
     */
    public function getTeamListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name'),
                $db->quoteName('club_id'),
                $db->quoteName('short_name'),
                $db->quoteName('middle_name'),
                $db->quoteName('info'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team'))
            ->order($db->quoteName('name') . ' ASC');

        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];

        foreach ($rows as $team) {
            $team->text = $team->name . ' - (' . $team->info . ')';
        }

        return $rows;
    }

    /**
     * Find project teams that use a given standard playground.
     * Joins project-team, season-team and team records for the venue
     * and groups results into the legacy nested project/team display shape.
     * @param mixed $playgroundId Playground identifier.
     * @return array<int,object> Project-team context indexed by relation ID.
     */
    public function getTeams($playgroundId): array
    {
        $playgroundId = (int) $playgroundId;

        if ($playgroundId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt.id'),
                $db->quoteName('st.team_id'),
                $db->quoteName('pt.project_id'),
                $db->quoteName('p.name', 'project'),
                $db->quoteName('p.alias', 'project_alias'),
                $db->quoteName('t.name', 'team_name'),
                $db->quoteName('t.short_name'),
                $db->quoteName('t.notes'),
                $db->quoteName('t.alias', 'team_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pt.project_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id')
            )
            ->where($db->quoteName('pt.standard_playground') . ' = :teamPlaygroundId')
            ->bind(':teamPlaygroundId', $playgroundId, ParameterType::INTEGER);

        $db->setQuery($query);
        $result = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $result[$row->id] = (object) [
                'project_team' => [
                    (object) [
                        'id' => $row->id,
                        'team_id' => $row->team_id,
                        'project_id' => $row->project_id,
                        'project_slug' => $row->project_id . ':' . $row->project_alias,
                    ],
                ],
                'teaminfo' => [
                    [
                        (object) [
                            'name' => $row->team_name,
                            'short_name' => $row->short_name,
                            'notes' => $row->notes,
                            'team_slug' => $row->team_id . ':' . $row->team_alias,
                        ],
                    ],
                ],
                'project' => $row->project,
            ];
        }

        return $result;
    }

    /**
     * Resolve team records referenced by a collection of fixtures.
     * Collects and deduplicates home and away team IDs, queries them
     * with Joomla's bound whereIn() and indexes names by team ID.
     * @param mixed $games Match records containing team1/team2 IDs, by reference.
     * @return array<int,object> Referenced teams keyed by identifier.
     */
    public function getTeamsFromMatches(&$games): array
    {
        $ids = [];

        foreach ((array) $games as $game) {
            $ids[] = (int) ($game->team1 ?? 0);
            $ids[] = (int) ($game->team2 ?? 0);
        }

        $ids = array_values(array_unique(array_filter($ids)));

        if (!$ids) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);

        $db->setQuery($query);
        $result = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $result[$row->id] = $row;
        }

        return $result;
    }

    /**
     * Differentiate cached team lists by layout and selected filters.
     * Appends season, club, country, age-group, sports type and state
     * to Joomla's inherited store ID to avoid mixing list selections.
     * @param string $id Base cache key.
     * @return string Filter-specific Joomla list cache key.
     */
    protected function getStoreId($id = '')
    {
        $id .= ':' . (string) $this->getState('layout');
        $id .= ':' . (int) $this->getState('season.id');
        $id .= ':' . (int) $this->getState('filter.club_id');
        $id .= ':' . (string) $this->getState('filter.search');
        $id .= ':' . (string) $this->getState('filter.search_nation');
        $id .= ':' . (string) $this->getState('filter.search_agegroup');
        $id .= ':' . (string) $this->getState('filter.sports_type');
        $id .= ':' . (string) $this->getState('filter.state');

        return parent::getStoreId($id);
    }
}
