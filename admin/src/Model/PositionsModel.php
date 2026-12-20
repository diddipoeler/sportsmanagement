<?php
/**
 * Native Joomla 5/6 list model for positions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorListFilterState;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

final class PositionsModel extends SportsManagementListModel
{
    /**
     * Initialise the position list model and its Joomla configuration.
     *
     * @param mixed $config config value.
     * @param ?MVCFactoryInterface $factory factory value.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'po.name', 'name',
            'po.picture', 'picture',
            'po.parent_id', 'parent_id',
            'po.sports_type_id', 'sports_type',
            'po.persontype', 'persontype',
            'po.published', 'published', 'state', 'search',
            'po.ordering', 'ordering',
            'po.modified', 'modified',
            'po.modified_by', 'modified_by',
            'po.id', 'id',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Restore position list filters and sorting from Joomla user state.
     *
     * @param mixed $ordering ordering value.
     * @param mixed $direction direction value.
     * @return mixed
     */
    protected function populateState($ordering = 'po.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $normalized = AdministratorListFilterState::restore(
            $this->administratorApplication(),
            $this->context,
            [
                'search' => ['filter_search'],
                'state' => ['filter_state'],
                'sports_type' => ['filter_sports_type'],
                'persontype' => ['filter_persontype'],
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
        foreach (['search', 'state', 'sports_type', 'persontype'] as $filter) {
            $id .= ':' . serialize($this->getState('filter.' . $filter, ''));
        }

        return parent::getStoreId($id);
    }


    /**
     * Build the filtered database query for available positions.
     * @return mixed
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $eventCount = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_position_eventtype', 'pe_count'))
            ->where($db->quoteName('pe_count.position_id') . ' = ' . $db->quoteName('po.id'));
        $statCount = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_position_statistic', 'ps_count'))
            ->where($db->quoteName('ps_count.position_id') . ' = ' . $db->quoteName('po.id'));
        $query = $db->createQuery()
            ->select([
                $db->quoteName('po.id'),
                $db->quoteName('po.name'),
                $db->quoteName('po.alias'),
                $db->quoteName('po.picture'),
                $db->quoteName('po.parent_id'),
                $db->quoteName('po.sports_type_id'),
                $db->quoteName('po.persontype'),
                $db->quoteName('po.published'),
                $db->quoteName('po.ordering'),
                $db->quoteName('po.checked_out'),
                $db->quoteName('po.checked_out_time'),
                $db->quoteName('po.modified'),
                $db->quoteName('po.modified_by'),
                $db->quoteName('pop.name', 'parent_name'),
                $db->quoteName('st.name', 'sportstype'),
                $db->quoteName('u.name', 'editor'),
                '(' . $eventCount . ') AS ' . $db->quoteName('countEvents'),
                '(' . $statCount . ') AS ' . $db->quoteName('countStats'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'po'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('po.sports_type_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_position', 'pop')
                . ' ON ' . $db->quoteName('pop.id') . ' = ' . $db->quoteName('po.parent_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('po.checked_out')
            );

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $token = '%' . $db->escape($search, true) . '%';
            $query->where('LOWER(' . $db->quoteName('po.name') . ') LIKE LOWER(:positionSearch)')
                ->bind(':positionSearch', $token, ParameterType::STRING);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $publishedState = (int) $state;
            $query->where($db->quoteName('po.published') . ' = :positionPublished')
                ->bind(':positionPublished', $publishedState, ParameterType::INTEGER);
        }

        $sportstype = (int) $this->getState('filter.sports_type');

        if ($sportstype > 0) {
            $query->where($db->quoteName('po.sports_type_id') . ' = :positionSportsType')
                ->bind(':positionSportsType', $sportstype, ParameterType::INTEGER);
        }

        $persontype = (int) $this->getState('filter.persontype');

        if ($persontype > 0) {
            $query->where($db->quoteName('po.persontype') . ' = :positionPersonType')
                ->bind(':positionPersonType', $persontype, ParameterType::INTEGER);
        }

        $map = [
            'po.name' => $db->quoteName('po.name'),
            'name' => $db->quoteName('po.name'),
            'po.picture' => $db->quoteName('po.picture'),
            'picture' => $db->quoteName('po.picture'),
            'po.parent_id' => $db->quoteName('po.parent_id'),
            'parent_id' => $db->quoteName('po.parent_id'),
            'po.sports_type_id' => $db->quoteName('po.sports_type_id'),
            'sports_type' => $db->quoteName('po.sports_type_id'),
            'po.persontype' => $db->quoteName('po.persontype'),
            'persontype' => $db->quoteName('po.persontype'),
            'po.published' => $db->quoteName('po.published'),
            'published' => $db->quoteName('po.published'),
            'state' => $db->quoteName('po.published'),
            'po.ordering' => $db->quoteName('po.ordering'),
            'ordering' => $db->quoteName('po.ordering'),
            'po.modified' => $db->quoteName('po.modified'),
            'modified' => $db->quoteName('po.modified'),
            'po.modified_by' => $db->quoteName('po.modified_by'),
            'modified_by' => $db->quoteName('po.modified_by'),
            'po.id' => $db->quoteName('po.id'),
            'id' => $db->quoteName('po.id'),
        ];

        $ordering = (string) $this->getState('list.ordering', 'po.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($map[$ordering] ?? $map['po.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * List top-level positions for grouping player and staff roles.
     * @return array
     */
    public function getParentsPositions(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('alias'),
                $db->quoteName('parent_id'),
                $db->quoteName('persontype'),
                $db->quoteName('sports_type_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position'))
            ->where($db->quoteName('parent_id') . ' = 0')
            ->order($db->quoteName('ordering') . ' ASC');

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * List project-specific positions filtered by person category.
     *
     * @param mixed $projectId projectId value.
     * @param mixed $persontype persontype value.
     * @return array
     */
    public function getProjectPositions($projectId, $persontype = 1): array
    {
        $projectId = max(0, (int) $projectId);
        $personType = max(0, (int) $persontype);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppos.id', 'value'),
                $db->quoteName('pos.name', 'text'),
                $db->quoteName('ppos.position_id', 'position_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('pos.id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :projectPositionProjectId')
            ->where($db->quoteName('pos.persontype') . ' = :projectPositionPersonType')
            ->order($db->quoteName('pos.ordering') . ' ASC')
            ->bind(':projectPositionProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':projectPositionPersonType', $personType, ParameterType::INTEGER);

        $db->setQuery($query);
        $positions = $db->loadObjectList() ?: [];

        foreach ($positions as $position) {
            $position->text = Text::_($position->text);
        }

        return $positions;
    }

    /**
     * List positions available for the specified project.
     *
     * @param mixed $projectId projectId value.
     * @return array
     */
    public function getPositions($projectId): array
    {
        $projectId = max(0, (int) $projectId);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pp.id', 'value'),
                $db->quoteName('p.name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'p'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_project_position', 'pp')
                . ' ON ' . $db->quoteName('pp.position_id') . ' = ' . $db->quoteName('p.id')
            )
            ->where($db->quoteName('pp.project_id') . ' = :positionProjectId')
            ->order($db->quoteName('p.ordering') . ' ASC')
            ->bind(':positionProjectId', $projectId, ParameterType::INTEGER);

        $db->setQuery($query);
        $positions = $db->loadObjectList() ?: [];

        foreach ($positions as $position) {
            $position->text = Text::_($position->text);
        }

        return $positions;
    }

    /**
     * List every available position regardless of project selection.
     * @return array
     */
    public function getAllPositions(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pos.id', 'value'),
                $db->quoteName('pos.name', 'posName'),
                $db->quoteName('s.name', 'sName'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_sports_type', 's')
                . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('pos.sports_type_id')
            )
            ->where($db->quoteName('pos.published') . ' = 1')
            ->order($db->quoteName('pos.ordering') . ', ' . $db->quoteName('pos.name'));

        $db->setQuery($query);
        $items = $db->loadObjectList() ?: [];

        foreach ($items as $item) {
            $item->text = Text::_($item->posName) . ' (' . Text::_($item->sName) . ')';
        }

        return $items;
    }

    /**
     * Build position selector options for administrator forms.
     * @return array
     */
    public function getPositionListSelect(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name'),
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('alias'),
                $db->quoteName('parent_id'),
                $db->quoteName('persontype'),
                $db->quoteName('sports_type_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position'))
            ->order($db->quoteName('name') . ' ASC');

        $db->setQuery($query);
        $positions = $db->loadObjectList() ?: [];

        foreach ($positions as $position) {
            $position->text = Text::_($position->text);
        }

        return $positions;
    }
}
