<?php
/**
 * Joomla 5/6 frontend controller for match editing actions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchGolfSetupService;
use Diddipoeler\Component\SportsManagement\Site\Model\EditmatchModel;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** Joomla 5/6 frontend controller for match editing actions. */
final class EditmatchController extends FormController
{
    /**
     * Explicitly create missing numbered Golf/Billard singles for an authorised fixture.
     * The POST token and fixture ACL are verified before the shared native service
     * resolves teams and participants from the same database. No GET or submitted
     * player IDs can trigger or determine the insert.
     * @return void
     */
    public function preparegolfbillardmatches(): void
    {
        if ($this->input->getMethod() !== 'POST' || !$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
        $post = $this->input->post->getArray();
        $projectId = self::positiveInputId($post['project_id'] ?? 0);
        $matchId = self::positiveInputId($post['match_id'] ?? 0);
        $mode = SiteModelFactory::validateDatabaseMode($post['cfg_which_database'] ?? null);
        if ($projectId <= 0 || $matchId <= 0 || $mode === null) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
        }

        $database = $this->assertMatchWriteAccess($post, $matchId);
        $target = 'index.php?option=com_sportsmanagement&view=editmatch&layout=edit&tmpl=component'
            . '&p=' . $projectId . '&matchid=' . $matchId . '&cfg_which_database=' . $mode;

        try {
            $count = (new IndividualMatchGolfSetupService($database))->ensureProjectSingles(
                $projectId, $matchId, (int) $this->app->getIdentity()->id, $this->nowSql()
            );
            $this->setRedirect($target, Text::sprintf('COM_SPORTSMANAGEMENT_GOLF_SINGLE_SETUP_RESULT', $count));
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::ERROR, 'jsmerror');
            $this->setRedirect($target, Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
        }
    }

    /**
     * Save short-form individual match edits through the shared write handler.
     *
     * Delegates to saveIndividualShort(), which checks Joomla's POST token and project-scoped match editing permission.
     *
     * @return void
     */
    public function applyshortsinglematch(): void
    {
        $this->saveIndividualShort();
    }

    /**
     * Persist short-form individual match changes from a legacy toolbar task.
     *
     * Uses the same secured individual-match write path as the Apply task.
     *
     * @return void
     */
    public function saveshortsinglematch(): void
    {
        $this->saveIndividualShort();
    }

