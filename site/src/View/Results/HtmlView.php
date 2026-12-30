<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Results view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Results;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ResultsLegacyHtmlCompatibility;
use Diddipoeler\Component\SportsManagement\Site\Helper\ResultsLegacyProjectCompatibility;
use Diddipoeler\Component\SportsManagement\Site\Helper\ResultsLegacyViewCompatibility;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsModel;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsViewDataModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
use Diddipoeler\Component\SportsManagement\Site\Service\LegacyPresentationLoader;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/** Native Joomla 5/6 display and compact edit view for results pages. */
final class HtmlView extends SportsManagementHtmlView
{
    public $state = null;
    public ?object $project = null;
    public ?object $division = null;
    public array $overallconfig = [];
    public array $config = [];
    public array $matches = [];
    public array $teams = [];
    public array $favteams = [];
    public array $projectevents = [];
    public array $eventsByMatch = [];
    public array $substitutionsByMatch = [];
    public array $refereesByMatch = [];
    public array $rounds = [];
    public array $roundsoption = [];
    public array $lists = [];
    public $pagination = null;
    public $rssfeeditems = null;
    public bool $showediticon = false;
    public bool $isAllowed = false;
    public bool $commentsEnabled = false;
    public int $roundid = 0;
    public string $roundcode = '';
    public int $cfg_which_database = 0;
    public int $season_id = 0;
    public int $modalheight = 600;
    public int $modalwidth = 900;
    public string $view = 'results';
    public string $divclasscontainer = 'container-fluid';
    public string $divclassrow = 'row';

    /**
     * Initialise the results view and register legacy template adapters.
     * Bootstraps compatibility facades for historical results layouts and
     * adds the shared global template directory to the Joomla view.
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        ResultsLegacyHtmlCompatibility::register();
        ResultsLegacyViewCompatibility::register();
        ResultsLegacyProjectCompatibility::register();
        $this->registerLegacyRuntimeFacades();
        // The parent already supplies shared layouts. Restore the native view
        // directory and active Joomla template override ahead of that fallback.
        $this->addTemplatePath(JPATH_SITE . '/components/com_sportsmanagement/tmpl/results');
        $template = (string) $this->app->getTemplate();
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $template)) {
            $override = JPATH_SITE . '/templates/' . $template . '/html/com_sportsmanagement/results';
            if (is_dir($override)) {
                $this->addTemplatePath($override);
            }
        }
    }

    /**
     * Prepare and render the current project's match results.
     * Requires the native ResultsModel, loads project and round state,
     * fixtures and team metadata, and prepares optional match events,
     * referees, RSS, compatibility facades and web assets.
     * @param string|null $tpl Optional Joomla template layout.
     * @return mixed Parent view rendering result.
     * @throws \RuntimeException If the native results model is unavailable.
     */
    public function display($tpl = null)
    {
        /** @var ResultsModel $model */
        $model = $this->getModel();
        if (!$model instanceof ResultsModel) {
            throw new \RuntimeException('Results view requires ResultsModel.', 500);
        }

        $layout = strtolower((string) $this->getLayout());
        // Historical bootstrap editor URLs use the same permission-checked native form.
        if ($layout === 'form_bootstrap') {
            $this->setLayout('form');
            $layout = 'form';
        }
        $editLayout = in_array($layout, ['form', 'form_dfcday'], true);
        $this->cfg_which_database = $this->databaseSelector;
        $this->state = $model->getState();
        $this->project = $model->getProject();
        $this->overallconfig = $model->getOverallConfig();
        $this->config = array_merge($this->overallconfig, $model->getTemplateConfig('results'));
        $this->divclasscontainer = (string) ($this->config['divclasscontainer'] ?? 'container-fluid');
        $this->divclassrow = (string) ($this->config['divclassrow'] ?? 'row');
        $this->modalheight = (int) $this->params->get('modal_popup_height', 600);
        $this->modalwidth = (int) $this->params->get('modal_popup_width', 900);

        if (!$this->project) {
            $this->app->enqueueMessage(
                Text::_('Error: ProjectID was not submitted in URL or selected project was not found in database!'),
                'error'
            );
            parent::display($tpl);
            return;
        }

        $this->season_id = (int) ($this->project->season_id ?? $this->input->getInt('s', 0));
        $this->roundid = max(0, $this->input->getInt('r', 0));
        if ($this->roundid <= 0) {
            $this->roundid = max(0, (int) ($this->project->current_round ?? 0));
        }

        $this->matches = array_values((array) ($model->getData() ?: []));
        $this->pagination = $model->getPagination();
        $this->division = $model->getDivision($this->cfg_which_database);
        $this->roundcode = $model->getRoundCode($this->roundid);
        $this->roundsoption = $model->getRoundOptions('ASC');
        $this->rounds = $model->getRounds('ASC');
        $this->teams = $model->getProjectTeamsIndexed(0);
        $this->favteams = array_values(array_map('intval', $model->getFavTeams()));
        $this->showediticon = $model->getShowEditIcon((int) ($this->project->editorgroup ?? 0));
        $this->isAllowed = $model->isAllowed($this->cfg_which_database, (int) ($this->project->editorgroup ?? 0));

        if (!isset($this->config['switch_home_guest'])) {
            $this->config['switch_home_guest'] = 0;
        }
        if (!isset($this->config['show_dnp_teams_icons'])) {
            $this->config['show_dnp_teams_icons'] = 0;
        }
        if (!isset($this->config['show_results_ranking'])) {
            $this->config['show_results_ranking'] = 0;
        }

        if (!$editLayout) {
            $this->prepareDisplayData($model);
        }

        $this->syncLegacyCompatibility();
        $this->prepareAssets($editLayout);
        $this->prepareDocument($editLayout);

        parent::display($tpl);
    }

