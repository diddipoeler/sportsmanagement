<?php
/**
 * Native Joomla 5/6 list model for clubs.
 *
 * @package     SportsManagement
 * @subpackage  com_sportsmanagement
 * @version     5.6.0
 * @author      diddipoeler
 * @copyright   Copyright (C) diddipoeler
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 list model for clubs.
 */
class ClubsModel extends SportsManagementListModel
{
    /**
     * Register the supported club-list filters and sortable columns.
     * Passes the approved column aliases to Joomla's list-model constructor
     * and preserves caller-provided filter fields when present.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Factory used for native MVC dependencies.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'a.name', 'name',
            'a.website', 'website',
            'a.country', 'country',
            'a.state', 'state',
            'a.location', 'location',
            'a.founded_year', 'founded_year',
            'a.id', 'id',
            'a.published', 'published',
            'a.ordering', 'ordering',
            'a.modified', 'modified',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Populate the administrator's club search and sort preferences.
     * Restores session-backed filters from the current Joomla application
     * and constrains ordering to registered database columns.
     * @param string $ordering Default sort column.
     * @param string $direction Default sort direction.
     * @return void
     */
    protected function populateState($ordering = 'a.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();

        $input = $app->getInput();
        $native = $input->get('filter', [], 'array');
        $native = is_array($native) ? $native : [];
        $saved = $app->getUserState($this->context . '.filter', []);
        $saved = is_array($saved) ? $saved : [];
        foreach (['search', 'state', 'search_nation', 'association', 'season',
            'geo_daten', 'standard_picture', 'search_association'] as $name) {
            $legacy = 'filter_' . $name;
            if (array_key_exists($name, $native)) {
                $raw = $native[$name];
            } elseif ($input->exists($legacy)) {
                $raw = $input->get($legacy, '', 'raw');
            } else {
                continue;
            }
            $value = is_string($raw) || is_int($raw) ? trim((string) $raw) : '';
            $this->setState('filter.' . $name, $value);
            $saved[$name] = $value;
        }
        $app->setUserState($this->context . '.filter', $saved);

        $order = $app->getUserStateFromRequest(
            $this->context . '.filter_order',
            'filter_order',
            'a.name',
            'cmd'
        );
        $direction = strtoupper((string) $app->getUserStateFromRequest(
            $this->context . '.filter_order_Dir',
            'filter_order_Dir',
            'ASC',
            'cmd'
        ));

        $this->setState('list.ordering', in_array($order, $this->filter_fields, true) ? $order : 'a.name');
        $this->setState('list.direction', $direction === 'DESC' ? 'DESC' : 'ASC');

        // populateState() is still running here. Reading through getState() would
        // re-enter Joomla's lazy state initialisation on Joomla 5/6.
        $app->setUserState(
            'com_sportsmanagement.clubnation',
            (string) $this->state->get('filter.search_nation', '')
        );
        $app->setUserState(
            'com_sportsmanagement.search_association',
            (int) $this->state->get('filter.search_association', 0)
        );
    }

