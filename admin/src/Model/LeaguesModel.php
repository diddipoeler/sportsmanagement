<?php
/**
 * Native Joomla 5/6 administrator list model for leagues.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorListFilterState;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

final class LeaguesModel extends SportsManagementListModel
{
    /**
     * Initialise the league list model with default filter and ordering fields unless the caller provides a custom field list.
     * @param array $config Model configuration.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'obj.name', 'name',
            'obj.short_name', 'short_name',
            'obj.country', 'country',
            'obj.published_act_season', 'published_act_season',
            'obj.champions_complete', 'champions_complete',
            'obj.league_level', 'league_level',
            'obj.published', 'published', 'state', 'search',
            'search_nation', 'search_agegroup', 'search_league_level', 'search_champions_complete', 'search_associations_leagues', 'search_federation',
            'obj.ordering', 'ordering',
            'obj.id', 'id',
            'st.name', 'sportstype',
            'ag.name', 'agegroup',
            'fed.name', 'fedname',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Restore native Joomla list filters and historical request aliases.
     * Validate the selected ordering, preserve user state and reset pagination
     * when an older filter parameter changes.
     *
     * @param string $ordering Default ordering column.
     * @param string $direction Default sort direction.
     * @return void
     */
    protected function populateState($ordering = 'obj.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $normalized = AdministratorListFilterState::restore(
            $app,
            $this->context,
            [
                'search' => ['filter_search'],
                'state' => ['filter_state'],
                'search_nation' => ['filter_search_nation'],
                'search_agegroup' => ['filter_search_agegroup'],
                'search_league_level' => ['filter_search_league_level'],
                'search_champions_complete' => ['filter_search_champions_complete'],
                'search_associations_leagues' => ['filter_search_associations_leagues'],
                'search_federation' => ['filter_search_federation'],
            ],
            $this->filter_fields,
            (string) $ordering,
            (string) $direction,
            (string) $this->getState('list.ordering', $ordering),
            (string) $this->getState('list.direction', $direction)
        );

        foreach ($normalized as $key => $value) {
            $this->setState($key, $value);
        }

        // The dependent country and federation fields use these shared
        // administrator selections to load their available options.
        $app->setUserState('com_sportsmanagement.leaguenation', $normalized['filter.search_nation']);
        $app->setUserState('com_sportsmanagement.leaguefederation', $normalized['filter.search_federation']);
    }

    /**
     * Include the active filters in Joomla's list and query cache identity.
     *
     * @param string $id Optional cache identifier.
     * @return string Filter-specific store identifier.
     */
    protected function getStoreId($id = '')
    {
        foreach (['search', 'state', 'search_nation', 'search_agegroup', 'search_league_level', 'search_champions_complete', 'search_associations_leagues', 'search_federation'] as $filter) {
            $id .= ':' . serialize($this->getState('filter.' . $filter, ''));
        }

        return parent::getStoreId($id);
    }

    /**
     * Build the administrator league list query with sport, editor, age-group and association details. Apply bound search and filter values and restrict ordering to the supported column map and ascending or descending direction.
     * @return \Joomla\Database\DatabaseQuery Prepared league list query.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('obj.id'),
                $db->quoteName('obj.name'),
                $db->quoteName('obj.short_name'),
                $db->quoteName('obj.alias'),
                $db->quoteName('obj.associations'),
                $db->quoteName('obj.country'),
                $db->quoteName('obj.ordering'),
                $db->quoteName('obj.picture'),
                $db->quoteName('obj.checked_out'),
                $db->quoteName('obj.checked_out_time'),
                $db->quoteName('obj.agegroup_id'),
                $db->quoteName('obj.published'),
                $db->quoteName('obj.modified'),
                $db->quoteName('obj.modified_by'),
                $db->quoteName('obj.published_act_season'),
                $db->quoteName('obj.league_level'),
                $db->quoteName('obj.champions_complete'),
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('uc.name', 'editor'),
                $db->quoteName('ag.name', 'agegroup'),
                $db->quoteName('fed.name', 'fedname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_league', 'obj'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('obj.sports_type_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'uc')
                . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('obj.checked_out')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_agegroup', 'ag')
                . ' ON ' . $db->quoteName('ag.id') . ' = ' . $db->quoteName('obj.agegroup_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_associations', 'fed')
                . ' ON ' . $db->quoteName('fed.id') . ' = ' . $db->quoteName('obj.associations')
            );

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';

        if ($search !== '') {
            $searchName = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $searchShortName = $searchName;
            $query->where(
                '(' . $db->quoteName('obj.name') . " LIKE :leagueSearchName ESCAPE '!'"
                . ' OR ' . $db->quoteName('obj.short_name') . " LIKE :leagueSearchShortName ESCAPE '!')"
            )
                ->bind(':leagueSearchName', $searchName, ParameterType::STRING)
                ->bind(':leagueSearchShortName', $searchShortName, ParameterType::STRING);
        }

        $country = trim((string) $this->getState('filter.search_nation'));

        if ($country !== '') {
            $query->where($db->quoteName('obj.country') . ' = :leagueCountry')
                ->bind(':leagueCountry', $country, ParameterType::STRING);
        }

        $association = (int) $this->getState('filter.search_associations_leagues');

        if ($association > 0) {
            $query->where($db->quoteName('obj.associations') . ' = :leagueAssociation')
                ->bind(':leagueAssociation', $association, ParameterType::INTEGER);
        }

        $federation = (int) $this->getState('filter.search_federation');

        if ($federation > 0) {
            $query
                ->join(
                    'LEFT',
                    $db->quoteName('#__sportsmanagement_countries', 'co')
                    . ' ON ' . $db->quoteName('co.alpha3') . ' = ' . $db->quoteName('obj.country')
                )
                ->where($db->quoteName('co.federation') . ' = :leagueFederation')
                ->bind(':leagueFederation', $federation, ParameterType::INTEGER);
        }

        $agegroup = (int) $this->getState('filter.search_agegroup');

        if ($agegroup > 0) {
            $query->where($db->quoteName('obj.agegroup_id') . ' = :leagueAgegroup')
                ->bind(':leagueAgegroup', $agegroup, ParameterType::INTEGER);
        }

        $leagueLevel = (int) $this->getState('filter.search_league_level');

        if ($leagueLevel > 0) {
            $query->where($db->quoteName('obj.league_level') . ' = :leagueLevel')
                ->bind(':leagueLevel', $leagueLevel, ParameterType::INTEGER);
        }

        $champions = $this->getState('filter.search_champions_complete');

        if ($champions !== '' && is_numeric($champions)) {
            $champions = (int) $champions;
            $query->where($db->quoteName('obj.champions_complete') . ' = :leagueChampionsComplete')
                ->bind(':leagueChampionsComplete', $champions, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where($db->quoteName('obj.published') . ' = :leaguePublished')
                ->bind(':leaguePublished', $published, ParameterType::INTEGER);
        }

        $map = [
            'obj.name' => $db->quoteName('obj.name'),
            'name' => $db->quoteName('obj.name'),
            'obj.short_name' => $db->quoteName('obj.short_name'),
            'short_name' => $db->quoteName('obj.short_name'),
            'obj.country' => $db->quoteName('obj.country'),
            'country' => $db->quoteName('obj.country'),
            'obj.published_act_season' => $db->quoteName('obj.published_act_season'),
            'published_act_season' => $db->quoteName('obj.published_act_season'),
            'obj.champions_complete' => $db->quoteName('obj.champions_complete'),
            'champions_complete' => $db->quoteName('obj.champions_complete'),
            'obj.league_level' => $db->quoteName('obj.league_level'),
            'league_level' => $db->quoteName('obj.league_level'),
            'obj.published' => $db->quoteName('obj.published'),
            'published' => $db->quoteName('obj.published'),
            'state' => $db->quoteName('obj.published'),
            'obj.ordering' => $db->quoteName('obj.ordering'),
            'ordering' => $db->quoteName('obj.ordering'),
            'obj.id' => $db->quoteName('obj.id'),
            'id' => $db->quoteName('obj.id'),
            'st.name' => $db->quoteName('st.name'),
            'sportstype' => $db->quoteName('st.name'),
            'ag.name' => $db->quoteName('ag.name'),
            'agegroup' => $db->quoteName('ag.name'),
            'fed.name' => $db->quoteName('fed.name'),
            'fedname' => $db->quoteName('fed.name'),
        ];

        $ordering = (string) $this->getState('list.ordering', 'obj.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($map[$ordering] ?? $map['obj.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Load league identifiers, names and levels in alphabetical order, optionally restricting the result to the selected country and association.
     * @return array League records.
     */
    public function getLeagues(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('league_level'),
            ])
            ->from($db->quoteName('#__sportsmanagement_league'))
            ->order($db->quoteName('name') . ' ASC');

        $country = trim((string) $this->getState('filter.search_nation'));

        if ($country !== '') {
            $query->where($db->quoteName('country') . ' = :listCountry')
                ->bind(':listCountry', $country, ParameterType::STRING);
        }

        $association = (int) $this->getState('filter.search_associations_leagues');

        if ($association > 0) {
            $query->where($db->quoteName('associations') . ' = :listAssociation')
                ->bind(':listAssociation', $association, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Load country, association and age-group value/text option lists for inline editing, ordered by their display names.
     * @return array{countries:array,associations:array,agegroups:array} Selection options.
     */
    public function getInlineOptions(): array
    {
        $db = $this->getDatabase();

        $load = static function ($db, string $table, string $valueField, string $textField, string $orderField): array {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName($valueField, 'value'),
                    $db->quoteName($textField, 'text'),
                ])
                ->from($db->quoteName($table))
                ->order($db->quoteName($orderField));
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        };

        return [
            'countries' => $load($db, '#__sportsmanagement_countries', 'alpha3', 'name', 'name'),
            'associations' => $load($db, '#__sportsmanagement_associations', 'id', 'name', 'name'),
            'agegroups' => $load($db, '#__sportsmanagement_agegroup', 'id', 'name', 'name'),
        ];
    }
}