    /**
     * Group matches by their calendar date for legacy results layouts.
     *
     * @param iterable<object>|array $matches
     * @return array<string, array<int, object>>
     */
    public static function sortByDate($matches): array
    {
        $dates = [];

        foreach ((array) $matches as $match) {
            $date = substr((string) ($match->match_date ?? ''), 0, 10);

            if (!isset($dates[$date])) {
                $dates[$date] = [];
            }

            $dates[$date][] = $match;
        }

        return $dates;
    }

    /** Legacy DFC-day template delegate. */
    public function getTeamClubIcon(
        $team,
        $type = 1,
        $attribs = [],
        $modalWidth = '100',
        $modalHeight = '200',
        $useJqueryModal = 0,
        $schemaAttribute = 'itemprop',
        $schemaValue = 'logo'
    ): string {
        return ResultsLegacyViewCompatibility::getTeamClubIcon(
            $team,
            $type,
            $attribs,
            $modalWidth,
            $modalHeight,
            $useJqueryModal,
            $schemaAttribute,
            $schemaValue
        );
    }

    /** Legacy DFC-day template delegate. */
    public function formatResult(&$team1, &$team2, &$game, &$reportLink, &$config): string
    {
        return ResultsLegacyViewCompatibility::formatResult(
            $team1,
            $team2,
            $game,
            $reportLink,
            $config
        );
    }

    /** Legacy DFC-day template delegate; historical layout expects direct output. */
    public function showReportDecisionIcons(&$game): void
    {
        echo ResultsLegacyViewCompatibility::showReportDecisionIcons($game);
    }

    /** Legacy DFC-day template delegate. */
    public function showEventsContainerInResults(
        $matchInfo,
        $projectEvents,
        $matchEvents,
        $substitutions = null,
        $config = [],
        $project = []
    ): string {
        return ResultsLegacyViewCompatibility::showEventsContainerInResults(
            $matchInfo,
            $projectEvents,
            $matchEvents,
            $substitutions,
            $config,
            $project
        );
    }

