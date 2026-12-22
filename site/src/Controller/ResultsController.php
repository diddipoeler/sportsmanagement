<?php
/**
 * Joomla 5/6 frontend controller for SportsManagement results actions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsEditModel;
use Diddipoeler\Component\SportsManagement\Site\Model\EditmatchModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

/** Joomla 5/6 frontend controller for results actions. */
final class ResultsController extends BaseController
{
    /**
     * Persist referee assignments submitted from the results editor.
     * Validates the POST token, match/project identifiers and the caller's match-level
     * permissions before delegating the update to the native edit-match model.
     * Redirects back to the original results layout with a translated outcome.
     * @return void
     */
    public function saveReferees(): void
    {
        $this->assertPostToken();

        $input = $this->input;
        $post = $input->post->getArray();
        $layout = is_string($post['layout'] ?? null)
            ? $post['layout'] : $input->getCmd('layout', 'form');
        $redirect = $this->buildResultsRedirect($post, $layout);
        $matchId = self::validatedId($post['id'] ?? null);
        $projectId = self::validatedId($post['project_id'] ?? $post['p'] ?? null);
        $databaseSelector = $this->validatedDatabaseMode($post);

        if ($matchId === null || $projectId === null || $databaseSelector === null) {
            $this->setRedirect($redirect, Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            return;
        }

        $accessModel = $this->resultsAccessModel($databaseSelector, $projectId);
        if (!$accessModel->canEditMatches([$matchId])) {
            $this->setRedirect($redirect, Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            return;
        }

        // Reuse the namespaced Joomla 5/6 match editor: it validates referee
        // positions and persists assignments through the shared write service.
        $model = $this->getModel('Editmatch');
        if (!$model instanceof EditmatchModel) {
            throw new \RuntimeException('EditmatchModel is unavailable.', 500);
        }

        $model->setDatabaseSelector($databaseSelector);
        $post['id'] = $matchId;
        $post['project_id'] = $projectId;
        $saved = $model->updateReferees($post);

        $this->setRedirect(
            $redirect,
            Text::_($saved
                ? 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED_MR_REFEREES'
                : 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED_MR_REFEREES_ERROR'),
            $saved ? 'message' : 'error'
        );
    }

    /**
     * Render the requested results view through Joomla's base MVC controller.
     * Preserves Joomla's cache and URL-parameter arguments for existing callers.
     * @param bool $cachable Whether Joomla may cache the response.
     * @param array $urlparams URL parameters accepted for cacheable responses.
     * @return mixed The result returned by the base controller.
     */
    public function display($cachable = false, $urlparams = [])
    {
        return parent::display($cachable, $urlparams);
    }

    /**
     * Save inline result changes for the selected matches.
     * Rejects malformed or oversized checkbox selections, validates CSRF and
     * project-specific edit rights, and resolves the native results write
     * model through Joomla's MVC factory. The expected model is type-checked
     * before use, avoiding a PHP 8 null-method call and ensuring database and
     * other Joomla services are injected consistently. Always redirects to
     * the results view and reports failures through Joomla.
     * @return void
     */
    public function saveshort(): void
    {
        $this->assertPostToken();

        $app = $this->app;
        $input = $this->input;
        $post = $input->post->getArray();
        $layout = is_string($post['layout'] ?? null)
            ? $post['layout'] : $input->getCmd('layout', 'form');
        $selection = $input->post->get('cid', [], 'array');
        $matchIds = is_array($selection) ? self::validMatchIds($selection) : [];
        $databaseSelector = $this->validatedDatabaseMode($post);
        $projectId = self::validatedId($post['p'] ?? $input->getInt('p', 0));

        if ($matchIds === [] || $projectId === null || $databaseSelector === null) {
            $app->enqueueMessage(Text::_('JLIB_HTML_PLEASE_MAKE_A_SELECTION_FROM_THE_LIST'), 'notice');
            $this->setRedirect($this->buildResultsRedirect($post, $layout));
            return;
        }

        $accessModel = $this->resultsAccessModel($databaseSelector, $projectId);

        if (!$accessModel->canEditMatches($matchIds)) {
            $app->enqueueMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
            $this->setRedirect($this->buildResultsRedirect($post, $layout));
            return;
        }

        $editModel = $this->getModel('ResultsEdit');

        if (!$editModel instanceof ResultsEditModel) {
            throw new \RuntimeException('ResultsEditModel is unavailable.', 500);
        }

        $editModel->setDatabaseSelector($databaseSelector);

        if (!$editModel->saveShort($post, $matchIds)) {
            $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
        }

        $this->setRedirect($this->buildResultsRedirect($post, $layout));
    }

    /**
     * Validate the explicit POST mode, or a raw request fallback when absent.
     * @param array $post Submitted fields, before route sanitisation.
     * @return int|null Supported database mode, or null to reject the write.
     */
    private function validatedDatabaseMode(array $post): ?int
    {
        $raw = array_key_exists('cfg_which_database', $post)
            ? $post['cfg_which_database']
            : $this->input->get('cfg_which_database', 0, 'raw');

        return SiteModelFactory::validateDatabaseMode($raw);
    }

    /**
     * Reject malformed numeric IDs instead of converting strings such as
     * "12junk" or arrays to an unrelated positive ID during a write request.
     */
    private static function validatedId(mixed $value, bool $allowZero = false): ?int
    {
        $minimum = $allowZero ? 0 : 1;

        if (is_int($value)) {
            return $value >= $minimum ? $value : null;
        }

        if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]*)$/D', $value)) {
            return null;
        }

        $validated = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $minimum],
        ]);

        return $validated === false ? null : $validated;
    }

    /**
     * Validate and deduplicate a posted list of match identifiers.
     * Reject the complete selection when it contains malformed values or more
     * than 500 entries, avoiding accidental writes to unrelated matches.
     * @param array $selection Raw checkbox values submitted by the editor.
     * @return array<int> Unique validated positive match IDs, or an empty list.
     */
    private static function validMatchIds(array $selection): array
    {
        // Reject oversized selections rather than building unbounded IN
        // clauses or silently writing only a subset of selected matches.
        if (count($selection) > 500) {
            return [];
        }

        $ids = [];

        foreach ($selection as $value) {
            if (!is_int($value) && (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value))) {
                return [];
            }

            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id === false) {
                return [];
            }

            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /**
     * Prepare the native access model for a specific project and database.
     * Resolve the Joomla 5/6 model through the MVC factory, verify its type,
     * and configure both selectors so permission checks use the same project
     * and database scope as writes without manually instantiating models.
     * @param int $databaseSelector Selected SportsManagement database.
     * @param int $projectId Project whose matches are being edited.
     * @return ResultsAccessModel Configured access checker.
     */
    private function resultsAccessModel(int $databaseSelector, int $projectId): ResultsAccessModel
    {
        $accessModel = $this->getModel('ResultsAccess');

        if (!$accessModel instanceof ResultsAccessModel) {
            throw new \RuntimeException('ResultsAccessModel is unavailable.', 500);
        }

        $accessModel->setDatabaseSelector($databaseSelector);
        $accessModel->setProjectId($projectId);

        return $accessModel;
    }

    /**
     * Require a valid Joomla POST CSRF token before modifying match data.
     * Throws a forbidden response when the submitted request is not authenticated
     * by a session token rather than attempting the requested mutation.
     * @return void
     * @throws \RuntimeException When the CSRF token is missing or invalid.
     */
    private function assertPostToken(): void
    {
        if (!Session::checkToken('post')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
    }

    /**
     * Generate a safe route back to the frontend results view.
     * Only forwards scalar filter and selection values from the request and
     * accepts only bounded alphanumeric Joomla layout identifiers (plus
     * underscores and hyphens), falling back to the form layout when a value
     * could be interpreted as a path or contains control characters.
     * @param array $post Submitted request fields used as route options.
     * @param string $layout Results layout to display after the action.
     * @return string Joomla-routed results URL.
     */
    private function buildResultsRedirect(array $post, string $layout): string
    {
        // A layout is a template identifier, not a URL or filesystem path.
        // Keep legitimate Joomla custom layout names, but reject traversal,
        // control characters and unexpectedly large client-supplied values.
        if ($layout === '' || strlen($layout) > 64
            || preg_match('/^[A-Za-z0-9_-]+$/D', $layout) !== 1) {
            $layout = 'form';
        }

        $databaseSelector = $this->validatedDatabaseMode($post);

        // Only forward scalar route values, never raw POST arrays/objects.
        foreach (['s', 'p', 'r', 'division', 'mode', 'order'] as $key) {
            if (!is_string($post[$key] ?? null) && !is_int($post[$key] ?? null)) {
                $post[$key] = '';
            }
        }

        return SiteRouteHelper::view('results', [
            'cfg_which_database' => $databaseSelector === null ? '' : (string) $databaseSelector,
            's' => (string) ($post['s'] ?? ''),
            'p' => (string) ($post['p'] ?? ''),
            'r' => (string) ($post['r'] ?? ''),
            'division' => (string) ($post['division'] ?? ''),
            'mode' => (string) ($post['mode'] ?? ''),
            'order' => (string) ($post['order'] ?? ''),
            'layout' => $layout,
        ]);
    }
}
