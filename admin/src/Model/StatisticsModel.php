<?php
/**
 * Joomla 5/6 administrator statistics list model.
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

/**
 * Native Joomla 5/6 administrator statistics list model.
 */
final class StatisticsModel extends SportsManagementListModel
{
    protected $_identifier = 'statistics';

    /**
     * Register statistics list filters and sortable columns.
     * @param array $config Joomla administrator list configuration.
     * @param MVCFactoryInterface|null $factory Optional model factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'obj.name', 'name',
            'obj.short', 'short',
            'obj.icon', 'icon',
            'obj.sports_type_id', 'sports_type_id', 'sports_type',
            'obj.published', 'published', 'state', 'search',
            'obj.id', 'id',
            'obj.ordering', 'ordering',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Build the filtered statistics administrator query.
     * Joins sport type and editor information, applies bound search
     * filters and validates sorting against recognised columns.
     * @return mixed Joomla database query for statistic definitions.
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                'obj.*',
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('uc.name', 'editor'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic', 'obj'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('obj.sports_type_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'uc')
                . ' ON ' . $db->quoteName('uc.id') . ' = ' . $db->quoteName('obj.checked_out')
            );

        $search = trim((string) $this->getState('filter.search'));
        if ($search !== '') {
            $token = '%' . $db->escape($search, true) . '%';
            $query->where('LOWER(' . $db->quoteName('obj.name') . ') LIKE LOWER(:statisticsSearch)')
                ->bind(':statisticsSearch', $token, ParameterType::STRING);
        }

        $sportsType = (int) $this->getState('filter.sports_type');
        if ($sportsType > 0) {
            $query
                ->where($db->quoteName('obj.sports_type_id') . ' = :sportsType')
                ->bind(':sportsType', $sportsType, ParameterType::INTEGER);
        }

        $state = $this->getState('filter.state');
        if ($state !== '' && is_numeric($state)) {
            $publishedState = (int) $state;
            $query
                ->where($db->quoteName('obj.published') . ' = :publishedState')
                ->bind(':publishedState', $publishedState, ParameterType::INTEGER);
        }

        $orderingMap = [
            'obj.name' => $db->quoteName('obj.name'),
            'name' => $db->quoteName('obj.name'),
            'obj.short' => $db->quoteName('obj.short'),
            'short' => $db->quoteName('obj.short'),
            'obj.icon' => $db->quoteName('obj.icon'),
            'icon' => $db->quoteName('obj.icon'),
            'obj.sports_type_id' => $db->quoteName('obj.sports_type_id'),
            'sports_type_id' => $db->quoteName('obj.sports_type_id'),
            'obj.published' => $db->quoteName('obj.published'),
            'published' => $db->quoteName('obj.published'),
            'state' => $db->quoteName('obj.published'),
            'obj.id' => $db->quoteName('obj.id'),
            'id' => $db->quoteName('obj.id'),
            'obj.ordering' => $db->quoteName('obj.ordering'),
            'ordering' => $db->quoteName('obj.ordering'),
        ];
        $ordering = (string) $this->getState('list.ordering', 'obj.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($orderingMap[$ordering] ?? $orderingMap['obj.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * List statistics already assigned to a playing position.
     * @param int $id Playing-position identifier.
     * @return array<int,object> Assigned statistic selector items.
     */
    public function getPositionStatsOptions($id): array
    {
        $positionId = max(0, (int) $id);
        if ($positionId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('s.id', 'value'),
                "CONCAT(" . $db->quoteName('s.name') . ", ' (' , " . $db->quoteName('st.name') . ", ')') AS " . $db->quoteName('text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic', 's'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_position_statistic', 'ps')
                . ' ON ' . $db->quoteName('ps.statistic_id') . ' = ' . $db->quoteName('s.id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('s.sports_type_id')
            )
            ->where($db->quoteName('ps.position_id') . ' = :positionId')
            ->order($db->quoteName('ps.ordering') . ' ASC')
            ->bind(':positionId', $positionId, ParameterType::INTEGER);

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * List statistics not yet assigned to a playing position.
     * @param int $id Playing-position identifier.
     * @return array<int,object> Unassigned statistic options.
     */
    public function getAvailablePositionStatsOptions($id): array
    {
        $positionId = max(0, (int) $id);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('s.id', 'value'),
                "CONCAT(" . $db->quoteName('s.name') . ", ' (' , " . $db->quoteName('st.name') . ", ')') AS " . $db->quoteName('text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic', 's'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_position_statistic', 'ps')
                . ' ON ' . $db->quoteName('ps.statistic_id') . ' = ' . $db->quoteName('s.id')
                . ' AND ' . $db->quoteName('ps.position_id') . ' = :availablePositionId'
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('s.sports_type_id')
            )
            ->where($db->quoteName('ps.id') . ' IS NULL')
            ->order($db->quoteName('s.ordering') . ' ASC')
            ->bind(':availablePositionId', $positionId, ParameterType::INTEGER);

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Load all statistic definitions for a Joomla selection field.
     * @return array<int,object> Statistic selector items.
     */
    public function getStatisticListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('short'),
                $db->quoteName('class'),
                $db->quoteName('note'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic'))
            ->order($db->quoteName('name') . ' ASC');

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Restore native and legacy statistics filter values and ordering.
     *
     * @param string $ordering Default ordering column.
     * @param string $direction Default sort direction.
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
                'state' => ['filter_state', 'filter_published'],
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

}