    /**
     * Register compatibility aliases used by historical results templates.
     * Loads available legacy comments and country helpers and associates
     * the native results model with the former global model class name.
     * @return void
     */
    private function registerLegacyRuntimeFacades(): void
    {
        if (!class_exists('sportsmanagementModelResults', false)) {
            class_alias(ResultsModel::class, 'sportsmanagementModelResults');
        }

        $commentsFacade = JPATH_SITE . '/components/com_sportsmanagement/src/Helper/LegacyCommentsFacade.php';
        if (!class_exists('sportsmanagementModelComments', false) && is_file($commentsFacade)) {
            require_once $commentsFacade;
            \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::registerAliases();
        }

        require_once dirname(__DIR__, 2) . '/Service/LegacyPresentationLoader.php';
        LegacyPresentationLoader::register();
        if (!class_exists('JSMCountries')) {
            throw new \RuntimeException('SportsManagement native country helper could not be loaded.', 500);
        }
    }

    /**
     * Load optional fixture details for the public results overview.
     * Queries events, substitutions and referees in batches through the
     * namespaced view-data model and optionally fetches the project RSS.
     * @param ResultsModel $model Native match results model.
     * @return void
     */
    private function prepareDisplayData(ResultsModel $model): void
    {
        $matchIds = array_values(array_filter(array_map(
            static fn (object $match): int => (int) ($match->id ?? 0),
            $this->matches
        )));

        $viewData = $this->createRelatedSiteModel(ResultsViewDataModel::class, $this->cfg_which_database);
        $viewData->setProjectId((int) $this->project->id);

        if (!empty($this->config['show_events'])) {
            $this->projectevents = $model->getProjectEvents();
            $this->eventsByMatch = $viewData->getMatchEvents($matchIds);
            if (!empty($this->config['use_tabs_events'])) {
                $this->substitutionsByMatch = $viewData->getMatchSubstitutions($matchIds);
            }
        }

        if (!empty($this->config['show_referee'])) {
            $this->refereesByMatch = $viewData->getMatchReferees(
                $matchIds,
                !empty($this->project->teams_as_referees)
            );
        }

        $this->commentsEnabled = !empty($this->config['show_comments_count'])
            && ((!empty($this->config['show_project_kunena_link']) && ComponentHelper::isEnabled('com_kunena'))
                || ComponentHelper::isEnabled('com_jcomments'));

        if (!empty($this->overallconfig['show_project_rss_feed'])) {
            $extended = ExtendedFormHelper::load((string) ($this->project->extended ?? ''), 'project');
            $rssLink = $extended
                ? (string) $extended->getValue('COM_SPORTSMANAGEMENT_PROJECT_RSS_FEED_LIVE_RESULTS', null, '')
                : '';
            if ($rssLink !== '') {
                $this->rssfeeditems = $model->getRssFeeds(
                    $rssLink,
                    (int) ($this->overallconfig['rssitems'] ?? 5)
                );
            }
        }
    }

    /**
     * Publish current results data to compatibility facades.
     * Keeps existing third-party templates connected to project, round,
     * team, event and referee data provided by the modern view.
     * @return void
     */
    private function syncLegacyCompatibility(): void
    {
        ResultsLegacyHtmlCompatibility::$project = $this->project;
        ResultsLegacyHtmlCompatibility::$roundid = $this->roundid;
        ResultsLegacyHtmlCompatibility::$teams = $this->teams;

        ResultsLegacyViewCompatibility::sync(
            $this->favteams,
            $this->refereesByMatch
        );

        ResultsLegacyProjectCompatibility::sync(
            $this->project,
            $this->roundid,
            $this->cfg_which_database,
            $this->eventsByMatch,
            $this->substitutionsByMatch,
            $this->favteams
        );
    }

