<?php
/**
 * Native Joomla 5/6 administrator form model for one project team.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\RemoteImageDownloadHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorModelFactory;
use Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectteamTable;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;
use Joomla\Database\DatabaseInterface;

/** Native Joomla 5/6 administrator form model for one project team. */
final class ProjectteamModel extends SportsManagementAdminModel
{
    /**
     * Load the project-team form with the configured club and league image tool.
     *
     * Keep each image in its existing directory. The custom selector uses
     * command-safe folder aliases and the dedicated project-team photo upload.
     * @param array<string,mixed> $data Submitted or existing project-team fields.
     * @param bool $loadData Whether Joomla should load the saved record.
     * @return mixed Joomla form instance or false when unavailable.
     */
    public function getForm($data = [], $loadData = true)
    {
        $form = parent::getForm($data, $loadData);

        if (!$form) {
            return false;
        }

        // An older installed form or a form-preparation extension may omit
        // this field. Register it in the real Joomla form so the submitted
        // URL is also accepted by Joomla's filtering and validation.
        if (!$form->getField('link_logo_big')) {
            $link = new \SimpleXMLElement(
                '<field name="link_logo_big" type="text" size="400" class="inputbox" '
                . 'label="COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAM_IMAGE_LINK" '
                . 'description="COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAM_LOGO_LINK_DESC" />'
            );

            if (!$form->setField($link, null, false, 'picturelogo')) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_LOAD_FORM'));

                return false;
            }
        }

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $mediaTool = $params->get('cfg_which_media_tool', 'media');
        $mediaTool = is_string($mediaTool) ? trim($mediaTool) : 'media';

        if (!in_array($mediaTool, ['media', 'imageselect'], true)) {
            $mediaTool = 'media';
        }

        $imageFolders = [
            'logo_big' => ['clubs_large', 'clubs/large'],
            'picture' => ['projectteams', 'projectteams'],
            'trikot_home' => ['clubkits_home', 'clubs/trikot_home'],
            'trikot_away' => ['clubkits_away', 'clubs/trikot_away'],
        ];

        foreach ($imageFolders as $fieldName => [$folderType, $folderPath]) {
            if ($form->getField($fieldName)) {
                $form->setFieldAttribute($fieldName, 'targetfolder', $folderType);
                $form->setFieldAttribute($fieldName, 'directory', 'images/com_sportsmanagement/database/' . $folderPath);
                $form->setFieldAttribute($fieldName, 'type', $mediaTool);
            }
        }

