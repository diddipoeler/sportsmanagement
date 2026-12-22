<?php
/**
 * Joomla 5/6 SportsManagement administrator controller.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminRequestService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchGolfSetupService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchSetupService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchViewService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/** Joomla 5/6 administrator controller for the individual-match list/editor. */
final class JlextindividualsportesController extends SportsManagementAdminController
{
    /**
     * Prepare missing individual games through a native, authorised POST action.
     * Resolve fixture ownership and sport settings on the selected database;
     * never accept posted round, team or player identifiers for setup.
     *
     * @return void
     */
    public function prepareindividualmatches(): void
    {
        $input = $this->app->getInput();
        if ($input->getMethod() !== 'POST') {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $this->assertWritePermission('core.create');

        $post = $input->post->getArray();
        $projectId = self::positiveContextId($post['project_id'] ?? null);
        $matchId = self::positiveContextId($post['match_id'] ?? null);
        $rawMode = $post['cfg_which_database'] ?? null;
        if ($projectId <= 0 || $matchId <= 0 || (!is_int($rawMode) && !is_string($rawMode))
            || strlen((string) $rawMode) > 64 || !preg_match('/^0*[01]$/D', (string) $rawMode)
            || (int) $rawMode !== LegacyModelDatabaseHelper::selector()) {
            throw new \InvalidArgumentException('Invalid individual match setup context.', 400);
        }

        $database = $this->database();
        if ((int) $rawMode === 1 && $database === Factory::getContainer()->get(DatabaseInterface::class)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $reader = new IndividualMatchViewService($database);
        $fixture = $reader->getFixture($projectId, $matchId);
        $project = $reader->getProject($projectId);
        if (!$fixture || !$project) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $url = 'index.php?option=com_sportsmanagement&view=jlextindividualsportes&tmpl=component'
            . '&pid=' . $projectId . '&id=' . $matchId . '&cfg_which_database=' . (int) $rawMode;
        try {
            if (($project->sports_type_name ?? '') === 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD') {
                (new IndividualMatchGolfSetupService($database))->ensureProjectSingles(
                    $projectId, $matchId, (int) $this->app->getIdentity()->id, gmdate('Y-m-d H:i:s')
                );
            } elseif (!(new IndividualMatchSetupService($database))->ensureProjectSlots($projectId, $matchId)) {
                throw new \RuntimeException('Unsupported individual match setup context.');
            }

            $this->setRedirect($url, Text::_('COM_SPORTSMANAGEMENT_INDIVIDUAL_SETUP_DONE'));
        } catch (\Throwable $e) {
            $this->setRedirect($url, $this->writeFailure($e), 'error');
        }
    }

    /**
     * Parse a positive project or fixture identifier without unsafe coercion.
     * @param mixed $value Raw POST value.
     * @return int Validated identifier or zero.
     */
    private static function positiveContextId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            return 0;
        }
        return (int) filter_var(ltrim((string) $value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    /**
     * Generate individual matches from the submitted pairing data after checking creation permission. Pass the active administrator identity and modification time to the service, then redirect to the modal close view with the generation result.
     * @return void
     */
    public function generatematchsingles(): void
    {
        $this->assertWritePermission('core.create');

        $app = $this->app;
        $post = $this->requestData();

        try {
            [$inserted, $failed] = $this->adminService()->generateSingles(
                $post,
                (int) $app->getIdentity()->id,
                Factory::getDate()->toSql()
            );
            $message = Text::sprintf('COM_SPORTSMANAGEMENT_INDIVIDUAL_GENERATED', $inserted, $failed);
            if ($failed > 0) {
                $this->setRedirect($this->editorUrl($post), $message, 'warning');
                return;
            }
        } catch (\Throwable $e) {
            $message = $this->writeFailure($e);
            $this->setRedirect($this->editorUrl($post), $message, 'error');
            return;
        }

        $this->setRedirect('index.php?option=com_sportsmanagement&view=close&tmpl=component', $message);
    }

    /**
     * Save the selected individual match fields and close the editor through the shared save handler.
     * @return void
     */
    public function saveshort(): void
    {
        $this->saveShortAndRedirect(true);
    }

    /**
     * Save the selected individual match fields while keeping the individual-match editor open.
     * @return void
     */
    public function applyshort(): void
    {
        $this->saveShortAndRedirect(false);
    }

    /**
     * Publish the selected individual matches through the shared state-change handler, which checks edit-state permission.
     * @return void
     */
    public function publish(): void
    {
        $this->setPublishState(1);
    }

    /**
     * Unpublish the selected individual matches through the shared state-change handler, which checks edit-state permission.
     * @return void
     */
    public function unpublish(): void
    {
        $this->setPublishState(0);
    }

    /**
     * Check deletion permission, validate the selected identifiers and delegate removal to the individual-match administrator service. Redirect back to the editor with the result.
     * @return void
     */
    public function delete(): void
    {
        $this->assertWritePermission('core.delete');

        $post = $this->requestData();
        $ids = $this->selectedIds();

        try {
            $saved = $this->adminService()->deleteSingles($ids, $post);
            $message = $saved
                ? Text::sprintf('COM_SPORTSMANAGEMENT_N_ITEMS_DELETED', count($ids))
                : Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            $type = $saved ? 'message' : 'error';
        } catch (\Throwable $e) {
            $message = $this->writeFailure($e);
            $type = 'error';
        }

        $this->setRedirect($this->editorUrl($post), $message, $type);
    }

    /**
     * Check edit permission and persist the submitted short-form fields for the selected individual matches using the active administrator identity. Redirect to the editor or close view according to the requested action.
     * @param bool $close Whether to close the editor after the save attempt.
     * @return void
     */
    private function saveShortAndRedirect(bool $close): void
    {
        $this->assertWritePermission('core.edit');

        $app = $this->app;
        $post = $this->requestData();

        try {
            $saved = $this->writeService()->saveShort(
                $post,
                $this->selectedIds(),
                (int) $app->getIdentity()->id,
                Factory::getDate()->toSql()
            );
            $message = $saved ? '' : Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            $type = $saved ? 'message' : 'error';
        } catch (\Throwable $e) {
            $message = $this->writeFailure($e);
            $type = 'error';
        }

        $this->setRedirect(
            $close && $type !== 'error' ? 'index.php?option=com_sportsmanagement&view=close&tmpl=component' : $this->editorUrl($post),
            $message,
            $type
        );
    }

    /**
     * Check edit-state permission and update the publication status of the selected individual matches. Return to the editor with a translated success or failure message.
     * @param int $state Requested publication state, one for published or zero for unpublished.
     * @return void
     */
    private function setPublishState(int $state): void
    {
        $this->assertWritePermission('core.edit.state');

        $post = $this->requestData();
        $ids = $this->selectedIds();

        try {
            $saved = $this->adminService()->setPublished($ids, $state, $post);
            $message = $saved
                ? Text::sprintf(
                    $state ? 'COM_SPORTSMANAGEMENT_N_ITEMS_PUBLISHED' : 'COM_SPORTSMANAGEMENT_N_ITEMS_UNPUBLISHED',
                    count($ids)
                )
                : Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            $type = $saved ? 'message' : 'error';
        } catch (\Throwable $e) {
            $message = $this->writeFailure($e);
            $type = 'error';
        }

        $this->setRedirect($this->editorUrl($post), $message, $type);
    }

    /**
     * Read the posted individual-match form with validated project, fixture and database context via the shared native service.
     * @return array Submitted data with canonical project, match and database context.
     */
    private function requestData(): array
    {
        return IndividualMatchAdminRequestService::read($this->app);
    }

    /**
     * Validate the posted individual-match selection, limiting its size to 500 entries. Retain unique positive integer identifiers and discard malformed, zero or overflowing values.
     * @return int[] Validated individual-match identifiers.
     * @throws \UnexpectedValueException If the selection is not an array or exceeds the size limit.
     */
    private function selectedIds(): array
    {
        $raw = $this->app->getInput()->post->get('cid', [], 'raw');

        if (!is_array($raw) || count($raw) > 500) {
            throw new \UnexpectedValueException('Invalid individual-match selection.', 400);
        }

        $ids = [];

        foreach ($raw as $candidate) {
            if (!is_string($candidate) && !is_int($candidate)) {
                continue;
            }

            $value = trim((string) $candidate);

            if (!preg_match('/^[0-9]+$/D', $value)) {
                continue;
            }

            $digits = ltrim($value, '0');

            if ($digits === '') {
                continue;
            }

            $id = filter_var($digits, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            if ($id !== false) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Construct the individual-match modal editor URL from the submitted round, match and home and away project-team identifiers.
     * @param array $post Individual-match form and navigation context.
     * @return string Component editor URL.
     */
    private function editorUrl(array $post): string
    {
        return IndividualMatchAdminRequestService::editorUrl($post);
    }

    /**
     * Create the individual-match administrator service with the effective database connection for generation, deletion and publication operations.
     * @return IndividualMatchAdminService Administrator write service.
     */
    private function adminService(): IndividualMatchAdminService
    {
        return new IndividualMatchAdminService($this->database());
    }

    /**
     * Create the individual-match write service with the effective database connection for short-form updates.
     * @return IndividualMatchWriteService Short-form persistence service.
     */
    private function writeService(): IndividualMatchWriteService
    {
        return new IndividualMatchWriteService($this->database());
    }

    /**
     * Resolve the administrator's configured SportsManagement database.
     *
     * Shares the native Joomla 5/6 database bridge with the singular
     * individual-match controller. Rejects malformed request or session
     * selectors before connection resolution and preserves the central
     * external database entitlement contract while refusing unsafe primary fallback.
     *
     * @return DatabaseInterface Effective database connection.
     * @throws \InvalidArgumentException For malformed database selectors.
     * @throws \RuntimeException When a required Joomla service is unavailable.
     */
    private function database(): DatabaseInterface
    {
        return IndividualMatchAdminRequestService::requireSelectedDatabase(LegacyModelDatabaseHelper::resolve());
    }

    /**
     * Report a failed individual-match write without disclosing internals.
     *
     * Logs the exception type to Joomla's component log and returns a
     * translated generic error for the administrator redirect. Raw driver
     * messages can contain SQL, filesystem paths or database credentials.
     *
     * @param \Throwable $error Failure raised by the database or write service.
     * @return string Translated generic failure message.
     */
    private function writeFailure(\Throwable $error): string
    {
        Log::add(__METHOD__ . ': individual match write failed (' . get_class($error) . ').', Log::ERROR, 'com_sportsmanagement');

        return Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
    }
}