    /**
     * Register results styles, editor interactions and optional modal assets with Joomla.
     * Provides the compatible image server constant and uses the Web
     * Asset Manager only for HTML documents.
     * @param bool $editLayout Whether the current layout edits results.
     * @return void
     */
    private function prepareAssets(bool $editLayout): void
    {
        $base = Uri::root(true);
        $document = $this->getDocument();

        if (!\defined('COM_SPORTSMANAGEMENT_PICTURE_SERVER')) {
            $external = $this->params->get('cfg_dbprefix') || $this->params->get('cfg_which_database');
            \define(
                'COM_SPORTSMANAGEMENT_PICTURE_SERVER',
                $external ? (string) $this->params->get('cfg_which_database_server', '') : Uri::root()
            );
        }

        if (!$document instanceof HtmlDocument) {
            return;
        }

        $wa = $document->getWebAssetManager();
        if (!$editLayout) {
            $wa->useStyle('fontawesome');
        }
        if ($editLayout) {
            $editorAsset = 'com_sportsmanagement.results.editor';
            if (!$wa->assetExists('script', $editorAsset)) {
                $wa->registerScript(
                    $editorAsset,
                    $base . '/components/com_sportsmanagement/assets/js/results-editor.js',
                    ['version' => 'auto'],
                    ['defer' => true]
                );
            }
            $wa->useScript($editorAsset);
        }
        if (!empty($this->config['show_matchday_dropdown'])) {
            $wa->registerAndUseScript(
                'com_sportsmanagement.site.selectround',
                $base . '/components/com_sportsmanagement/assets/js/selectround.js',
                ['version' => 'auto'],
                ['defer' => true]
            );
        }
        $wa->registerAndUseStyle(
            'com_sportsmanagement.results',
            $base . '/components/com_sportsmanagement/assets/css/results.css'
        );

        if (is_file(JPATH_SITE . '/components/com_sportsmanagement/assets/js/smsportsmanagement.js')) {
            $wa->registerAndUseScript(
                'com_sportsmanagement.results.site',
                $base . '/components/com_sportsmanagement/assets/js/smsportsmanagement.js'
            );
        }

        if (!$editLayout && (int) ($this->overallconfig['use_jquery_modal'] ?? 0) === 2) {
            if (is_file(JPATH_SITE . '/components/com_sportsmanagement/assets/css/jcemediabox.css')) {
                $wa->registerAndUseStyle(
                    'com_sportsmanagement.results.jcemediabox',
                    $base . '/components/com_sportsmanagement/assets/css/jcemediabox.css'
                );
            }
            if (is_file(JPATH_SITE . '/components/com_sportsmanagement/assets/js/jcemediabox.js')) {
                $wa->registerAndUseScript(
                    'com_sportsmanagement.results.jcemediabox',
                    $base . '/components/com_sportsmanagement/assets/js/jcemediabox.js',
                    [],
                    [],
                    ['jquery']
                );
            }
        }

    }

    /**
     * Set the results page title and optional project RSS feed link.
     * Uses a distinct title for results editing and adds an RSS alternate
     * link only for the public results overview.
     * @param bool $editLayout Whether the current layout edits results.
     * @return void
     */
    private function prepareDocument(bool $editLayout): void
    {
        $title = $editLayout
            ? Text::_('COM_SPORTSMANAGEMENT_RESULTS_ENTER_EDIT_RESULTS')
            : Text::_('COM_SPORTSMANAGEMENT_RESULTS_PAGE_TITLE');

        if ($this->project && trim((string) ($this->project->name ?? '')) !== '') {
            $title .= ': ' . (string) $this->project->name;
        }
        $document = $this->getDocument();
        $document->setTitle($title);

        if ($document instanceof HtmlDocument && !$editLayout && $this->project) {
            $feed = 'index.php?option=com_sportsmanagement&view=results&p=' . (int) $this->project->id . '&format=feed&type=rss';
            $document->addHeadLink(
                Route::_($feed),
                'alternate',
                'rel',
                [
                    'type' => 'application/rss+xml',
                    'title' => Text::_('COM_SPORTSMANAGEMENT_RESULTS_RSSFEED'),
                ]
            );
        }
    }
}
