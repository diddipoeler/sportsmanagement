<?php
/**
 * Native Joomla 5/6 administrator list model for project-position assignments.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 administrator list model for project-position assignments.
 */
final class ProjectpositionsModel extends SportsManagementListModel
{
    /**
     * Initialise the project positions list model.
     *
     * @param mixed $config config value.
     * @param ?MVCFactoryInterface $factory factory value.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'po.name', 'name',
            'po.parent_id', 'parent_id',
            'po.id', 'id',
            'pt.id', 'positiontoolid',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Native replacement for legacy MatchModel::getProjectPositionsOptions().
     *
     * @return array<int,object> keyed by project-position assignment id
     */
    public function getProjectPositionsOptions($id = 0, $personType = 1, $projectId = 0): array
    {
        $id = (int) $id;
        $personType = (int) $personType;
        $projectId = (int) $projectId;

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppos.id', 'value'),
                $db->quoteName('pos.name', 'text'),
                $db->quoteName('pos.id', 'posid'),
                $db->quoteName('ppos.id', 'pposid'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('pos.id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :projectId')
            ->order($db->quoteName('pos.ordering') . ' ASC')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        if ($personType > 0) {
            $query->where($db->quoteName('pos.persontype') . ' = :personType')
                ->bind(':personType', $personType, ParameterType::INTEGER);
        }

        if ($id > 0) {
            $query->where($db->quoteName('ppos.position_id') . ' = :positionId')
                ->bind(':positionId', $id, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            $items = $db->loadObjectList('value') ?: [];
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement project position lookup failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->setError(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            return [];
        }

        foreach ($items as $item) {
            $item->text = Text::_((string) $item->text);
        }

        return $items;
    }

    /**
     * Update selected positions assigned to a project.
     *
     * @param mixed $items items value.
     * @param mixed $project_id project id value.
     * @return mixed
     */
    public function updateprojectpositions($items = null, $project_id = 0)
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $items = is_iterable($items) ? $items : [];
        $projectId = (int) $project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('mp.match_id'))
            ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_match', 'm')
                . ' ON ' . $db->quoteName('m.id') . ' = ' . $db->quoteName('mp.match_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->where($db->quoteName('r.project_id') . ' = :projectId')
            ->where($db->quoteName('mp.project_position_id') . ' != 0')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            $matchIds = array_values(array_unique(array_map('intval', $db->loadColumn() ?: [])));

            if (!$matchIds) {
                return true;
            }

            foreach ($items as $item) {
                $positionId = (int) ($item->position_id ?? 0);
                $positionToolId = (int) ($item->positiontoolid ?? 0);

                if ($positionId <= 0 || $positionToolId <= 0) {
                    continue;
                }

                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_match_player'))
                    ->set($db->quoteName('project_position_id') . ' = :positionId')
                    ->where($db->quoteName('project_position_id') . ' = :positionToolId')
                    ->whereIn($db->quoteName('match_id'), $matchIds, ParameterType::INTEGER)
                    ->bind(':positionId', $positionId, ParameterType::INTEGER)
                    ->bind(':positionToolId', $positionToolId, ParameterType::INTEGER);
                $db->setQuery($query)->execute();
            }
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement project position operation 1 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->administratorApplication()->enqueueMessage(
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );

            return false;
        }

        return true;
    }

    /**
     * Assign standard sport positions to a project.
     *
     * @param mixed $project_id project id value.
     * @param mixed $sports_type_id sports type id value.
     * @return bool
     */
    public function insertStandardProjectPositions($project_id = 0, $sports_type_id = 0): bool
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.create', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $projectId = (int) $project_id;
        $sportsTypeId = (int) $sports_type_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_position'))
            ->where($db->quoteName('parent_id') . ' != 0')
            ->where($db->quoteName('sports_type_id') . ' = :sportsTypeId')
            ->whereIn($db->quoteName('persontype'), [1, 2], ParameterType::INTEGER)
            ->bind(':sportsTypeId', $sportsTypeId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            $positionIds = array_map('intval', $db->loadColumn() ?: []);

            foreach ($positionIds as $positionId) {
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__sportsmanagement_project_position'))
                    ->where($db->quoteName('project_id') . ' = :projectId')
                    ->where($db->quoteName('position_id') . ' = :positionId')
                    ->bind(':projectId', $projectId, ParameterType::INTEGER)
                    ->bind(':positionId', $positionId, ParameterType::INTEGER);
                $db->setQuery($query);

                if ((int) $db->loadResult() > 0) {
                    continue;
                }

                $assignment = new \stdClass();
                $assignment->project_id = $projectId;
                $assignment->position_id = $positionId;
                $db->insertObject('#__sportsmanagement_project_position', $assignment);
            }
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement project position operation 2 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->administratorApplication()->enqueueMessage(
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );

            return false;
        }

        return true;
    }

