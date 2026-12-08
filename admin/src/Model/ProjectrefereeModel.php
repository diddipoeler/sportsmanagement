<?php
/**
 * Joomla 5/6 administrator form model for project referees.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectrefereeTable;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 administrator form model for project referees.
 */
final class ProjectrefereeModel extends SportsManagementAdminModel
{
    /**
     * Resolve the Joomla project-referee table used by administrator forms.
     * @param string $type Requested table name.
     * @param string $prefix Legacy Joomla table prefix.
     * @param array $config Additional table factory options.
     * @return mixed Native ProjectrefereeTable or parent table result.
     */
    public function getTable($type = 'ProjectReferee', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'ProjectReferee') === 0) {
            $table = new ProjectrefereeTable($this->getDatabase(), true);
            if (method_exists($this, 'shouldUseExceptions') && $this->shouldUseExceptions()) {
                $table->setUseExceptions(true);
            }
            return $table;
        }

        return parent::getTable($type, $prefix, $config);
    }

    /**
     * Save referee position assignments from the compact administrator form.
     * Normalises selected referee relation IDs and updates audit fields
     * within a database transaction, rolling back any unsuccessful update.
     * @param array $pks Selected relation identifiers, or POST selection.
     * @param array $post Submitted position values, or current POST data.
     * @return bool Whether the update was committed.
     */
    public function saveshort(array $pks = [], array $post = [])
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.edit', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $app = $this->administratorApplication();
        $input = $app->getInput();

        if (!$pks) {
            $pks = $input->post->get('cid', [], 'array');
        }

        $pks = $this->normaliseIds($pks);

        if (!$pks) {
            return false;
        }

        if (!$post) {
            $post = $input->post->getArray();
        }

        $db = $this->getDatabase();
        $modified = (new Date('now', new \DateTimeZone('UTC')))->toSql();
        $userId = (int) $identity->id;
        $transactionStarted = false;

        try {
            $db->transactionStart();
            $transactionStarted = true;

            foreach ($pks as $id) {
                $record = (object) [
                    'id' => $id,
                    'project_position_id' => (int) ($post['project_position_id' . $id] ?? 0),
                    'modified' => $modified,
                    'modified_by' => $userId,
                ];
                $db->updateObject('#__sportsmanagement_project_referee', $record, 'id', true);
            }

            $db->transactionCommit();

            return true;
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original database error.
                }
            }

            \Joomla\CMS\Log\Log::add(
                'SportsManagement project-referee save failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $message = Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            $this->setError($message);
            $app->enqueueMessage($message, 'error');

            return false;
        }
    }

    /**
     * Remove project referee relations and dependent match assignments.
     * Deletes dependent match-referee entries and parent rows in one
     * database transaction, rolling back on failure.
     * @param array $pks Selected project-referee identifiers.
     * @return bool Whether deletion succeeded.
     */
    public function delete(&$pks)
    {
        $identity = $this->administratorApplication()->getIdentity();

        if ($identity === null || !$identity->authorise('core.delete', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = $this->normaliseIds((array) $pks);

        if (!$ids) {
            return true;
        }

        $db = $this->getDatabase();
        $transactionStarted = false;

        try {
            $db->transactionStart();
            $transactionStarted = true;

            $query = $db->createQuery()
                ->delete($db->quoteName('#__sportsmanagement_match_referee'))
                ->whereIn($db->quoteName('project_referee_id'), $ids, ParameterType::INTEGER);
            $db->setQuery($query)->execute();

            $pks = $ids;

            if (!parent::delete($pks)) {
                throw new \RuntimeException((string) $this->getError());
            }

            $db->transactionCommit();

            return true;
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable) {
                    // Preserve the original delete error.
                }
            }

            \Joomla\CMS\Log\Log::add(
                'SportsManagement project-referee delete failed: ' . $e->getMessage(),
                \Joomla\CMS\Log\Log::ERROR,
                'com_sportsmanagement'
            );
            $message = Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            $this->setError($message);
            $this->administratorApplication()->enqueueMessage($message, 'error');

            return false;
        }
    }

    /**
     * Accept only bounded positive project-referee identifiers.
     * Rejects malformed and overflowing strings rather than converting
     * them via permissive integer casts, and removes duplicates.
     * @param array $ids Submitted record identifiers.
     * @return array<int> Up to 500 unique positive IDs.
     */
    private function normaliseIds(array $ids): array
    {
        $valid = [];

        foreach (array_slice($ids, 0, 500) as $rawId) {
            if (!is_int($rawId) && !is_string($rawId)) {
                continue;
            }

            $rawId = trim((string) $rawId);

            if (strlen($rawId) > 20 || preg_match('/^[0-9]+$/D', $rawId) !== 1) {
                continue;
            }

            $digits = ltrim($rawId, '0');
            $id = $digits !== ''
                ? filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;

            if ($id !== false) {
                $valid[$id] = $id;
            }
        }

        return array_values($valid);
    }

    /**
     * Load the referee's season-person record and associated project on the selected database.
     * @param int $relationId Existing project referee assignment identifier.
     * @return object|null Person and project context, or null for a missing assignment.
     */
    public function getEditorContext(int $relationId): ?object
    {
        if ($relationId <= 0) {
            return null;
        }
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select(['p.firstname', 'p.lastname', 'sp.persontype', 'sp.season_id',
                'pr.project_id', 'pr.person_id AS season_person_id'])
            ->from($db->quoteName('#__sportsmanagement_project_referee', 'pr'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'sp') . ' ON sp.id = pr.person_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON p.id = sp.person_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'project') . ' ON project.id = pr.project_id')
            ->where('pr.id = :relationId')
            ->bind(':relationId', $relationId, ParameterType::INTEGER);
        return $db->setQuery($query, 0, 1)->loadObject() ?: null;
    }
}