    /**
     * Build the filtered query used by the administrator club list.
     * Loads club fields and related display data, applies administrator
     * filters with bound parameters and restricts ORDER BY to safe columns.
     * @return \Joomla\Database\DatabaseQuery Query supplied to the list model.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery();

        $query
            ->select([
                $db->quoteName('a.name'),
                $db->quoteName('a.website'),
                $db->quoteName('a.twitter'),
                $db->quoteName('a.facebook'),
                $db->quoteName('a.email'),
                $db->quoteName('a.logo_big'),
                $db->quoteName('a.logo_middle'),
                $db->quoteName('a.logo_small'),
                $db->quoteName('a.country'),
                $db->quoteName('a.state'),
                $db->quoteName('a.alias'),
                $db->quoteName('a.zipcode'),
                $db->quoteName('a.location'),
                $db->quoteName('a.address'),
                $db->quoteName('a.latitude'),
                $db->quoteName('a.longitude'),
                $db->quoteName('a.id'),
                $db->quoteName('a.published'),
                $db->quoteName('a.unique_id'),
                $db->quoteName('a.founded_year'),
                $db->quoteName('a.new_club_id'),
                $db->quoteName('a.ordering'),
                $db->quoteName('a.checked_out'),
                $db->quoteName('a.checked_out_time'),
                $db->quoteName('a.modified'),
                $db->quoteName('a.modified_by'),
                $db->quoteName('uc.name', 'editor'),
                $db->quoteName('u1.username', 'modified_by_username'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club', 'a'))
            ->join('LEFT', $db->quoteName('#__users', 'uc') . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('a.checked_out'))
            ->join('LEFT', $db->quoteName('#__users', 'u1') . ' ON ' . $db->quoteName('u1.id') . ' = ' . $db->quoteName('a.modified_by'));

        $geoData = $this->getState('filter.geo_daten');

        if ($geoData === '0' || $geoData === 0) {
            $query->where('(' . $db->quoteName('a.latitude') . ' IS NULL OR ' . $db->quoteName('a.latitude') . ' = 0)');
        } elseif ($geoData === '1' || $geoData === 1) {
            $query->where($db->quoteName('a.latitude') . ' <> 0');
        }

        $rawSearch = $this->getState('filter.search', '');
        $search = is_string($rawSearch) || is_int($rawSearch) ? trim((string) $rawSearch) : '';

        if ($search !== '') {
            $token = '%' . strtr($search, ['!' => '!!', '_' => '!_']) . '%';
            $conditions = [
                'LOWER(' . $db->quoteName('a.name') . ') LIKE LOWER(:clubNameSearch) ESCAPE \'!\'',
                'LOWER(' . $db->quoteName('a.unique_id') . ') LIKE LOWER(:clubUniqueSearch) ESCAPE \'!\'',
                'LOWER(' . $db->quoteName('a.state') . ') LIKE LOWER(:clubStateSearch) ESCAPE \'!\'',
            ];
            $query->bind(':clubNameSearch', $token, ParameterType::STRING)
                ->bind(':clubUniqueSearch', $token, ParameterType::STRING)
                ->bind(':clubStateSearch', $token, ParameterType::STRING);

            if (ctype_digit($search)) {
                $searchId = (int) $search;
                $conditions[] = $db->quoteName('a.id') . ' = :clubSearchId';
                $query->bind(':clubSearchId', $searchId, ParameterType::INTEGER);
            }

            $query->where('(' . implode(' OR ', $conditions) . ')');
        }

        $country = (string) $this->getState('filter.search_nation');

        if ($country !== '' && $country !== '0') {
            $query->where($db->quoteName('a.country') . ' = :clubCountry')
                ->bind(':clubCountry', $country, ParameterType::STRING);
        }

        $season = (int) $this->getState('filter.season');

        if ($season > 0) {
            $seasonQuery = $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__sportsmanagement_team', 'season_team'))
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_id', 'season_link')
                    . ' ON ' . $db->quoteName('season_link.team_id') . ' = ' . $db->quoteName('season_team.id')
                )
                ->where($db->quoteName('season_team.club_id') . ' = ' . $db->quoteName('a.id'))
                ->where($db->quoteName('season_link.season_id') . ' = :clubSeasonId');

            $query->where('EXISTS (' . $seasonQuery . ')')
                ->bind(':clubSeasonId', $season, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where($db->quoteName('a.published') . ' = :clubPublished')
                ->bind(':clubPublished', $published, ParameterType::INTEGER);
        }

        $association = (int) $this->getState('filter.search_association');

        if ($association <= 0) {
            $association = (int) $this->getState('filter.association');
        }

        if ($association > 0) {
            $query->where($db->quoteName('a.associations') . ' = :clubAssociation')
                ->bind(':clubAssociation', $association, ParameterType::INTEGER);
        }

        if ((int) $this->getState('filter.standard_picture') === 1) {
            $placeholder = '%placeholder%';
            $emptyLogo = '';
            $query->where('(' . $db->quoteName('a.logo_big') . ' LIKE :clubPlaceholder OR ' . $db->quoteName('a.logo_big') . ' = :clubEmptyLogo)')
                ->bind(':clubPlaceholder', $placeholder, ParameterType::STRING)
                ->bind(':clubEmptyLogo', $emptyLogo, ParameterType::STRING);
        }

        $ordering = (string) $this->getState('list.ordering', 'a.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $orderMap = [
            'a.name' => $db->quoteName('a.name'),
            'name' => $db->quoteName('a.name'),
            'a.website' => $db->quoteName('a.website'),
            'website' => $db->quoteName('a.website'),
            'a.country' => $db->quoteName('a.country'),
            'country' => $db->quoteName('a.country'),
            'a.state' => $db->quoteName('a.state'),
            'state' => $db->quoteName('a.state'),
            'a.location' => $db->quoteName('a.location'),
            'location' => $db->quoteName('a.location'),
            'a.founded_year' => $db->quoteName('a.founded_year'),
            'founded_year' => $db->quoteName('a.founded_year'),
            'a.id' => $db->quoteName('a.id'),
            'id' => $db->quoteName('a.id'),
            'a.published' => $db->quoteName('a.published'),
            'published' => $db->quoteName('a.published'),
            'a.ordering' => $db->quoteName('a.ordering'),
            'ordering' => $db->quoteName('a.ordering'),
            'a.modified' => $db->quoteName('a.modified'),
            'modified' => $db->quoteName('a.modified'),
        ];

        $query->order(($orderMap[$ordering] ?? $orderMap['a.name']) . ' ' . $direction);
        if (in_array($ordering, ['a.founded_year', 'founded_year'], true)) {
            $query->order($db->quoteName('a.name') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');
        }

        return $query;
    }

    /**
     * Load master teams for the clubs on the current list page in one query.
     * Return teams grouped by club ID without changing club pagination.
     *
     * @param array $clubIds Visible club identifiers.
     * @return array<int,array<int,object>> Teams grouped by club ID.
     */
    public function getTeamsByClubIds(array $clubIds): array
    {
        $clubIds = array_values(array_unique(array_filter(array_map('intval', $clubIds), static fn (int $id): bool => $id > 0)));
        if (!$clubIds) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'club_id', 'name']))
            ->from($db->quoteName('#__sportsmanagement_team'))
            ->whereIn($db->quoteName('club_id'), $clubIds, ParameterType::INTEGER)
            ->order($db->quoteName('club_id') . ', ' . $db->quoteName('name') . ' ASC, ' . $db->quoteName('id') . ' ASC');
        $db->setQuery($query);
        $teams = [];
        foreach ($db->loadObjectList() ?: [] as $team) {
            $teams[(int) $team->club_id][] = $team;
        }

        return $teams;
    }

    /**
     * Build a club selector for administrator forms and filters.
     * Loads club identifiers, readable names and supporting metadata in
     * the order expected by Joomla form controls.
     * @return array<int,object> Club records formatted as select options.
     */
    public function getClubListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('country'),
                $db->quoteName('standard_playground'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club'))
            ->order($db->quoteName('name'));

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }
}