    /**
     * List child positions for the specified sport.
     *
     * @param mixed $sports_type_id sports type id value.
     * @return mixed
     */
    public function getSubPositions($sports_type_id = 1)
    {
        $sportsTypeId = (int) $sports_type_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
                $db->quoteName('sports_type_id', 'type'),
                $db->quoteName('parent_id', 'parentID'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position'))
            ->where($db->quoteName('sports_type_id') . ' = :sportsTypeId')
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('parent_id') . ' ASC')
            ->order($db->quoteName('name') . ' ASC')
            ->bind(':sportsTypeId', $sportsTypeId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            \Joomla\CMS\Log\Log::add(
                'SportsManagement project position operation 3 failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $this->administratorApplication()->enqueueMessage(
                Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
                'error'
            );

            return false;
        }
    }

    /**
     * Count positions assigned to the selected project.
     *
     * @param mixed $project_id project id value.
     * @return int
     */
    public function getProjectPositionsCount($project_id): int
    {
        $projectId = (int) $project_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_project_position', 'pp'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pp.project_id')
            )
            ->where($db->quoteName('p.id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * Restore project position selection and list ordering.
     *
     * @param mixed $ordering ordering value.
     * @param mixed $direction direction value.
     * @return mixed
     */
    protected function populateState($ordering = 'po.name', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $this->setState(
            'filter.search',
            $app->getUserStateFromRequest($this->context . '.filter.search', 'filter_search', '', 'string')
        );
        $this->setState(
            'filter.state',
            $app->getUserStateFromRequest($this->context . '.filter.state', 'filter_published', '', 'string')
        );
        $this->setState('filter.pid', $input->getInt('pid'));
    }

    /**
     * Build the filtered query for project positions.
     * @return mixed
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $eventCount = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_position_eventtype', 'pe'))
            ->where($db->quoteName('pe.position_id') . ' = ' . $db->quoteName('po.id'));
        $statCount = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_position_statistic', 'ps'))
            ->where($db->quoteName('ps.position_id') . ' = ' . $db->quoteName('po.id'));

        $projectId = (int) $this->getState('filter.pid');
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt') . '.*',
                $db->quoteName('pt.id', 'positiontoolid'),
                $db->quoteName('po') . '.*',
                $db->quoteName('po.name', 'name'),
                $db->quoteName('pid.name', 'parent_name'),
                '(' . $eventCount . ') AS ' . $db->quoteName('countEvents'),
                '(' . $statCount . ') AS ' . $db->quoteName('countStats'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'pt'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_position', 'po')
                . ' ON ' . $db->quoteName('pt.position_id') . ' = ' . $db->quoteName('po.id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_position', 'pid')
                . ' ON ' . $db->quoteName('po.parent_id') . ' = ' . $db->quoteName('pid.id')
            )
            ->where($db->quoteName('pt.project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $searchToken = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where('LOWER(' . $db->quoteName('po.name') . ') LIKE LOWER(:searchName) ESCAPE \'!\'')
                ->bind(':searchName', $searchToken, ParameterType::STRING);
        }

        $orderMap = [
            'po.name' => $db->quoteName('po.name'),
            'name' => $db->quoteName('po.name'),
            'po.parent_id' => $db->quoteName('po.parent_id'),
            'parent_id' => $db->quoteName('po.parent_id'),
            'po.id' => $db->quoteName('po.id'),
            'id' => $db->quoteName('po.id'),
            'pt.id' => $db->quoteName('pt.id'),
            'positiontoolid' => $db->quoteName('pt.id'),
        ];
        $ordering = (string) $this->getState('list.ordering', 'po.name');
        $direction = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($orderMap[$ordering] ?? $orderMap['po.name']) . ' ' . $direction);

        return $query;
    }

    /**
     * Load project metadata and every assigned position without list filters or pagination.
     * @param int $projectId Selected project identifier.
     * @return array Project and assignment records.
     */
    public function getAssignmentEditorData(int $projectId): array
    {
        if ($projectId <= 0) {
            return [];
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['id', 'name', 'sports_type_id'])
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where('id = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $project = $db->setQuery($query, 0, 1)->loadObject();
        if (!$project) {
            return [];
        }
        $query = $db->createQuery()
            ->select(['pp.position_id AS value', 'p.name AS text'])
            ->from($db->quoteName('#__sportsmanagement_project_position', 'pp'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'p') . ' ON p.id = pp.position_id')
            ->where('pp.project_id = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order('p.name ASC');
        $assigned = $db->setQuery($query)->loadObjectList('value') ?: [];
        $available = $this->getSubPositions((int) $project->sports_type_id);
        if ($available === false) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }
        return ['project' => $project, 'assigned' => array_values($assigned),
            'available' => array_values(array_filter($available, static fn ($row) => !isset($assigned[$row->value])))];
    }
}