        return $form;
    }

    /**
     * Return the already resolved connection for project-team related reads.
     *
     * @return DatabaseInterface Active project-team database.
     */
    public function getProjectteamDatabase(): DatabaseInterface
    {
        return $this->getDatabase();
    }

    /**
     * Resolve the native project-team table.
     *
     * @param string $type type value.
     * @param string $prefix prefix value.
     * @param array $config config value.
     * @return mixed
     */
    public function getTable($type = 'Projectteam', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'Projectteam') === 0) {
            return new ProjectteamTable($this->getDatabase(), true);
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Assign team home grounds to matches of selected project teams.
     *
     * @param mixed $post post value.
     * @return bool
     */
    public function set_playground_match($post = null): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        $input = $this->administratorApplication()->getInput();
        $data = is_array($post) ? $post : $input->post->getArray();
        $ids = $this->normaliseIds($data['cid'] ?? $input->post->get('cid', [], 'array'));
        $db = $this->getDatabase();

        foreach ($ids as $projectTeamId) {
            $seasonTeamId = $this->projectTeamSeasonId($projectTeamId);
            $playgroundId = $this->getProjectTeamPlayground($seasonTeamId);

            if ($playgroundId <= 0) {
                continue;
            }

            $query = $db->createQuery()
                ->update($db->quoteName('#__sportsmanagement_match'))
                ->set($db->quoteName('playground_id') . ' = :matchPlaygroundId')
                ->bind(':matchPlaygroundId', $playgroundId, ParameterType::INTEGER)
                ->where($db->quoteName('projectteam1_id') . ' = :homeProjectTeamId')
                ->bind(':homeProjectTeamId', $projectTeamId, ParameterType::INTEGER);

            if (!$this->execute($query)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Find the default playground for a season-team membership.
     *
     * @param int $team_id team_id value.
     * @return int
     */
    public function getProjectTeamPlayground($team_id = 0): int
    {
        $seasonTeamId = (int) $team_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('c.standard_playground'))
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->where($db->quoteName('st.id') . ' = :playgroundSeasonTeamId')
            ->bind(':playgroundSeasonTeamId', $seasonTeamId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);

            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return 0;
        }
    }

    /**
     * Store the default playground of each selected project team.
     *
     * @param mixed $post post value.
     * @return bool
     */
    public function set_playground($post = null): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        $input = $this->administratorApplication()->getInput();
        $data = is_array($post) ? $post : $input->post->getArray();
        $ids = $this->normaliseIds($data['cid'] ?? $input->post->get('cid', [], 'array'));
        $db = $this->getDatabase();

        foreach ($ids as $projectTeamId) {
            $playgroundId = $this->getProjectTeamPlayground($this->projectTeamSeasonId($projectTeamId));

            if ($playgroundId <= 0) {
                continue;
            }

            $record = (object) ['id' => $projectTeamId, 'standard_playground' => $playgroundId];

            try {
                if (!$db->updateObject('#__sportsmanagement_project_team', $record, 'id')) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());

                return false;
            }
        }

        return true;
    }

    /**
     * Save quick-edit project-team assignments and division points.
     * Preflight all submitted club and team identifiers against persisted
     * project memberships before any write, rejecting unrelated records.
     * Validates destination project seasons and rolls back all quick-edit
     * writes when a project-team, club, team or division update fails.
     * @return bool
     */
    public function saveshort(): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        $app = $this->administratorApplication();
        $input = $app->getInput();
        $post = $input->post->getArray();
        $ids = $this->assignmentIds($post['cid'] ?? []);
        if ($ids === null) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }
        $db = $this->getDatabase();
        $projects = $this->assignmentIds([$post['pid'] ?? null]);
        $targets = $this->assignmentIds([$post['all_project_id'] ?? ($projects[0] ?? null)]);
        if ($projects === null || $targets === null) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }
        $projectId = $projects[0];
        $targetProjectId = $targets[0];
        $date = (new Date('now', new \DateTimeZone('UTC')))->toSql();
        $identity = $app->getIdentity();

        if ($identity === null || (int) $identity->id <= 0) {
            $this->setError('An authenticated administrator is required to update project teams.');

            return false;
        }

        $userId = (int) $identity->id;
        $associationId = $this->projectAssociation($projectId);
        $divisionPoints = is_array($post['division_points'] ?? null) ? $post['division_points'] : [];
        $transactionStarted = false;

        // Validate every submitted owner before the first write.
        $owners = [];
        try {
            $db->transactionStart();
            $transactionStarted = true;
            foreach ($ids as $id) {
                $query = $db->createQuery()
                    ->select([$db->quoteName('st.team_id'), $db->quoteName('t.club_id'), $db->quoteName('st.season_id')])
                    ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                        . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't')
                        . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
                    ->where($db->quoteName('pt.id') . ' = :quickProjectTeamId')
                    ->where($db->quoteName('pt.project_id') . ' = :quickProjectId')
                    ->bind(':quickProjectTeamId', $id, ParameterType::INTEGER)
                    ->bind(':quickProjectId', $projectId, ParameterType::INTEGER);
                $db->setQuery($query);
                $owner = $db->loadObject();
                if (!is_object($owner)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
                $destination = $this->assignmentIds([
                    $projectId !== $targetProjectId ? $targetProjectId : ($post['new_project_id' . $id] ?? $projectId)
                ]);
                if ($destination === null) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
                $destinationId = $destination[0];
                $query = $db->createQuery()
                    ->select($db->quoteName('season_id'))
                    ->from($db->quoteName('#__sportsmanagement_project'))
                    ->where($db->quoteName('id') . ' = :quickDestinationId')
                    ->bind(':quickDestinationId', $destinationId, ParameterType::INTEGER);
                $db->setQuery($query);
                $destinationSeason = (int) $db->loadResult();
                if ($destinationSeason <= 0 || $destinationSeason !== (int) ($owner->season_id ?? 0)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }

                $owners[$id] = ['project_id' => $destinationId];
                foreach (['team_id', 'club_id'] as $field) {
                    $raw = $post[$field . $id] ?? 0;
                    if (in_array($raw, [0, '0', ''], true)) {
                        $owners[$id][$field] = 0;
                        continue;
                    }
                    $selected = $this->assignmentIds([$raw]);
                    if ($selected === null || $selected[0] !== (int) ($owner->{$field} ?? 0)) {
                        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                    }
                    $owners[$id][$field] = $selected[0];
                }
            }

            foreach ($ids as $id) {
                $record = (object) [
                    'id' => $id,
                    'division_id' => (int) ($post['division_id' . $id] ?? 0),
                    'start_points' => (string) ($post['start_points' . $id] ?? '0'),
                    'penalty_points' => (string) ($post['penalty_points' . $id] ?? '0'),
                    'is_in_score' => (int) ($post['is_in_score' . $id] ?? 0),
                    'use_finally' => (int) ($post['use_finally' . $id] ?? 0),
                    'finaltablerank' => (int) ($post['finaltablerank' . $id] ?? 0),
                    'champion' => (int) ($post['champion' . $id] ?? 0),
                    'points_finally' => (string) ($post['points_finally' . $id] ?? '0'),
                    'neg_points_finally' => (string) ($post['neg_points_finally' . $id] ?? '0'),
                    'matches_finally' => (int) ($post['matches_finally' . $id] ?? 0),
                    'won_finally' => (int) ($post['won_finally' . $id] ?? 0),
                    'draws_finally' => (int) ($post['draws_finally' . $id] ?? 0),
                    'lost_finally' => (int) ($post['lost_finally' . $id] ?? 0),
                    'homegoals_finally' => (int) ($post['homegoals_finally' . $id] ?? 0),
                    'guestgoals_finally' => (int) ($post['guestgoals_finally' . $id] ?? 0),
                    'diffgoals_finally' => (int) ($post['diffgoals_finally' . $id] ?? 0),
                    'modified' => $date,
                    'modified_by' => $userId,
                ];

                $record->project_id = $owners[$id]['project_id'];

                if (!$db->updateObject('#__sportsmanagement_project_team', $record, 'id')) {
                        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                    }

                $clubId = $owners[$id]['club_id'];

                if ($clubId > 0) {
                    $club = (object) [
                        'id' => $clubId,
                        'location' => trim((string) ($post['location' . $id] ?? '')),
                        'name' => trim((string) ($post['clubname' . $id] ?? '')),
                        'zipcode' => trim((string) ($post['zipcode' . $id] ?? '')),
                        'address' => trim((string) ($post['address' . $id] ?? '')),
                        'founded_year' => trim((string) ($post['founded_year' . $id] ?? '')),
                        'unique_id' => trim((string) ($post['unique_id' . $id] ?? '')),
                        'modified' => $date,
                        'modified_by' => $userId,
                    ];

                    if ($associationId > 0 && !$this->clubHasAssociation($clubId)) {
                        $club->associations = $associationId;
                    }

                    if (!$db->updateObject('#__sportsmanagement_club', $club, 'id')) {
                            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                        }
                }

                $teamId = $owners[$id]['team_id'];

                if ($teamId > 0) {
                    $teamUpdate = (object) [
                        'id' => $teamId,
                        'name' => trim((string) ($post['teamname' . $id] ?? '')),
                        'modified' => $date,
                        'modified_by' => $userId,
                    ];

                    if (!$db->updateObject('#__sportsmanagement_team', $teamUpdate, 'id')) {
                            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                        }
                }

                foreach ((array) ($divisionPoints[$id] ?? []) as $divisionId => $values) {
                    if (!$this->updateDivisionPoints($id, (int) $divisionId, (array) $values)) {
                        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                    }
                }
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $error) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original quick-edit failure.
                }
            }

            $this->setError($error->getMessage());
            return false;
        }
    }

    /**
     * Set the season association of selected project-team members.
     * @return bool
     */
    public function setseasonid(): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        $input = $this->administratorApplication()->getInput();
        $ids = $this->normaliseIds($input->post->get('cid', [], 'array'));
        $seasonId = $input->post->getInt('season_id');
        $db = $this->getDatabase();

        foreach ($ids as $projectTeamId) {
            $seasonTeamId = $this->projectTeamSeasonId($projectTeamId);

            if ($seasonTeamId <= 0) {
                continue;
            }

            $seasonTeamUpdate = (object) [
                'id' => $seasonTeamId,
                'season_id' => $seasonId,
            ];

            try {
                if (!$db->updateObject('#__sportsmanagement_season_team_id', $seasonTeamUpdate, 'id')) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());

                return false;
            }
        }

        return true;
    }

    /**
     * Set whether selected project teams appear in the standings.
     *
     * @param int $setzer setzer value.
     * @return bool
     */
    public function setusetable($setzer = 0): bool
    {
        return $this->updateSelectedProjectTeams('is_in_score', (int) $setzer);
    }

    /**
     * Set whether selected teams use final table points.
     *
     * @param int $setzer setzer value.
     * @return bool
     */
    public function setusetablepoints($setzer = 0): bool
    {
        return $this->updateSelectedProjectTeams('use_finally', (int) $setzer);
    }

    /**
     * Assign the selected project teams' matches to divisions.
     * @return bool
     */
    public function matchgroups(): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        $input = $this->administratorApplication()->getInput();
        $post = $input->post->getArray();
        $ids = $this->normaliseIds($post['cid'] ?? []);
        $db = $this->getDatabase();

        foreach ($ids as $projectTeamId) {
            $divisionId = (int) ($post['division_id' . $projectTeamId] ?? 0);

            foreach (['projectteam1_id', 'projectteam2_id'] as $field) {
                $query = $db->createQuery()
                    ->update($db->quoteName('#__sportsmanagement_match'))
                    ->set($db->quoteName('division_id') . ' = :matchDivisionId')
                    ->bind(':matchDivisionId', $divisionId, ParameterType::INTEGER)
                    ->where($db->quoteName($field) . ' = :matchProjectTeamId')
                    ->bind(':matchProjectTeamId', $projectTeamId, ParameterType::INTEGER);

                if (!$this->execute($query)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Synchronise selected season-team assignments for an existing project.
     * Validates the project's season and all selected membership IDs before
     * inserting relations. Removals and their dependent match cleanup share
     * the same transaction, so an unsuccessful operation rolls back inserts.
     *
     * @param array|null $post Submitted assignment data or null to read POST.
     * @return bool Whether all assignment changes succeeded.
     */
    public function storeAssign($post = null): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        if ($post !== null && !is_array($post)) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }

        $data = $post ?? $this->administratorApplication()->getInput()->post->getArray();
        $projectIds = $this->normaliseIds([$data['project_id'] ?? null]);
        $assignedSeasonTeamIds = $this->assignmentIds($data['project_teamslist'] ?? []);
        $deleteTeamIds = $this->assignmentIds($data['teamslist'] ?? []);

        if (count($projectIds) !== 1 || $assignedSeasonTeamIds === null || $deleteTeamIds === null) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            return false;
        }

        $projectId = $projectIds[0];
        $db = $this->getDatabase();
        $transactionStarted = false;

        try {
            $db->transactionStart();
            $transactionStarted = true;
            $query = $db->createQuery()
                ->select($db->quoteName('season_id'))
                ->from($db->quoteName('#__sportsmanagement_project'))
                ->where($db->quoteName('id') . ' = :assignmentProjectId')
                ->bind(':assignmentProjectId', $projectId, ParameterType::INTEGER);
            $db->setQuery($query);
            $seasonId = (int) $db->loadResult();

            if ($seasonId <= 0) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            if ($assignedSeasonTeamIds) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_season_team_id'))
                    ->where($db->quoteName('season_id') . ' = :assignmentSeasonId')
                    ->bind(':assignmentSeasonId', $seasonId, ParameterType::INTEGER)
                    ->whereIn($db->quoteName('id'), $assignedSeasonTeamIds, ParameterType::INTEGER);
                $db->setQuery($query);
                $eligible = $this->assignmentIds($db->loadColumn());

                if ($eligible === null || array_diff($assignedSeasonTeamIds, $eligible)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            }

            $deleteProjectTeamIds = [];
            if ($deleteTeamIds) {
                $query = $db->createQuery()
                    ->select($db->quoteName('pt.id'))
                    ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                        . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                    )
                    ->where($db->quoteName('pt.project_id') . ' = :assignProjectId')
                    ->bind(':assignProjectId', $projectId, ParameterType::INTEGER)
                    ->whereIn($db->quoteName('st.team_id'), $deleteTeamIds, ParameterType::INTEGER);
                $db->setQuery($query);
                $deleteProjectTeamIds = $this->assignmentIds($db->loadColumn());

                if ($deleteProjectTeamIds === null) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            }

            foreach ($assignedSeasonTeamIds as $seasonTeamId) {
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__sportsmanagement_project_team'))
                    ->where($db->quoteName('team_id') . ' = :assignSeasonTeamId')
                    ->bind(':assignSeasonTeamId', $seasonTeamId, ParameterType::INTEGER)
                    ->where($db->quoteName('project_id') . ' = :assignExistingProjectId')
                    ->bind(':assignExistingProjectId', $projectId, ParameterType::INTEGER);
                $db->setQuery($query);
                $count = $db->loadResult();

                if (!is_numeric($count)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }

                $databaseWriteRecord1 = (object) ['project_id' => $projectId, 'team_id' => $seasonTeamId];
                if ((int) $count === 0 && !$db->insertObject('#__sportsmanagement_project_team', $databaseWriteRecord1)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            }

            if ($deleteProjectTeamIds && !$this->delete($deleteProjectTeamIds, false)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            $db->transactionCommit();
            return true;
        } catch (\Throwable $error) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original assignment error.
                }
            }

            $this->setError($error->getMessage());
            return false;
        }
    }

    /**
     * Validate a complete assignment selection without silently dropping IDs.
     * An explicit empty array is valid. Reject malformed or overflowing values
     * and retain only unique positive integer identifiers.
     *
     * @param mixed $values Submitted or database-returned identifiers.
     * @return array<int>|null Valid selection or null on malformed input.
     */
    private function assignmentIds(mixed $values): ?array
    {
        if (!is_array($values)) {
            return null;
        }

        $ids = [];
        foreach ($values as $value) {
            $normalised = $this->normaliseIds([$value]);
            if (count($normalised) !== 1) {
                return null;
            }
            $ids[$normalised[0]] = $normalised[0];
        }

        return array_values($ids);
    }

    /**
     * Delete project teams and their dependent match assignments atomically.
     * Checks every selected project team and match using the native Joomla
     * deletion permission before removing any records. Uses MatchModel to
     * clean dependent match data, within the outer database transaction.
     *
     * @param mixed $pks Selected project-team identifiers by reference.
     * @param bool $manageTransaction Whether to own the transaction or use the caller's active transaction.
     * @return bool Whether all selected records were deleted.
     */
    public function delete(&$pks, bool $manageTransaction = true)
    {
        $ids = $this->normaliseIds($pks);

        if (!$ids) {
            return true;
        }

        $db = $this->getDatabase();
        $transactionStarted = false;

        try {
            if ($manageTransaction) {
                $db->transactionStart();
                $transactionStarted = true;
            }
            $table = $this->getTable();

            foreach ($ids as $id) {
                if (!$table->load($id) || !$this->canDelete($table)) {
                    throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'));
                }
            }

            // Collect both home and away matches without deleting any data yet.
            $matchIds = [];
            foreach (['projectteam1_id', 'projectteam2_id'] as $field) {
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_match'))
                    ->whereIn($db->quoteName($field), $ids, ParameterType::INTEGER);
                $db->setQuery($query);
                $rows = $db->loadColumn();
                if (!is_array($rows)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
                $matchIds = array_merge($matchIds, $rows);
            }

            $matchIds = $this->normaliseIds($matchIds);
            if ($matchIds) {
                $model = AdministratorModelFactory::createFromFactory($this->getMVCFactory(), MatchModel::class, $db);
                if (!$model->delete($matchIds, false)) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            }

            if (!parent::delete($ids)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            if ($transactionStarted) {
                $db->transactionCommit();
            }
            return true;
        } catch (\Throwable $error) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original deletion failure.
                }
            }

            $this->setError($error->getMessage());
            return false;
        }
    }

    /**
     * Read details for a selected season team.
     *
     * @param int $team_id team_id value.
     * @return mixed
     */
    public function getProjectTeam($team_id = 0)
    {
        $teamId = (int) $team_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('t') . '.*')
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->where($db->quoteName('st.team_id') . ' = :projectTeamLookupId')
            ->bind(':projectTeamLookupId', $teamId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);

            return $db->loadObject() ?: false;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return false;
        }
    }

    /**
     * Update an allowlisted boolean standings field for selected teams.
     *
     * @param string $field field value.
     * @param int $value value value.
     * @return bool
     */
    private function updateSelectedProjectTeams(string $field, int $value): bool
    {
        if (!$this->canEditProjectTeams()) {
            return false;
        }

        if (!in_array($field, ['is_in_score', 'use_finally'], true)) {
            return false;
        }

        $ids = $this->normaliseIds($this->administratorApplication()->getInput()->post->get('cid', [], 'array'));
        $db = $this->getDatabase();

        foreach ($ids as $id) {
            $projectTeamUpdate = (object) ['id' => $id, $field => $value];

            try {
                if (!$db->updateObject('#__sportsmanagement_project_team', $projectTeamUpdate, 'id')) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
            } catch (\Throwable $e) {
                $this->setError($e->getMessage());

                return false;
            }
        }

        return true;
    }

    /**
     * Update permitted division standings points for a selected team.
     *
     * @param int $projectTeamId projectTeamId value.
     * @param int $divisionId divisionId value.
     * @param array $values values value.
     * @return bool
     */
    private function updateDivisionPoints(int $projectTeamId, int $divisionId, array $values): bool
    {
        $allowed = [
            'start_points', 'matches_finally', 'points_finally', 'neg_points_finally',
            'penalty_points', 'won_finally', 'draws_finally', 'lost_finally',
            'homegoals_finally', 'guestgoals_finally', 'diffgoals_finally',
        ];
        $db = $this->getDatabase();
        $fields = [];
        $boundValues = [];

        foreach ($values as $field => $value) {
            $field = trim((string) $field, "'\"");

            if (!in_array($field, $allowed, true)) {
                continue;
            }

            $fields[] = $field;
            $boundValues[] = (string) $value;
        }

        if (!$fields || $projectTeamId <= 0 || $divisionId <= 0) {
            return true;
        }

        $query = $db->createQuery();
        $placeholders = $query->bindArray($boundValues, ParameterType::STRING);
        $sets = [];

        foreach ($fields as $index => $field) {
            $sets[] = $db->quoteName($field) . ' = ' . $placeholders[$index];
        }

        $query->update($db->quoteName('#__sportsmanagement_project_team_division'))
            ->set($sets)
            ->where($db->quoteName('team_id') . ' = :divisionPointTeamId')
            ->bind(':divisionPointTeamId', $projectTeamId, ParameterType::INTEGER)
            ->where($db->quoteName('division_id') . ' = :divisionPointDivisionId')
            ->bind(':divisionPointDivisionId', $divisionId, ParameterType::INTEGER);

        return $this->execute($query);
    }

    /** @var array{projectTeamId:int,seasonTeamId:int,path:string}|null Pending seasonal crest update. */
    private ?array $pendingLogoImport = null;

    /**
     * Import optional image URLs using the same bounded downloader as clubs.
     * Only the persisted project-team membership may receive a seasonal crest;
     * a team photograph belongs to the project-team record itself.
     *
     * @param array $data Submitted project-team form values.
     * @return array Prepared project-team values.
     * @throws \RuntimeException If the import or membership validation fails.
     */
    protected function prepareSportsManagementData(array $data): array
    {
        $this->pendingLogoImport = null;
        $data = parent::prepareSportsManagementData($data);
        $urls = [];

        foreach (['link_logo_big' => 'logo_big', 'link_teampicture_big' => 'picture'] as $field => $target) {
            $value = $data[$field] ?? '';
            unset($data[$field]);

            if (!is_string($value)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            if (trim($value) !== '') {
                $urls[$target] = trim($value);
            }
        }

        if (!$urls) {
            return $data;
        }

        // Do not fetch any external URL before checking permissions and the
        // persisted owner. Read-only form values are not trusted as IDs.
        $ids = $this->assignmentIds([$data['id'] ?? null]);

        if (!$this->canEditProjectTeams() || $ids === null) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
        }

        $id = $ids[0];
        $table = $this->getTable();

        if (!$table->load($id)) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
        }

        foreach (['team_id', 'project_id'] as $field) {
            $owner = $this->assignmentIds([$table->{$field} ?? null]);
            if ($owner === null || (array_key_exists($field, $data)
                    && $this->assignmentIds([$data[$field]]) !== $owner)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }
        }

        $seasonTeamId = (int) $table->team_id;
        foreach ($urls as $target => $url) {
            $path = $this->downloadProjectteamImage($url, $target);

            if ($target === 'logo_big') {
                $this->pendingLogoImport = [
                    'projectTeamId' => $id,
                    'seasonTeamId' => $seasonTeamId,
                    'path' => $path,
                ];
            } else {
                $data['picture'] = $path;
            }
        }

        return $data;
    }

    /**
     * Download a public validated raster image to a unique local filename.
     *
     * @param string $url Remote HTTP(S) image URL.
     * @param string $target Internal field identifier for the destination.
     * @return string Relative component media path.
     * @throws \RuntimeException If the image cannot be retrieved or stored.
     */
    private function downloadProjectteamImage(string $url, string $target): string
    {
        $directory = $target === 'logo_big' ? 'clubs/large/' : 'projectteams/';
        $maxBytes = min(10240, max(
            1,
            (int) ComponentHelper::getParams('com_sportsmanagement')->get('image_max_size', 120)
        )) * 1024;
        $helper = new RemoteImageDownloadHelper();
        $body = $helper->downloadBytes($url, $maxBytes);
        $info = $body === null ? false : @getimagesizefromstring($body);
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        $extension = $extensions[$info[2] ?? 0] ?? null;

        if ($body !== null && $extension !== null) {
            // The fixed prefix and random suffix keep even the 128-character
            // project-team picture column safe and never overwrite shared media.
            $path = 'images/com_sportsmanagement/database/' . $directory
                . 'projectteam-' . bin2hex(random_bytes(12)) . '.' . $extension;

            if ($helper->storeNewImage(JPATH_ROOT . '/' . $path, $body)) {
                return $path;
            }
        }

        $this->administratorApplication()->enqueueMessage(
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTTEAM_IMAGE_IMPORT_FAILED'), 'warning'
        );
        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
    }

    /**
     * Store the imported crest on the season-team row the editor displays.
     *
     * @param int $id Saved project-team identifier.
     * @return void
     * @throws \RuntimeException If the membership changed or update failed.
     */
    private function saveImportedLogo(int $id): void
    {
        $pending = $this->pendingLogoImport;
        $this->pendingLogoImport = null;

        if ($pending === null) {
            return;
        }

        if ($id !== $pending['projectTeamId']
            || $this->projectTeamSeasonId($id) !== $pending['seasonTeamId']) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
        }

        $record = (object) [
            'id' => $pending['seasonTeamId'],
            'logo_big' => $pending['path'],
        ];

        if (!$this->getDatabase()->updateObject('#__sportsmanagement_season_team_id', $record, 'id')) {
            throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
        }
    }

    /**
     * Persist training controls submitted by the project-team editor.
     * Resolves the owning team through the saved project-team relation,
     * rather than trusting a submitted team identifier. Delegates writes
     * to the native Team model on the selected component connection.
     *
     * @param array $data Saved project-team form values.
     * @param int $id Persisted project-team identifier.
     * @param bool $isNew Whether the project-team row was inserted.
     * @return void
     * @throws \RuntimeException If the training operation cannot be completed.
     */
    protected function afterSportsManagementSave(array $data, int $id, bool $isNew): void
    {
        $post = $this->administratorApplication()->getInput()->post->getArray();

        if (!empty($post['delete']) || !empty($post['tdids']) || !empty($post['add_trainingData'])) {
            if ($id <= 0) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            $db = $this->getDatabase();
            $query = $db->createQuery()
                ->select($db->quoteName('st.team_id'))
                ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                ->where($db->quoteName('pt.id') . ' = :trainingProjectTeamId')
                ->bind(':trainingProjectTeamId', $id, ParameterType::INTEGER);
            $db->setQuery($query);
            $teamId = (int) $db->loadResult();

            if ($teamId <= 0) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }

            $model = AdministratorModelFactory::createFromFactory($this->getMVCFactory(), TeamModel::class, $db);
            if (!empty($post['delete'])) {
                if (!is_array($post['delete'])) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
                $deleteIds = $this->assignmentIds($post['delete']);
                if ($deleteIds === null) {
                    throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                }
                foreach ($deleteIds as $trainingId) {
                    if (!$model->DeleteTrainigData($trainingId, $teamId)) {
                        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                    }
                }
            }
            if (!empty($post['tdids']) && !$model->UpdateTrainigData($post, $teamId)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }
            if (!empty($post['add_trainingData']) && !$model->addNewTrainigData($teamId)) {
                throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
            }
        }

        $this->saveImportedLogo($id);
        parent::afterSportsManagementSave($data, $id, $isNew);
    }

    /**
     * Find the season-team link for a selected project team.
     *
     * @param int $projectTeamId projectTeamId value.
     * @return int
     */
    private function projectTeamSeasonId(int $projectTeamId): int
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('team_id'))
            ->from($db->quoteName('#__sportsmanagement_project_team'))
            ->where($db->quoteName('id') . ' = :seasonLookupProjectTeamId')
            ->bind(':seasonLookupProjectTeamId', $projectTeamId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);

            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return 0;
        }
    }

    /**
     * Resolve the current project's league association.
     *
     * @param int $projectId projectId value.
     * @return int
     */
    private function projectAssociation(int $projectId): int
    {
        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('l.associations'))
            ->from($db->quoteName('#__sportsmanagement_league', 'l'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.league_id') . ' = ' . $db->quoteName('l.id')
            )
            ->where($db->quoteName('p.id') . ' = :associationProjectId')
            ->bind(':associationProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);

            return (int) $db->loadResult();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Check whether the club has configured association values.
     *
     * @param int $clubId clubId value.
     * @return bool
     */
    private function clubHasAssociation(int $clubId): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('associations'))
            ->from($db->quoteName('#__sportsmanagement_club'))
            ->where($db->quoteName('id') . ' = :associationClubId')
            ->bind(':associationClubId', $clubId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);

            return (int) $db->loadResult() > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Execute a database statement and report a failure.
     *
     * @param mixed $query query value.
     * @return bool
     */
    private function execute($query): bool
    {
        $db = $this->getDatabase();

        try {
            $db->setQuery($query);
            if (!$db->execute()) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'));
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return false;
        }
    }

    /**
     * Require an authenticated administrator with component edit permission.
     * Protects direct model write calls as well as controller-driven requests.
     * @return bool Whether the current identity may edit project teams.
     */
    private function canEditProjectTeams(): bool
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || (int) $identity->id <= 0
            || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));
            return false;
        }

        return true;
    }

    /** Reject non-decimal, negative or overflowing project-team record IDs. */
    private function normaliseIds($ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $valid = [];
        $max = (string) PHP_INT_MAX;

        foreach ($ids as $value) {
            if (!is_string($value) && !is_int($value)) {
                continue;
            }

            $raw = trim((string) $value);

            if ($raw === '' || !ctype_digit($raw)) {
                continue;
            }

            $digits = ltrim($raw, '0');
            $digits = $digits === '' ? '0' : $digits;

            if ($digits === '0'
                || strlen($digits) > strlen($max)
                || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
                continue;
            }

            $id = (int) $digits;
            $valid[$id] = $id;
        }

        return array_values($valid);
    }
}
