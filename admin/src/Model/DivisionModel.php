<?php
/**
 * Native Joomla 5/6 administrator model for divisions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

final class DivisionModel extends SportsManagementAdminModel
{
    /**
     * Resolve the native division table using this model's active database.
     * Retain Joomla's MVC factory for custom table names and configurations.
     * @param string $name Requested table name, or empty for the default.
     * @param string $prefix Optional table prefix.
     * @param array $options Optional factory configuration.
     * @return mixed Native table or parent factory result.
     */
    public function getTable($name = '', $prefix = '', $options = [])
    {
        if (is_string($name) && ($name === '' || strcasecmp($name, 'Division') === 0)
            && in_array($prefix, ['', 'Administrator', 'sportsmanagementTable'], true)
            && $options === []) {
            $table = new \Diddipoeler\Component\SportsManagement\Administrator\Table\DivisionTable($this->getDatabase(), true);
            if (method_exists($this, 'shouldUseExceptions') && $this->shouldUseExceptions()) {
                $table->setUseExceptions(true);
            }
            return $table;
        }

        return parent::getTable($name, $prefix, $options);
    }

    /**
     * Delete selected divisions without leaving linked competition records orphaned.
     * Validate the complete selection against the active project before invoking
     * Joomla's native deletion and plugin events. Linked teams, matches, tree
     * records and child divisions must be reassigned or removed first.
     * @param array $pks Division identifiers, updated by Joomla's parent model.
     * @return bool Whether the selected divisions were deleted.
     */
    public function delete(&$pks)
    {
        $app = $this->administratorApplication();
        $user = $app->getIdentity();
        if ($user === null || !$user->authorise('core.delete', 'com_sportsmanagement')) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));

            return false;
        }

        $projectId = $app->getInput()->getInt('pid', 0);
        if ($projectId <= 0) {
            $projectId = (int) $app->getUserState('com_sportsmanagement.pid', 0);
        }

        $ids = [];
        foreach ((array) $pks as $value) {
            $id = is_int($value) ? $value : (
                is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1
                    ? filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT)
                    : false
            );
            if ($id === false || $id <= 0) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));

                return false;
            }
            $ids[$id] = $id;
        }
        $ids = array_values($ids);
        if ($projectId <= 0 || !$ids) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));

            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_division'))
            ->where($db->quoteName('project_id') . ' = :deleteDivisionProjectId')
            ->bind(':deleteDivisionProjectId', $projectId, ParameterType::INTEGER)
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
        $db->setQuery($query);
        $found = array_map('intval', $db->loadColumn() ?: []);

        if (array_diff($ids, $found)) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));

            return false;
        }

        $references = [
            '#__sportsmanagement_division' => 'parent_id',
            '#__sportsmanagement_match' => 'division_id',
            '#__sportsmanagement_project_team' => 'division_id',
            '#__sportsmanagement_project_team_division' => 'division_id',
            '#__sportsmanagement_treeto' => 'division_id',
        ];

        foreach ($references as $table => $column) {
            $query = $db->createQuery()
                ->select('1')
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);

            if ($db->loadResult()) {
                $this->setError(Text::_('COM_SPORTSMANAGEMENT_DIVISION_IN_USE'));

                return false;
            }
        }

        $pks = $ids;

        return parent::delete($pks);
    }

    /**
     * Remove references to selected groups without deleting the groups or competition data.
     * Restricts updates to the selected project, retains the master and group-specific
     * records, and aborts if a reference outside the project remains.
     * @param array $selection Selected division IDs from the administrator list.
     * @param int $projectId Project owning the selected divisions.
     * @return bool Whether all group assignments were removed.
     */
    public function unassign(array $selection, int $projectId): bool
    {
        $user = $this->administratorApplication()->getIdentity();
        if ($projectId <= 0 || !$selection || !$user || !$user->authorise('core.edit', 'com_sportsmanagement')) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));
            return false;
        }

        $ids = [];
        foreach ($selection as $value) {
            $id = is_int($value) ? $value : (
                is_string($value) && strlen($value) <= 64 && preg_match('/^[0-9]+$/D', $value) === 1
                    ? filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT)
                    : false
            );
            if ($id === false || $id <= 0) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                return false;
            }
            $ids[$id] = $id;
        }
        $ids = array_values($ids);
        $db = $this->getDatabase();
        $started = false;

        try {
            $db->transactionStart();
            $started = true;
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_division'))
                ->where($db->quoteName('project_id') . ' = :projectId')
                ->bind(':projectId', $projectId, ParameterType::INTEGER)
                ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
            $found = $db->setQuery($query)->loadColumn();
            if (!is_array($found) || array_diff($ids, array_map('intval', $found))) {
                throw new \RuntimeException('Invalid project division selection.');
            }

            // Preserve group-specific points and avoid unique-key collisions
            // when multiple division rows of a team become unassigned.
            $references = [
                'division' => ['parent_id', 'NULL'],
                'match' => ['division_id', '0'],
                'project_team' => ['division_id', '0'],
                'project_team_division' => ['division_id', 'NULL'],
                'treeto' => ['division_id', '0'],
            ];

            foreach ($references as $table => [$column, $emptyValue]) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_' . $table))
                    ->set($db->quoteName($column) . ' = ' . $emptyValue)
                    ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);
                if ($table === 'match') {
                    // Matches belong to a project through their matchday.
                    $rounds = $db->createQuery()
                        ->select($db->quoteName('id'))
                        ->from($db->quoteName('#__sportsmanagement_round'))
                        ->where($db->quoteName('project_id') . ' = :projectId');
                    $query->where($db->quoteName('round_id') . ' IN (' . $rounds . ')');
                } else {
                    $query->where($db->quoteName('project_id') . ' = :projectId');
                }
                $query->bind(':projectId', $projectId, ParameterType::INTEGER);
                if (!$db->setQuery($query)->execute()) {
                    throw new \RuntimeException('Division unassignment failed.');
                }
            }

            // Do not change any other project even if inconsistent historic
            // records happen to point to one of the selected divisions.
            foreach ($references as $table => [$column, $emptyValue]) {
                $query = $db->createQuery()
                    ->select('1')
                    ->from($db->quoteName('#__sportsmanagement_' . $table))
                    ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);
                $db->setQuery($query, 0, 1);
                if ($db->loadResult()) {
                    throw new \RuntimeException('Division reference outside the project.');
                }
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $error) {
            if ($started) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Retain the original error.
                }
            }
            $this->setError(Text::_('COM_SPORTSMANAGEMENT_DIVISION_UNASSIGN_FAILED'));
            return false;
        }
    }

    /**
     * Load the division edit form and media settings.
     *
     * @param array $data data argument.
     * @param mixed $loadData loadData argument.
     * @return mixed
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        if (!$form) {
            return false;
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $mediaTool = trim((string) $params->get('cfg_which_media_tool', 'media')) ?: 'media';
        $directory = ($mediaTool === 'media' ? 'local-0:/' : '') . 'com_sportsmanagement/database/divisions';

        $form->setFieldAttribute('picture', 'default', (string) $params->get('ph_icon', ''));
        $form->setFieldAttribute('picture', 'directory', $directory);
        $form->setFieldAttribute('picture', 'type', $mediaTool);

        return $form;
    }

    /**
     * Read a division's parent project using the model's selected connection.
     *
     * Uses a parameter-bound native Joomla query and rejects missing or
     * malformed project records. Does not change project or division data.
     * Keeping this lookup inside the model ensures the edit form and
     * associated project metadata use the same database.
     *
     * @param int $projectId Positive project identifier.
     * @return object|null Matching project record, or null when absent.
     */
    public function getProjectForDivision(int $projectId): ?object
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :divisionProjectId')
            ->bind(':divisionProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $project = $db->loadObject();

        return is_object($project) && (string) ($project->id ?? '') === (string) $projectId
            ? $project : null;
    }

    /**
     * Transfer selected divisions to the requested project.
     * @return mixed
     */
    public function divisiontoproject()
    {
        $app = $this->administratorApplication();
        $identity = $app->getIdentity();

        if ($identity === null || !$identity->authorise('core.create', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $post = $app->getInput()->post->getArray();
        $divisionIds = array_values(array_unique(array_filter(array_map('intval', (array) ($post['cid'] ?? [])))));
        $projectId = (int) ($post['pid'] ?? 0);

        if (!$divisionIds || $projectId <= 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('p.*')
            ->from($db->quoteName('#__sportsmanagement_project', 'p'))
            ->where($db->quoteName('p.id') . ' = :sourceProjectId')
            ->bind(':sourceProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);
        $sourceProject = $db->loadObject();

        if (!$sourceProject) {
            return '';
        }

        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        foreach ($divisionIds as $divisionId) {
            $transactionStarted = false;

            try {
                $query = $db->createQuery()
                    ->select($db->quoteName('dv.name'))
                    ->from($db->quoteName('#__sportsmanagement_division', 'dv'))
                    ->where($db->quoteName('dv.project_id') . ' = :divisionSourceProjectId')
                    ->where($db->quoteName('dv.id') . ' = :divisionId')
                    ->bind(':divisionSourceProjectId', $projectId, ParameterType::INTEGER)
                    ->bind(':divisionId', $divisionId, ParameterType::INTEGER);
                $db->setQuery($query);
                $divisionName = (string) $db->loadResult();

                if ($divisionName === '') {
                    continue;
                }

                $db->transactionStart();
                $transactionStarted = true;

                $newProject = clone $sourceProject;
                $newProject->id = 0;
                $newProject->name = trim((string) $sourceProject->name . ' ' . $divisionName);
                $newProject->project_type = 'SIMPLE_LEAGUE';
                $newProject->alias = OutputFilter::stringURLSafe($newProject->name);
                $newProject->published = 1;
                $newProject->checked_out = 0;
                $newProject->checked_out_time = $db->getNullDate();
                $newProject->modified = $modified;
                $newProject->modified_by = (int) $identity->id;

                $db->insertObject('#__sportsmanagement_project', $newProject, 'id');
                $newProjectId = (int) ($newProject->id ?? 0);

                if ($newProjectId <= 0) {
                    $newProjectId = (int) $db->insertid();
                }

                if ($newProjectId <= 0) {
                    throw new \RuntimeException('The new project ID could not be determined.');
                }

                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_division'))
                    ->set($db->quoteName('project_id') . ' = :newDivisionProjectId')
                    ->where($db->quoteName('id') . ' = :updateDivisionId')
                    ->where($db->quoteName('project_id') . ' = :oldDivisionProjectId')
                    ->bind(':newDivisionProjectId', $newProjectId, ParameterType::INTEGER)
                    ->bind(':updateDivisionId', $divisionId, ParameterType::INTEGER)
                    ->bind(':oldDivisionProjectId', $projectId, ParameterType::INTEGER);
                $db->setQuery($query)->execute();

                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_project_team'))
                    ->set($db->quoteName('project_id') . ' = :newTeamProjectId')
                    ->where($db->quoteName('division_id') . ' = :teamDivisionId')
                    ->where($db->quoteName('project_id') . ' = :oldTeamProjectId')
                    ->bind(':newTeamProjectId', $newProjectId, ParameterType::INTEGER)
                    ->bind(':teamDivisionId', $divisionId, ParameterType::INTEGER)
                    ->bind(':oldTeamProjectId', $projectId, ParameterType::INTEGER);
                $db->setQuery($query)->execute();

                $db->transactionCommit();
                $transactionStarted = false;
            } catch (\Throwable $e) {
                if ($transactionStarted) {
                    try {
                        $db->transactionRollback();
                    } catch (\Throwable) {
                        // Preserve the original conversion error.
                    }
                }

                \Joomla\CMS\Log\Log::add(
                    'SportsManagement division-to-project conversion failed: ' . $e->getMessage(),
                    \Joomla\CMS\Log\Log::ERROR,
                    'com_sportsmanagement'
                );
                $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            }
        }

        return '';
    }

    /**
     * Create the requested number of division entries in the project.
     * @return mixed
     */
    public function massadd()
    {
        $app = $this->administratorApplication();
        $identity = $app->getIdentity();

        if ($identity === null || !$identity->authorise('core.create', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $input = $app->getInput();
        $post = $input->post->getArray();
        $projectId = (int) $app->getUserState(
            'com_sportsmanagement.pid',
            $input->getInt('pid', 0)
        );
        $count = max(0, (int) ($post['add_division_count'] ?? 0));

        if ($count === 0 || $projectId <= 0) {
            return '';
        }

        $nextOrdering = $this->getMaxDivision($projectId) + 1;
        $created = 0;
        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        for ($i = 0; $i < $count; $i++, $nextOrdering++) {
            $table = $this->getTable();
            $table->project_id = $projectId;
            $table->ordering = $nextOrdering;
            $table->name = Text::sprintf(
                'COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_CTRL_DIVISION_NAME',
                $nextOrdering
            );
            $table->alias = OutputFilter::stringURLSafe($table->name);
            $table->modified = $modified;
            $table->modified_by = (int) $identity->id;

            try {
                if (!$table->check() || !$table->store()) {
                    throw new \RuntimeException($table->getError());
                }

                $created++;
            } catch (\Throwable $e) {
                \Joomla\CMS\Log\Log::add(
                    'SportsManagement division mass-add failed: ' . $e->getMessage(),
                    \Joomla\CMS\Log\Log::ERROR,
                    'com_sportsmanagement'
                );
                $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');

                return Text::_('COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_CTRL_ERROR_ADD');
            }
        }

        return Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_CTRL_ROUNDS_ADDED', $created);
    }

    /**
     * Read the maximum division ordering value in a project.
     *
     * @param mixed $project_id project_id argument.
     * @return int
     */
    public function getMaxDivision($project_id)
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COALESCE(MAX(' . $db->quoteName('ordering') . '), 0)')
            ->from($db->quoteName('#__sportsmanagement_division'))
            ->where($db->quoteName('project_id') . ' = :maxDivisionProjectId')
            ->bind(':maxDivisionProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * Count distinct teams appearing in division matches.
     *
     * @param int $division_id division_id argument.
     * @return int
     */
    public function count_teams_division($division_id = 0)
    {
        $divisionId = (int) $division_id;

        if ($divisionId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $teamIds = [];

        foreach (['projectteam1_id', 'projectteam2_id'] as $field) {
            $query = $db->createQuery()
                ->select($db->quoteName($field))
                ->from($db->quoteName('#__sportsmanagement_match'))
                ->where($db->quoteName('division_id') . ' = :matchDivisionId')
                ->where($db->quoteName($field) . ' > 0')
                ->bind(':matchDivisionId', $divisionId, ParameterType::INTEGER)
                ->group($db->quoteName($field));
            $db->setQuery($query);

            foreach ($db->loadColumn() ?: [] as $id) {
                $teamIds[(int) $id] = true;
            }
        }

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('division_id') . ' = :projectTeamDivisionId')
            ->bind(':projectTeamDivisionId', $divisionId, ParameterType::INTEGER);
        $db->setQuery($query);

        foreach ($db->loadColumn() ?: [] as $id) {
            $teamIds[(int) $id] = true;
        }

        return count($teamIds);
    }

    /**
     * Save selected divisions from the administrator quick edit form.
     * @return mixed
     */
    public function saveshort()
    {
        $app = $this->administratorApplication();
        $identity = $app->getIdentity();

        if ($identity === null || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $input = $app->getInput();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $input->post->get('cid', [], 'array')))));
        $post = $input->post->getArray();

        if (!$ids) {
            return Text::_('COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_SAVE_NO_SELECT');
        }

        $modified = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');

        foreach ($ids as $id) {
            $table = $this->getTable();

            if (!$table->load($id)) {
                return false;
            }

            $table->name = (string) ($post['name' . $id] ?? $table->name);
            $table->alias = OutputFilter::stringURLSafe($table->name);
            $table->modified = $modified;
            $table->modified_by = (int) $identity->id;

            if (!$table->check() || !$table->store()) {
                $this->setError($table->getError());
                return false;
            }
        }

        return Text::_('COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_SAVE');
    }

    /**
     * Prepare project and extended fields before division saving.
     *
     * @param array $data data argument.
     * @return array
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $app = $this->administratorApplication();
        $input = $app->getInput();
        $post = $input->post->getArray();

        if (empty($data['id'])) {
            $data['project_id'] = (int) $app->getUserState(
                'com_sportsmanagement.pid',
                $input->getInt('pid', 0)
            );
        }

        if (isset($post['extended']) && is_array($post['extended'])) {
            $registry = new Registry();
            $registry->loadArray($post['extended']);
            $data['rankingparams'] = (string) $registry;
        }

        if (!empty($data['picture'])) {
            $data['picture'] = MediaHelper::getCleanMediaFieldValue((string) $data['picture']);
        }

        return parent::prepareSportsManagementData($data);
    }
}