    /**
     * Preserve the historical individual-match delete task without deleting data.
     *
     * The compatibility action redirects to the previous editing page; it does not remove a match record.
     *
     * @return void
     */
    public function deletesinglematch(): void
    {
        $this->setRedirect($this->returnUrl(), Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED'));
    }

    /**
     * Save the submitted match statistics for an authorised fixture.
     *
     * Checks the POST token and match-specific permissions before calling the native edit-match model.
     *
     * @return void
     */
    public function savestats(): void
    {
        [$post, $database] = $this->authorizedPost('match_id', 'id');
        $saved = $this->editMatchModel($database)->savestats($post);
        $message = Text::_($saved
            ? 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_UPDATE_STATS'
            : 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_UPDATE_STATS');

        $this->setRedirect($this->editorUrl($post, 'editstats'), $message, $saved ? 'message' : 'error');
    }

    /**
     * Save the match details editor (tasks editmatch.apply and editmatch.save).
     *
     * The form posts plain field names, not jform, and needs the fixture context for the permission check. Only the
     * fields of this form are written, so every other match column stays untouched.
     *
     * @param mixed $key Unused legacy record identifier.
     * @param mixed $urlVar Unused legacy URL variable.
     * @return bool Whether the match was saved.
     */
    public function save($key = null, $urlVar = null)
    {
        [$post, $database] = $this->authorizedPost('id');

        $fields = [
            'cancel', 'cancel_reason', 'playground_id', 'overtime', 'count_result', 'alt_decision', 'team_won',
            'team1_result_decision', 'team2_result_decision', 'decision_info',
        ];
        $data = [
            'id' => $post['match_id'],
            'modified' => $this->nowSql(),
            'modified_by' => (int) $this->app->getIdentity()->id,
        ];

        // Fields that were not submitted (disabled inputs) keep their stored value.
        foreach (array_intersect_key($post, array_flip($fields)) as $name => $value) {
            $data[$name] = $value;
        }

        if (($data['overtime'] ?? null) === '') {
            $data['overtime'] = 0;
        }

        $saved = $this->editMatchModel($database)->saveDetails($data);
        $close = $saved && $this->getTask() === 'save';

        $this->setRedirect(
            $close ? 'index.php?option=com_sportsmanagement&view=close&tmpl=component' : $this->editorUrl($post, 'default'),
            $saved
                ? sprintf(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVED'), $post['match_id'])
                : Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            $saved ? 'message' : 'error'
        );

        return $saved;
    }

    /**
     * Close the frontend match editor without storing any changes.
     *
     * Redirects the legacy modal to Joomla's close view.
     *
     * @param mixed $key Unused legacy record identifier.
     * @return bool True after configuring the close-view redirect.
     */
    public function cancel($key = null)
    {
        $this->setRedirect('index.php?option=com_sportsmanagement&view=close&tmpl=component', 'cancel');
        return true;
    }

    /**
     * Save referee assignments on an authorised match.
     *
     * Checks the Joomla POST token and fixture permissions before calling the match model.
     *
     * @return void
     */
    public function saveReferees(): void
    {
        [$post, $database] = $this->authorizedPost('id');
        $saved = $this->editMatchModel($database)->updateReferees($post);
        $message = Text::_($saved
            ? 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED_MR_REFEREES'
            : 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED_MR_REFEREES_ERROR');

        $this->setRedirect($this->editorUrl($post, 'editreferees'), $message, $saved ? 'message' : 'error');
    }

    /**
     * Persist billiards match roster assignments.
     *
     * Requires a valid POST token and project-scoped match edit permission; reports the model's result.
     *
     * @return void
     */
    public function saverosterbillard(): void
    {
        [$post, $database] = $this->authorizedPost('id');
        $saved = $this->editMatchModel($database)->updateRosterBillard($post);
        $message = $saved
            ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED')
            : Text::_('JERROR_AN_ERROR_HAS_OCCURRED');

        $this->setRedirect($this->editorUrl($post, 'editlineup'), $message, $saved ? 'message' : 'error');
    }

    /**
     * Save player and staff rosters for the selected match.
     *
     * Checks the session token and permissions, then saves player and staff rosters in one transaction.
     *
     * @return void
     */
    public function saveroster(): void
    {
        [$post, $database] = $this->authorizedPost('id');
        $saved = $this->editMatchModel($database)->saveLineup($post);

        $this->setRedirect(
            $this->editorUrl($post, 'editlineup'),
            $saved ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED') : Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            $saved ? 'message' : 'error'
        );
    }

    /**
     * Save abbreviated match fields from the frontend form.
     *
     * Validates the match target and editor rights, prepares modification metadata and delegates persistence to EditmatchModel.
     *
     * @return void
     */
    public function saveshort(): void
    {
        [$post, $database] = $this->authorizedPost('matchid');
        $app = $this->app;
        $matchId = $post['match_id'];

        $data = [
            'id' => $matchId,
            'team1_bonus' => $this->nullIfEmpty($post['team1_bonus'] ?? null),
            'team2_bonus' => $this->nullIfEmpty($post['team2_bonus'] ?? null),
            'team1_legs' => $this->nullIfEmpty($post['team1_legs'] ?? null),
            'team2_legs' => $this->nullIfEmpty($post['team2_legs'] ?? null),
            'modified' => $this->nowSql(),
            'modified_by' => (int) $app->getIdentity()->id,
            'cancel' => $post['cancel'] ?? 0,
            'cancel_reason' => $post['cancel_reason'] ?? '',
            'playground_id' => $post['playground_id'] ?? null,
            'overtime' => ($post['overtime'] ?? '') === '' ? 0 : $post['overtime'],
            'count_result' => $post['count_result'] ?? 0,
            'alt_decision' => $post['alt_decision'] ?? 0,
            'team_won' => $post['team_won'] ?? 0,
            'preview' => $post['preview'] ?? '',
            'match_result_detail' => $post['match_result_detail'] ?? '',
            'show_report' => $post['show_report'] ?? 0,
            'summary' => $post['summary'] ?? '',
            'old_match_id' => $post['old_match_id'] ?? 0,
            'new_match_id' => $post['new_match_id'] ?? 0,
            'team1_result_decision' => $post['team1_result_decision'] ?? null,
            'team2_result_decision' => $post['team2_result_decision'] ?? null,
            'decision_info' => $post['decision_info'] ?? '',
        ];

        if (isset($post['extended']) && is_array($post['extended'])) {
            $registry = new Registry();
            $registry->loadArray($post['extended']);
            $data['extended'] = (string) $registry;
        }

        $saved = $this->editMatchModel($database)->updItem($data);
        $message = $saved
            ? sprintf(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVED'), $matchId)
            : Text::_('JERROR_AN_ERROR_HAS_OCCURRED');

        $this->setRedirect($this->editorUrl($post, 'edit'), $message, $saved ? 'message' : 'error');
    }

    /**
     * Resolve the expected Joomla frontend match-editing model.
     *
     * Checks the MVC factory result and binds the exact connection used
     * by the successful permission check before any edit operation.
     * @param DatabaseInterface $database Authorized database connection.
     * @return EditmatchModel
     */
    private function editMatchModel(DatabaseInterface $database): EditmatchModel
    {
        $model = $this->getModel('Editmatch');
        if (!$model instanceof EditmatchModel) {
            throw new \RuntimeException('EditmatchModel is unavailable.', 500);
        }

        $model->useAuthorizedDatabase($database);

        return $model;
    }

    /**
     * Write short individual-sport match data through the dedicated service.
     *
     * Checks the Joomla form token and fixture permissions, reuses the same
     * database selector for persistence and provides a generic failure response.
     *
     * @return void
     */
    private function saveIndividualShort(): void
    {
        [$post, $database] = $this->authorizedPost('match_id');
        $app = $this->app;
        $ids = $this->input->post->get('cid', [], 'raw');
        if (!is_array($ids) || count($ids) > 500) {
            throw new \InvalidArgumentException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
        }
        $target = $this->editorUrl($post, 'edit');

        try {
            $saved = $this->individualMatchWriteService($database)->saveShort(
                $post,
                $ids,
                (int) $app->getIdentity()->id,
                $this->nowSql()
            );
        } catch (\Throwable $e) {
            $saved = false;
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::ERROR, 'jsmerror');
        }

        $this->setRedirect(
            $target,
            $saved ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED') : Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            $saved ? 'message' : 'error'
        );
    }

    /**
     * Authorize a frontend match mutation and normalize its shared form context.
     * Enforces POST and a non-redirecting token check before resolving the
     * project and selected database. Every supported legacy match ID field
     * is set to the authorized fixture, not to an independently posted value.
     * @param string $matchField Action's primary fixture ID field.
     * @param string|null $fallbackField Optional historical fixture ID field.
     * @return array{0:array,1:DatabaseInterface} Canonical form and authorized database.
     */
    private function authorizedPost(string $matchField, ?string $fallbackField = null): array
    {
        $input = $this->input;
        if ($input->getMethod() !== 'POST' || !$this->checkToken('post', false)) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $post = $input->post->getArray();
        $matchId = self::positiveInputId($post[$matchField] ?? ($fallbackField !== null ? ($post[$fallbackField] ?? 0) : 0));
        $projectId = self::positiveInputId($post['project_id'] ?? $post['p'] ?? $input->get('p', 0, 'raw'));
        $mode = SiteModelFactory::validateDatabaseMode(
            array_key_exists('cfg_which_database', $post) ? $post['cfg_which_database'] : $input->get('cfg_which_database', 0, 'raw')
        );
        if ($projectId <= 0 || $matchId <= 0 || $mode === null) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
        }

        $post['project_id'] = $post['p'] = $projectId;
        $post['id'] = $post['match_id'] = $post['matchid'] = $matchId;
        $post['cfg_which_database'] = $mode;
        return [$post, $this->assertMatchWriteAccess($post, $matchId)];
    }

    /**
     * Return to the authorized native layout without depending on the Referer.
     * @param array $post Verified fixture and database context.
     * @param string $layout Native editor layout.
     * @return string Canonical component route.
     */
    private function editorUrl(array $post, string $layout): string
    {
        $target = 'index.php?option=com_sportsmanagement&view=editmatch&layout=' . $layout . '&tmpl=component'
            . '&p=' . $post['project_id'] . '&matchid=' . $post['match_id'] . '&cfg_which_database=' . $post['cfg_which_database'];
        if ($layout === 'editlineup') {
            $teamId = self::positiveInputId($post['team'] ?? 0);
            if ($teamId > 0) {
                $target .= '&team=' . $teamId;
            }
        }
        return $target;
    }

    /**
     * Check the project-scoped match edit permission for a submitted fixture.
     *
     * A valid POST token alone is insufficient: both match and project IDs
     * must be positive, and ResultsAccessModel must authorise the selected
     * database, project and match combination before any update is started.
     *
     * @param array<string,mixed> $post Submitted match-editing context.
     * @param int $matchId Positive identifier of the requested match.
     * @return DatabaseInterface Exact connection used by the access decision.
     * @throws \RuntimeException If the target is invalid or access is denied.
     */
    private function assertMatchWriteAccess(array $post, int $matchId): DatabaseInterface
    {
        $projectId = self::positiveInputId($post['project_id'] ?? $post['p'] ?? $this->input->get('p', 0, 'raw'));

        if ($matchId <= 0 || $projectId <= 0) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
        }

        $raw = array_key_exists('cfg_which_database', $post)
            ? $post['cfg_which_database']
            : $this->input->get('cfg_which_database', 0, 'raw');
        if (!in_array($raw, [0, 1], true)
            && (!is_string($raw) || strlen($raw) > 64 || preg_match('/^0*[01]$/D', $raw) !== 1)) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 400);
        }

        $selector = (int) $raw;

        $accessModel = SiteModelFactory::create($this->app, ResultsAccessModel::class, $selector);
        $accessModel->setProjectId($projectId);

        if (!$accessModel->canEditMatches([$matchId])) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $database = $accessModel->getSportsManagementDatabase();
        if ($selector === 1 && $database === $this->joomlaDatabase()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return $database;
    }

    /**
     * Create individual-sport persistence using the authorized connection.
     * No second resolver call may silently switch the write destination.
     * @param DatabaseInterface $database Connection verified by match ACL.
     * @return IndividualMatchWriteService Scoped persistence service.
     */
    private function individualMatchWriteService(DatabaseInterface $database): IndividualMatchWriteService
    {
        return new IndividualMatchWriteService($database);
    }

    /**
     * Obtain Joomla's registered DatabaseInterface instance.
     *
     * Uses the Joomla service container instead of deprecated global database access.
     *
     * @return DatabaseInterface
     */
    private function joomlaDatabase(): DatabaseInterface
    {
        /** @var DatabaseInterface $database */
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        return $database;
    }

    /**
     * Create the current UTC modification timestamp for database updates.
     *
     * Uses Joomla's native date API with an explicit UTC timezone.
     *
     * @return string
     */
    private function nowSql(): string
    {
        return (new Date('now', new \DateTimeZone('UTC')))->toSql();
    }

    /**
     * Convert an explicitly empty form field to a null database value.
     *
     * Preserves other scalar or structured values for subsequent model validation.
     *
     * @param mixed $value Submitted form field value.
     * @return mixed
     */
    private function nullIfEmpty(mixed $value): mixed
    {
        return $value === '' ? null : $value;
    }

    /**
     * Validate a positive decimal identifier from a submitted match form.
     *
     * Rejects arrays, booleans, negative values and integer overflows instead
     * of coercing malformed input to an unrelated match or project record.
     *
     * @param mixed $value Raw submitted identifier.
     * @return int Positive identifier, or zero when malformed.
     */
    private static function positiveInputId(mixed $value): int
    {
        $id = self::nonNegativeInputId($value);

        return $id > 0 ? $id : 0;
    }

    /**
     * Parse a nonnegative database selector without PHP 8 implicit casts.
     *
     * Supports nonnegative integer values and zero-padded decimal strings;
     * malformed or overflowing selectors return zero.
     *
     * @param mixed $value Raw form selector.
     * @return int Valid selector or zero when invalid.
     */
    private static function nonNegativeInputId(mixed $value): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^[0-9]+$/D', $value))) {
            return 0;
        }

        if (is_string($value)) {
            $digits = ltrim($value, '0');
            $value = $digits === '' ? '0' : $digits;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $number === false ? 0 : $number;
    }

    /**
     * Build a safe return destination after a frontend match edit.
     *
     * Rejects protocol-relative, malformed or cross-origin referrers, falling back to the edit-match component view.
     *
     * @return string
     */
    private function returnUrl(): string
    {
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $fallback = 'index.php?option=com_sportsmanagement&view=editmatch';

        // Redirect targets must not contain control characters, a browser-
        // normalized backslash or a protocol-relative external hostname.
        if ($referer === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $referer)
            || str_starts_with($referer, '//')) {
            return $fallback;
        }

        $parts = parse_url($referer);

        if ($parts === false) {
            return $fallback;
        }

        if (!isset($parts['scheme'])) {
            // Relative Joomla paths and queries are safe only without a host
            // or userinfo. A URL with a non-http scheme is never accepted.
            return isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                ? $fallback
                : $referer;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return $fallback;
        }

        $current = Uri::getInstance();

        return strcasecmp((string) $parts['host'], $current->getHost()) === 0
            ? $referer
            : $fallback;
    }
}
