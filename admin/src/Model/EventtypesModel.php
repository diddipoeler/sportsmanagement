<?php
/**
 * Native Joomla 5/6 event-types list model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorListFilterState;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/** Native Joomla 5/6 list model for event types. */
final class EventtypesModel extends SportsManagementListModel
{
    /**
     * Register filter and ordering fields for the event-types list.
     * Initialises Joomla's list model with event and sport-type aliases
     * without discarding custom configuration supplied by MVCFactory.
     * @param array $config List-model configuration.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'obj.name', 'name',
            'obj.icon', 'icon',
            'obj.sports_type_id', 'sports_type_id',
            'obj.published', 'published', 'state', 'search',
            'obj.id', 'id',
            'obj.ordering', 'ordering',
            'st.name', 'sports_type',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Restore the administrator's event-type filters.
     * Loads the search query, publication state and selected sport type
     * from Joomla user state for consistent navigation between requests.
     * @param string $ordering Default event-type ordering.
     * @param string $direction Default ascending/descending direction.
     * @return void
     */
    protected function populateState($ordering = 'obj.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $normalized = AdministratorListFilterState::restore(
            $this->administratorApplication(),
            $this->context,
            [
                'search' => ['filter_search'],
                'state' => ['filter_state'],
                'sports_type' => ['filter_sports_type'],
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
    }

    /**
     * Include the active filters in Joomla's list and query cache identity.
     *
     * @param string $id Optional cache identifier.
     * @return string Filter-specific store identifier.
     */
    protected function getStoreId($id = '')
    {
        foreach (['search', 'state', 'sports_type'] as $filter) {
            $id .= ':' . serialize($this->getState('filter.' . $filter, ''));
        }

        return parent::getStoreId($id);
    }


    /**
     * Create the filtered database query for event-type records.
     * Joins event types to sports categories and applies allowed search,
     * publication and sort criteria for Joomla's backend list view.
     * @return \Joomla\Database\DatabaseQuery List query with bound filter inputs.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('obj.id'),
                $db->quoteName('obj.name'),
                $db->quoteName('obj.alias'),
                $db->quoteName('obj.icon'),
                $db->quoteName('obj.sports_type_id'),
                $db->quoteName('obj.published'),
                $db->quoteName('obj.ordering'),
                $db->quoteName('obj.checked_out'),
                $db->quoteName('obj.checked_out_time'),
                $db->quoteName('obj.modified'),
                $db->quoteName('obj.modified_by'),
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('uc.name', 'editor'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype', 'obj'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('obj.sports_type_id'))
            ->join('LEFT', $db->quoteName('#__users', 'uc') . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('obj.checked_out'));

        $search = trim((string) $this->getState('filter.search'));
        if ($search !== '') {
            $token = '%' . $db->escape($search, true) . '%';
            $query->where('LOWER(' . $db->quoteName('obj.name') . ') LIKE LOWER(:eventSearch)')
                ->bind(':eventSearch', $token, ParameterType::STRING);
        }

        $state = $this->getState('filter.state');
        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where($db->quoteName('obj.published') . ' = :eventPublished')
                ->bind(':eventPublished', $published, ParameterType::INTEGER);
        }

        $sportsType = (int) $this->getState('filter.sports_type');
        if ($sportsType > 0) {
            $query->where($db->quoteName('obj.sports_type_id') . ' = :eventSportsType')
                ->bind(':eventSportsType', $sportsType, ParameterType::INTEGER);
        }

        $ordering = (string) $this->getState('list.ordering', 'obj.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $orderMap = [
            'obj.name' => $db->quoteName('obj.name'), 'name' => $db->quoteName('obj.name'),
            'obj.icon' => $db->quoteName('obj.icon'), 'icon' => $db->quoteName('obj.icon'),
            'obj.sports_type_id' => $db->quoteName('obj.sports_type_id'), 'sports_type_id' => $db->quoteName('obj.sports_type_id'),
            'st.name' => $db->quoteName('st.name'), 'sports_type' => $db->quoteName('st.name'),
            'obj.published' => $db->quoteName('obj.published'), 'published' => $db->quoteName('obj.published'), 'state' => $db->quoteName('obj.published'),
            'obj.ordering' => $db->quoteName('obj.ordering'), 'ordering' => $db->quoteName('obj.ordering'),
            'obj.id' => $db->quoteName('obj.id'), 'id' => $db->quoteName('obj.id'),
        ];
        $query->order(($orderMap[$ordering] ?? $orderMap['obj.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Native replacement for legacy MatchModel::getEventsOptions().
     *
     * @return array<int,object>
     */
    public function getEventsOptions($projectId = 0, $matchId = 0): array
    {
        $projectId = (int) $projectId;
        $matchId = (int) $matchId;

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();

        if ($matchId > 0) {
            $matchQuery = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__sportsmanagement_match'))
                ->where($db->quoteName('id') . ' = :eventMatchId')
                ->bind(':eventMatchId', $matchId, ParameterType::INTEGER);
            $db->setQuery($matchQuery);

            if ((int) $db->loadResult() === 0) {
                return [];
            }
        }

        $query = $db->createQuery()
            ->select([
                $db->quoteName('et.id', 'value'),
                $db->quoteName('et.name', 'text'),
                $db->quoteName('et.icon', 'icon'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'ppos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_position_eventtype', 'pet')
                . ' ON ' . $db->quoteName('pet.position_id') . ' = ' . $db->quoteName('ppos.position_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_eventtype', 'et')
                . ' ON ' . $db->quoteName('et.id') . ' = ' . $db->quoteName('pet.eventtype_id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :eventProjectId')
            ->where($db->quoteName('et.published') . ' = 1')
            ->bind(':eventProjectId', $projectId, ParameterType::INTEGER)
            ->group([
                $db->quoteName('et.id'),
                $db->quoteName('et.name'),
                $db->quoteName('et.icon'),
                $db->quoteName('et.ordering'),
            ])
            ->order($db->quoteName('et.ordering') . ' ASC')
            ->order($db->quoteName('et.id') . ' ASC');

        try {
            $db->setQuery($query);
            $items = $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return [];
        }

        foreach ($items as $item) {
            $item->text = Text::_((string) $item->text);
        }

        return $items;
    }

    /**
     * Load published event types for a specified sports category.
     * Uses the SportsManagement database resolver, joins translated sport
     * names and returns sorted value/text pairs for legacy selectors.
     * @param int $sportsTypeId Optional positive sport-type filter.
     * @return array<int,object> Available published event options.
     */
    public static function getEvents(int $sportsTypeId = 0): array
    {
        $db = (new SportsManagementDatabaseResolver())->resolve();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('evt.id', 'value'),
                $db->quoteName('evt.name', 'posname'),
                $db->quoteName('st.name', 'stname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype', 'evt'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('evt.sports_type_id')
            )
            ->where($db->quoteName('evt.published') . ' = 1')
            ->order($db->quoteName('evt.name') . ' ASC');

        if ($sportsTypeId > 0) {
            $query->where($db->quoteName('evt.sports_type_id') . ' = :eventsSportsTypeId')
                ->bind(':eventsSportsTypeId', $sportsTypeId, ParameterType::INTEGER);
        }

        $db->setQuery($query);
        $items = $db->loadObjectList() ?: [];

        foreach ($items as $item) {
            $item->text = Text::_($item->posname) . ' (' . Text::_($item->stname) . ')';
        }

        return $items;
    }

    /**
     * Return event types already assigned to a position.
     *
     * @param int $positionId Position ID.
     *
     * @return array|false
     */
    public function getEventsPosition($positionId = 0)
    {
        $db = $this->getDatabase();
        $positionId = (int) $positionId;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p.id', 'value'),
                $db->quoteName('p.name', 'posname'),
                $db->quoteName('st.name', 'stname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype', 'p'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position_eventtype', 'pe') . ' ON ' . $db->quoteName('pe.eventtype_id') . ' = ' . $db->quoteName('p.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_sports_type', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('p.sports_type_id'))
            ->order($db->quoteName('pe.ordering') . ' ASC');

        if ($positionId > 0) {
            $query->where($db->quoteName('pe.position_id') . ' = :eventPositionId')
                ->bind(':eventPositionId', $positionId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            $items = $db->loadObjectList() ?: [];

            foreach ($items as $item) {
                $item->text = Text::_($item->posname) . ' (' . Text::_($item->stname) . ')';
            }

            return $items;
        } catch (\RuntimeException $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement event type options query failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->administratorApplication()->enqueueMessage(
                \Joomla\CMS\Language\Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );

            return false;
        }
    }

    /**
     * Return all event types as value/text options.
     */
    public function getEventList(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype'))
            ->order($db->quoteName('name') . ' ASC');

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }
}
