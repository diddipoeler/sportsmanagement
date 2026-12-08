<?php
/**
 * Joomla 5/6 administrator list model for project referees.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 administrator list model for project referees.
 */
final class ProjectrefereesModel extends SportsManagementListModel
{
    public int $project_id = 0;
    public int $season_id = 0;

    /**
     * Initialise the administrator project referee list model.
     *
     * @param mixed $config config value.
     * @param ?MVCFactoryInterface $factory factory value.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        $config['filter_fields'] = $config['filter_fields'] ?? [
            'p.firstname', 'firstname',
            'p.lastname', 'lastname',
            'p.nickname', 'nickname',
            'p.phone', 'phone',
            'p.email', 'email',
            'p.mobile', 'mobile',
            'p.id', 'person_id',
            'pref.project_position_id', 'project_position_id',
            'pref.published', 'published', 'state',
            'pref.ordering', 'ordering',
            'pref.picture', 'picture',
            'pref.id', 'id',
        ];

        parent::__construct($config, $factory);
    }

    /**
     * Assign selected referees to the requested project.
     *
     * @param mixed $cid cid value.
     * @param mixed $project_id project id value.
     * @return int
     */
    public function storeAssigned($cid, $project_id): int
    {
        $seasonPersonIds = $this->normaliseIds((array) $cid);
        $projectId = (int) $project_id;

        if (!$seasonPersonIds || $projectId <= 0) {
            return 0;
        }

        $app = $this->administratorApplication();
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('person_id'))
            ->from($db->quoteName('#__sportsmanagement_project_referee'))
            ->where($db->quoteName('project_id') . ' = :assignedProjectId')
            ->bind(':assignedProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);
        $current = array_flip(array_map('intval', $db->loadColumn() ?: []));
        $added = 0;
        $modified = Factory::getDate()->toSql();
        $userId = (int) $app->getIdentity()->id;

        foreach ($seasonPersonIds as $seasonPersonId) {
            if (isset($current[$seasonPersonId])) {
                continue;
            }

            try {
                $query = $db->createQuery()
                    ->select($db->quoteName('p.picture'))
                    ->from($db->quoteName('#__sportsmanagement_season_person_id', 'sp'))
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_person', 'p')
                        . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('sp.person_id')
                    )
                    ->where($db->quoteName('sp.id') . ' = :seasonPersonId')
                    ->where($db->quoteName('p.published') . ' = 1')
                    ->bind(':seasonPersonId', $seasonPersonId, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                $picture = $db->loadResult();

                if ($picture === null) {
                    continue;
                }

                $record = (object) [
                    'person_id' => $seasonPersonId,
                    'project_id' => $projectId,
                    'picture' => (string) $picture,
                    'modified' => $modified,
                    'modified_by' => $userId,
                ];
                $db->insertObject('#__sportsmanagement_project_referee', $record, 'id');
                $current[$seasonPersonId] = true;
                $added++;
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        return $added;
    }

    /**
     * Remove selected project referee assignments.
     *
     * @param mixed $cid cid value.
     * @return int
     */
    public function unassign($cid): int
    {
        $ids = $this->normaliseIds((array) $cid);

        if (!$ids) {
            return 0;
        }

        $db = $this->getDatabase();

        try {
            $query = $db->createQuery()
                ->delete($db->quoteName('#__sportsmanagement_match_referee'))
                ->whereIn($db->quoteName('project_referee_id'), $ids, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            $query = $db->createQuery()
                ->delete($db->quoteName('#__sportsmanagement_project_referee'))
                ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            return (int) $db->getAffectedRows();
        } catch (\Throwable $e) {
            $this->administratorApplication()->enqueueMessage($e->getMessage(), 'error');

            return 0;
        }
    }

    /**
     * Count referees associated with a project.
     *
     * @param mixed $project_id project id value.
     * @return int
     */
    public function getProjectRefereesCount($project_id): int
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_project_referee'))
            ->where($db->quoteName('project_id') . ' = :countProjectId')
            ->bind(':countProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * Load referee rows used by legacy assignment screens.
     * @return mixed
     */
    public function getItems2()
    {
        $db = $this->getDatabase();

        try {
            $db->setQuery($this->getListQuery());

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->administratorApplication()->enqueueMessage($e->getMessage(), 'error');

            return false;
        }
    }

    /**
     * Load the selected project record.
     *
     * @param mixed $project_id project id value.
     * @return mixed
     */
    public function getProject($project_id)
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p') . '.*',
                $db->quoteName('st.name', 'sport_type_name'),
                $db->quoteName('st.eventtime', 'useeventtime'),
                $db->quoteName('l.country'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_sports_type', 'st')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('p.sports_type_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_league', 'l')
                . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('p.league_id')
            )
            ->where($db->quoteName('p.id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: false;
    }

    /**
     * List referee positions configured for a project.
     *
     * @param mixed $project_id project id value.
     * @param mixed $persontype persontype value.
     * @return array
     */
    public function getProjectPositions($project_id, $persontype = 3): array
    {
        $projectId = (int) $project_id;
        $personType = (int) $persontype;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppos.id', 'value'),
                $db->quoteName('pos.name', 'text'),
                $db->quoteName('ppos.position_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('pos.id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :positionsProjectId')
            ->where($db->quoteName('pos.persontype') . ' = :positionsPersonType')
            ->bind(':positionsProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':positionsPersonType', $personType, ParameterType::INTEGER)
            ->order($db->quoteName('pos.ordering') . ' ASC');
        $db->setQuery($query);
        $positions = $db->loadObjectList() ?: [];

        foreach ($positions as $position) {
            $position->text = Text::_($position->text);
        }

        return $positions;
    }

    /**
     * Restore project referee filters and list ordering.
     *
     * @param mixed $ordering ordering value.
     * @param mixed $direction direction value.
     * @return mixed
     */
    protected function populateState($ordering = 'p.lastname', $direction = 'ASC')
    {
        parent::populateState($ordering, $direction);

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $projectId = $input->getInt('pid');

        if ($projectId <= 0) {
            $projectId = (int) $app->getUserState('com_sportsmanagement.pid', 0);
        }

        $this->project_id = max(0, $projectId);
        $this->season_id = (int) $app->getUserState('com_sportsmanagement.season_id', 0);
        $app->setUserState('com_sportsmanagement.pid', $this->project_id);
        $this->setState(
            'filter.search',
            $app->getUserStateFromRequest($this->context . '.filter.search', 'filter_search', '', 'string')
        );
        $this->setState(
            'filter.state',
            $app->getUserStateFromRequest($this->context . '.filter.state', 'filter_state', '', 'string')
        );
        $this->setState(
            'filter.search_nation',
            $app->getUserStateFromRequest(
                $this->context . '.filter.search_nation',
                'filter_search_nation',
                '',
                'string'
            )
        );
        $this->setState(
            'filter.project_position_id',
            $app->getUserStateFromRequest(
                $this->context . '.filter.project_position_id',
                'filter_project_position_id',
                '',
                'string'
            )
        );
    }

    /**
     * Build the filtered database query for project referees.
     * Restricts results to the project, optional season, nationality,
     * position, publication state and name search using bound parameters.
     * @return mixed
     */
    protected function getListQuery()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p') . '.*',
                $db->quoteName('tp.person_id', 'person_id'),
                $db->quoteName('tp.persontype'),
                $db->quoteName('tp.season_id'),
                $db->quoteName('tp.id', 'season_person_id'),
                $db->quoteName('pref.project_position_id'),
                $db->quoteName('pref.id', 'id'),
                $db->quoteName('pref.project_id'),
                $db->quoteName('pref.picture', 'picture'),
                $db->quoteName('pref.published', 'published'),
                $db->quoteName('pref.ordering', 'ordering'),
                $db->quoteName('pref.checked_out'),
                $db->quoteName('pref.checked_out_time'),
                $db->quoteName('u.name', 'editor'),
            ])
            ->from($db->quoteName('#__sportsmanagement_person', 'p'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_person_id', 'tp')
                . ' ON ' . $db->quoteName('tp.person_id') . ' = ' . $db->quoteName('p.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_referee', 'pref')
                . ' ON ' . $db->quoteName('pref.person_id') . ' = ' . $db->quoteName('tp.id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pref.checked_out')
            )
            ->where($db->quoteName('p.published') . ' = 1')
            ->where($db->quoteName('pref.project_id') . ' = :listProjectId')
            ->bind(':listProjectId', $this->project_id, ParameterType::INTEGER);

        if ($this->season_id > 0) {
            $query->where($db->quoteName('tp.season_id') . ' = :listSeasonId')
                ->bind(':listSeasonId', $this->season_id, ParameterType::INTEGER);
        }

        $country = trim((string) $this->getState('filter.search_nation', ''));
        if ($country !== '' && $country !== '0') {
            $query->where($db->quoteName('p.country') . ' = :refereeCountry')
                ->bind(':refereeCountry', $country, ParameterType::STRING);
        }

        $positionId = (int) $this->getState('filter.project_position_id');

        if ($positionId > 0) {
            $query->where($db->quoteName('pref.project_position_id') . ' = :listPositionId')
                ->bind(':listPositionId', $positionId, ParameterType::INTEGER);
        }

        $search = trim((string) $this->getState('filter.search'));

        if ($search !== '') {
            $token = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query->where(
                '(LOWER(' . $db->quoteName('p.lastname') . ') LIKE LOWER(:searchLastname) ESCAPE \'!\''
                . ' OR LOWER(' . $db->quoteName('p.firstname') . ') LIKE LOWER(:searchFirstname) ESCAPE \'!\''
                . ' OR LOWER(' . $db->quoteName('p.nickname') . ') LIKE LOWER(:searchNickname) ESCAPE \'!\')'
            )
                ->bind(':searchLastname', $token, ParameterType::STRING)
                ->bind(':searchFirstname', $token, ParameterType::STRING)
                ->bind(':searchNickname', $token, ParameterType::STRING);
        }

        $state = $this->getState('filter.state');

        if ($state !== '' && is_numeric($state)) {
            $published = (int) $state;
            $query->where($db->quoteName('pref.published') . ' = :listPublished')
                ->bind(':listPublished', $published, ParameterType::INTEGER);
        }

        $orderMap = [
            'p.firstname' => $db->quoteName('p.firstname'),
            'firstname' => $db->quoteName('p.firstname'),
            'p.lastname' => $db->quoteName('p.lastname'),
            'lastname' => $db->quoteName('p.lastname'),
            'p.nickname' => $db->quoteName('p.nickname'),
            'nickname' => $db->quoteName('p.nickname'),
            'p.phone' => $db->quoteName('p.phone'),
            'phone' => $db->quoteName('p.phone'),
            'p.email' => $db->quoteName('p.email'),
            'email' => $db->quoteName('p.email'),
            'p.mobile' => $db->quoteName('p.mobile'),
            'mobile' => $db->quoteName('p.mobile'),
            'p.id' => $db->quoteName('p.id'),
            'person_id' => $db->quoteName('p.id'),
            'pref.project_position_id' => $db->quoteName('pref.project_position_id'),
            'project_position_id' => $db->quoteName('pref.project_position_id'),
            'pref.published' => $db->quoteName('pref.published'),
            'published' => $db->quoteName('pref.published'),
            'state' => $db->quoteName('pref.published'),
            'pref.ordering' => $db->quoteName('pref.ordering'),
            'ordering' => $db->quoteName('pref.ordering'),
            'pref.picture' => $db->quoteName('pref.picture'),
            'picture' => $db->quoteName('pref.picture'),
            'pref.id' => $db->quoteName('pref.id'),
            'id' => $db->quoteName('pref.id'),
        ];
        $ordering = (string) $this->getState('list.ordering', 'p.lastname');
        $listDirection = strtoupper((string) $this->getState('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $query->order(($orderMap[$ordering] ?? $orderMap['p.lastname']) . ' ' . $listDirection);

        return $query;
    }

    /**
     * Build a cache key from the current referee list state.
     * Includes nationality and other filters to prevent reuse of unrelated rows.
     *
     * @param mixed $id id value.
     * @return mixed
     */
    protected function getStoreId($id = '')
    {
        $id .= ':' . $this->project_id;
        $id .= ':' . $this->season_id;
        $id .= ':' . (string) $this->getState('filter.search');
        $id .= ':' . (string) $this->getState('filter.state');
        $id .= ':' . (string) $this->getState('filter.project_position_id');
        $id .= ':' . (string) $this->getState('filter.search_nation');

        return parent::getStoreId($id);
    }

    /**
     * Normalise selected referee IDs into distinct positive identifiers.
     *
     * @param array $ids ids value.
     * @return array
     */
    private function normaliseIds(array $ids): array
    {
        return array_values(
            array_unique(
                array_filter(
                    array_map('intval', $ids),
                    static fn (int $id): bool => $id > 0
                )
            )
        );
    }
}
