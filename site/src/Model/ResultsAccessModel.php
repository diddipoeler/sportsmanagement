<?php
/**
 * Native Joomla 5/6 access checks for frontend result editing.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Joomla 5/6 access checks for frontend result editing.
 */
final class ResultsAccessModel extends SportsManagementProjectModel
{
    /**
     * Initialise results permission checks in the Joomla model context.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }

    /**
     * Check edits against the exact connection already selected by the writer.
     * The connection is supplied by trusted server-side code, not request data.
     * @param DatabaseInterface $database Authorised writer connection.
     * @return void
     */
    public function useWriterDatabase(DatabaseInterface $database): void
    {
        $this->bindResolvedDatabase($database);
    }

    /**
     * Set the project used for match access checks.
     * @param int $projectId Selected project ID.
     * @return void
     */
    public function setProjectId(int $projectId): void
    {
        $this->projectId = max(0, $projectId);
    }

    /**
     * Check authenticated project-level result editing permissions.
     * @param int $editorGroup Optional editor group ID.
     * @return bool Whether result editing is allowed.
     */
    public function isAllowed(int $editorGroup = 0): bool
    {
        $user = $this->siteApplication()->getIdentity();
        if ($user === null || (int) $user->id <= 0) {
            return false;
        }

        $project = $this->getProject();
        if (!$project) {
            return false;
        }

        $hasAction = $user->authorise('results.saveshort', 'com_sportsmanagement');
        $isProjectAdmin = (int) $user->id === (int) ($project->admin ?? 0);
        $isProjectEditor = (int) $user->id === (int) ($project->editor ?? 0);

        if ($hasAction && ($isProjectAdmin || $isProjectEditor)) {
            return true;
        }

        if ($editorGroup > 0) {
            return in_array($editorGroup, array_map('intval', $user->getAuthorisedGroups()), true);
        }

        return false;
    }

    /**
     * Check whether a user administers the selected match.
     * @param int $matchId Match identifier.
     * @param int $userId Optional user identifier.
     * @return bool Whether match administration is granted.
     */
    public function isMatchAdmin(int $matchId, int $userId = 0): bool
    {
        if ($matchId <= 0) {
            return false;
        }

        if ($userId <= 0) {
            $userId = (int) ($this->siteApplication()->getIdentity()?->id ?? 0);
        }

        if ($userId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt1')
                . ' ON ' . $db->quoteName('m.projectteam1_id') . ' = ' . $db->quoteName('pt1.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt2')
                . ' ON ' . $db->quoteName('m.projectteam2_id') . ' = ' . $db->quoteName('pt2.id')
            )
            ->where($db->quoteName('m.id') . ' = :matchId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind([':homeAdminId', ':awayAdminId'], $userId, ParameterType::INTEGER);

        if ($this->projectId > 0) {
            // Match the admin and the project on the *same* team. Independent
            // OR checks could allow a foreign team's admin to edit a match
            // solely because the other team belongs to this project.
            $query->where(
                '((' . $db->quoteName('pt1.admin') . ' = :homeAdminId'
                . ' AND ' . $db->quoteName('pt1.project_id') . ' = :homeProjectId)'
                . ' OR (' . $db->quoteName('pt2.admin') . ' = :awayAdminId'
                . ' AND ' . $db->quoteName('pt2.project_id') . ' = :awayProjectId))'
            )->bind(
                [':homeProjectId', ':awayProjectId'],
                $this->projectId,
                ParameterType::INTEGER
            );
        } else {
            $query->where(
                '(' . $db->quoteName('pt1.admin') . ' = :homeAdminId'
                . ' OR ' . $db->quoteName('pt2.admin') . ' = :awayAdminId)'
            );
        }

        try {
            $db->setQuery($query);
            return (int) $db->loadResult() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Check whether a user may edit results for a project team.
     * @param int $userId Optional user identifier.
     * @return bool Whether team editing is granted.
     */
    public function isTeamEditor(int $userId = 0): bool
    {
        if ($this->projectId <= 0) {
            return false;
        }

        if ($userId <= 0) {
            $userId = (int) ($this->siteApplication()->getIdentity()?->id ?? 0);
        }

        if ($userId <= 0) {
            return false;
        }

        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('pt.admin'))
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_match', 'm')
                . ' ON (' . $db->quoteName('m.projectteam1_id') . ' = ' . $db->quoteName('pt.id')
                . ' OR ' . $db->quoteName('m.projectteam2_id') . ' = ' . $db->quoteName('pt.id') . ')'
            )
            ->where($db->quoteName('pt.project_id') . ' = :teamEditorProjectId')
            ->where($db->quoteName('pt.admin') . ' = :teamEditorUserId')
            ->bind(':teamEditorProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':teamEditorUserId', $userId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            return (int) $db->loadResult() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Match the legacy edit contract: project/editor-group access grants all
     * selected matches; otherwise each selected match must be administered by
     * the current user through one of its project teams.
     */
    public function canEditMatches(array $matchIds): bool
    {
        $validIds = [];

        foreach ($matchIds as $value) {
            // Fail the whole request closed rather than silently treating
            // "123suffix" or a nested array as a different match ID.
            if (!is_int($value) && (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value))) {
                return false;
            }

            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id === false) {
                return false;
            }

            $validIds[$id] = $id;
        }

        $matchIds = array_values($validIds);

        if (!$matchIds) {
            return false;
        }

        $project = $this->getProject();
        if (!$project) {
            return false;
        }

        // A project editor must never use a match ID from a different project.
        // Validate *all* selected matches, not just the editor's component ACL.
        if (!$this->allMatchesBelongToProject($matchIds)) {
            return false;
        }

        if ($this->isAllowed((int) ($project->editorgroup ?? 0))) {
            return true;
        }

        $userId = (int) ($this->siteApplication()->getIdentity()?->id ?? 0);
        foreach ($matchIds as $matchId) {
            if (!$this->isMatchAdmin($matchId, $userId)) {
                return false;
            }
        }

        return true;
    }
    /**
     * The selected matches must all be assigned to the requested project's rounds.
     * A single foreign or nonexistent match ID invalidates the entire edit request.
     */
    private function allMatchesBelongToProject(array $matchIds): bool
    {
        if ($this->projectId <= 0 || $matchIds === []) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(DISTINCT ' . $db->quoteName('m.id') . ')')
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->whereIn($db->quoteName('m.id'), $matchIds, ParameterType::INTEGER)
            ->where($db->quoteName('r.project_id') . ' = :selectedProjectId')
            ->bind(':selectedProjectId', $this->projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);

            return (int) $db->loadResult() === count($matchIds);
        } catch (Throwable) {
            return false;
        }
    }


}
