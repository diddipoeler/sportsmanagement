<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\LegacyPresentationLoader;
use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetDependencyService;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;

final class LegacyBootstrap
{
    private static bool $booted = false;

    /**
     * Initialise shared legacy frontend dependencies once per request.
     *
     * Register the historical component path, import compatibility models,
     * controllers and helpers, then configure Joomla 5/6 include-path bridges
     * and component constants. Repeated calls are inexpensive and do not
     * reload already initialised legacy classes.
     *
     * @return void
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }

        self::$booted = true;
        require_once __DIR__ . '/LegacySiteModelAliases.php';
        LegacySiteModelAliases::register();
        require_once dirname(__DIR__) . '/Service/LegacyPresentationLoader.php';
        LegacyPresentationLoader::register();
        if (!class_exists('sportsmanagementHelper') || !class_exists('JSMCountries')) {
            throw new \RuntimeException('SportsManagement native compatibility helpers could not be loaded.', 500);
        }
        // Initialise the historical HTML class through its native alias, not a helper file.
        if (!class_exists('sportsmanagementHelperHtml')) {
            throw new \RuntimeException('SportsManagement native HTML helper could not be loaded.', 500);
        }

        if (!\defined('JSM_PATH')) {
            \define('JSM_PATH', 'components/com_sportsmanagement');
        }

        require_once __DIR__ . '/LegacySiteLibraryAliases.php';
        LegacySiteLibraryAliases::registerModels();
        LegacySiteLibraryAliases::registerControllers();
        require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Legacy/LegacyAdministratorLibraryAliases.php';
        \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases::registerTable();
        \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases::registerFormBehavior();

        foreach ([
            // project.php still contains a historical bootstrap block guarded by
            // sportsmanagementModeldatabasetool. Preload the Joomla 5/6 bridge so
            // that block, including its removed static config helper, is skipped.
            ['models.databasetool', JPATH_ADMINISTRATOR],
            ['models.project', JPATH_SITE],
        ] as [$path, $base]) {
            self::import($path, $base);
        }

        self::registerLegacyIncludePaths();
        self::initialiseConstants();
    }

    /**
     * Load additional legacy dependencies required by a specific site view.
     *
     * Initialise the common bootstrap, select only predefined model and
     * helper imports for the requested view, and set the legacy view constant
     * for callers still using the old template infrastructure.
     *
     * @param string $view Requested SportsManagement frontend view.
     * @return void
     */
    public static function bootForView(string $view): void
    {
        self::boot();

        $view = strtolower($view);
        $imports = [];

        switch ($view) {
            case 'allprojects':
                $imports = [['models.leagues', JPATH_ADMINISTRATOR], ['models.seasons', JPATH_ADMINISTRATOR]];
                break;

            case 'uefawertung':
                $imports = [['models.uefawertung', JPATH_SITE]];
                break;

            case 'rankingalltime':
                $imports = [['models.rankingalltime', JPATH_SITE]];
                break;

            case 'ranking':
            case 'curve':
            case 'leaguechampionoverview':
                $imports = [
                    ['models.ranking', JPATH_SITE],
                    ['models.clubnames', JPATH_ADMINISTRATOR],
                    ['models.rounds', JPATH_ADMINISTRATOR],
                    ['models.projectteams', JPATH_ADMINISTRATOR],
                    ['models.club', JPATH_ADMINISTRATOR],
                    ['models.league', JPATH_ADMINISTRATOR],
                ];
                break;

            case 'results':
                $imports = [
                    ['src.Helper.LegacyCommentsFacade', JPATH_SITE],
                    ['legacy.resultsround', JPATH_SITE],
                    ['legacy.resultsmatch', JPATH_SITE],
                    ['models.pagination', JPATH_SITE],
                ];
                break;

            case 'jltournamenttree':
                $imports = [
                    ['models.jltournamenttree', JPATH_SITE],
                    ['models.jlextindividualsport', JPATH_ADMINISTRATOR],
                ];
                break;

            case 'tournamentbracket':
                $imports = [['models.tournamentbracket', JPATH_SITE]];
                break;

            case 'treetonode':
                $imports = [['models.treetonode', JPATH_SITE]];
                break;

            case 'rivals':
                $imports = [['models.rivals', JPATH_SITE]];
                break;

            case 'sishandball':
                $imports = [['models.sishandball', JPATH_SITE]];
                break;

            case 'matchreport':
            case 'rankingplayerbillard':
                $imports = [
                    ['models.matchreport', JPATH_SITE],
                    ['src.Helper.LegacyCommentsFacade', JPATH_SITE],
                    ['models.playground', JPATH_ADMINISTRATOR],
                    ['models.match', JPATH_ADMINISTRATOR],
                    ['models.round', JPATH_ADMINISTRATOR],
                    ['legacy.matchreportplayer', JPATH_SITE],
                ];
                break;

            case 'resultsranking':
            case 'rankingmatrix':
                $imports = [
                    ['models.ranking', JPATH_SITE],
                    ['models.results', JPATH_SITE],
                    ['models.matrix', JPATH_SITE],
                    ['models.rounds', JPATH_ADMINISTRATOR],
                    ['models.round', JPATH_ADMINISTRATOR],
                    ['models.projectteams', JPATH_ADMINISTRATOR],
                    ['models.clubnames', JPATH_ADMINISTRATOR],
                    ['src.Helper.LegacyCommentsFacade', JPATH_SITE],
                    ['models.club', JPATH_ADMINISTRATOR],
                    ['models.league', JPATH_ADMINISTRATOR],
                    ['models.pagination', JPATH_SITE],
                ];
                break;

            case 'resultsmatrix':
                $imports = [
                    ['models.projectteams', JPATH_ADMINISTRATOR],
                    ['models.matrix', JPATH_SITE],
                    ['models.results', JPATH_SITE],
                    ['src.Helper.LegacyCommentsFacade', JPATH_SITE],
                    ['models.round', JPATH_ADMINISTRATOR],
                    ['models.pagination', JPATH_SITE],
                ];
                break;

            case 'roster':
            case 'rosteralltime':
                $imports = [['legacy.rosterplayer', JPATH_SITE], ['models.jlextindividualsport', JPATH_ADMINISTRATOR]];
                break;

            case 'clubinfo':
                $imports = [['models.club', JPATH_ADMINISTRATOR]];
                break;

            case 'teamplan':
                $imports = [['models.teamplan', JPATH_SITE], ['src.Helper.LegacyCommentsFacade', JPATH_SITE]];
                break;

            case 'editclub':
                $imports = [['models.clubinfo', JPATH_SITE], ['src.Legacy.Json.ServicesJson', JPATH_SITE]];
                break;

            case 'editperson':
                $imports = [['models.person', JPATH_SITE]];
                break;

            case 'player':
                $imports = [
                    ['models.player', JPATH_SITE],
                    ['models.person', JPATH_SITE],
                    ['models.eventtypes', JPATH_ADMINISTRATOR],
                ];
                break;

            case 'staff':
            case 'referee':
                $imports = [['models.person', JPATH_SITE], ['models.eventtypes', JPATH_ADMINISTRATOR]];
                break;

            case 'teaminfo':
                $imports = [];
                break;

            case 'playground':
                $imports = [
                    ['models.playground', JPATH_ADMINISTRATOR],
                    ['models.teams', JPATH_ADMINISTRATOR],
                    ['models.team', JPATH_ADMINISTRATOR],
                ];
                break;

            case 'nextmatch':
                $imports = [
                    ['models.nextmatch', JPATH_SITE],
                    ['src.Helper.LegacyCommentsFacade', JPATH_SITE],
                    ['models.playground', JPATH_ADMINISTRATOR],
                    ['models.match', JPATH_ADMINISTRATOR],
                ];
                break;

            case 'scoresheet':
                // The native PDF service owns the dependency map. Keep the
                // legacy HTML view's dependency initialization without a helper file.
                require_once dirname(__DIR__) . '/Service/ScoresheetDependencyService.php';
                ScoresheetDependencyService::load();
                break;

            case 'predictionrules':
            case 'predictionranking':
            case 'predictionusers':
            case 'predictionuser':
            case 'predictionentry':
            case 'predictionresults':
                $imports = [];
                break;
        }

        foreach ($imports as [$path, $base]) {
            self::import($path, $base);
        }

        self::setConstant('COM_SPORTSMANAGEMENT_SHOW_VIEW', ucfirst($view));
    }

    /**
     * Prepare the legacy HTML view base on demand for older frontend views.
     *
     * Run view-specific imports first, then load the historical view library.
     * Native namespaced Joomla views do not need this additional dependency.
     *
     * @param string $view Frontend view requiring the old HTML view class.
     * @return void
     */
    public static function bootViewForView(string $view): void
    {
        self::bootForView($view);
        LegacySiteLibraryAliases::registerView();
    }

    /**
     * Register legacy model and table directories on supported Joomla versions.
     *
     * Joomla 6 removes these static include-path APIs; check their presence
     * before using them so namespaced MVC resolution remains available on
     * both supported Joomla generations without calling removed methods.
     *
     * @return void
     */
    private static function registerLegacyIncludePaths(): void
    {
        // Joomla 6 removes the legacy include-path loaders. Keep them only on
        // Joomla versions where they still exist; namespaced code resolves via
        // the component MVCFactory on both site and administrator clients.
        if (method_exists(BaseDatabaseModel::class, 'addIncludePath')) {
            BaseDatabaseModel::addIncludePath(
                JPATH_SITE . '/components/com_sportsmanagement/models',
                'sportsmanagementModel'
            );
            BaseDatabaseModel::addIncludePath(
                JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models',
                'sportsmanagementModel'
            );
        }

        if (method_exists(Table::class, 'addIncludePath')) {
            Table::addIncludePath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tables');
        }
    }

    /**
     * Expose component configuration through constants expected by old views.
     *
     * Read the installed component parameters and initialise the historical
     * database, debugging, image-server and help URL constants without
     * overriding values already set elsewhere in the request.
     *
     * @return void
     */
    private static function initialiseConstants(): void
    {
        $params = ComponentHelper::getParams('com_sportsmanagement');
        self::setConstant('COM_SPORTSMANAGEMENT_BOOTSTRAP_DIV_CLASS', $params->get('boostrap_div_class'));
        self::setConstant('COM_SPORTSMANAGEMENT_CFG_WHICH_DATABASE', $params->get('cfg_which_database'));
        self::setConstant('COM_SPORTSMANAGEMENT_LOAD_BOOTSTRAP', $params->get('cfg_load_bootstrap'));
        self::setConstant('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO', $params->get('show_debug_info'));
        self::setConstant('COM_SPORTSMANAGEMENT_SHOW_QUERY_DEBUG_INFO', $params->get('show_query_debug_info'));
        self::setConstant(
            'COM_SPORTSMANAGEMENT_PICTURE_SERVER',
            $params->get('cfg_dbprefix') || $params->get('cfg_which_database')
                ? $params->get('cfg_which_database_server')
                : Uri::root()
        );
        self::setConstant('COM_SPORTSMANAGEMENT_SHOW_HELP_SERVER', $params->get('cfg_help_server', ''));
        self::setConstant('COM_SPORTSMANAGEMENT_SHOW_BUGTRACKER_SERVER', $params->get('cfg_bugtracker_server', ''));
    }

    /**
     * Resolve a dotted legacy component import to a local PHP file.
     *
     * Expand relative component paths using the selected Joomla root and
     * load existing files once. Missing optional compatibility files are
     * ignored to preserve historical view boot behaviour.
     *
     * @param string $path Dotted component-relative legacy import name.
     * @param string $base Joomla site or administrator filesystem root.
     * @return void
     */
    private static function import(string $path, string $base): void
    {
        if (!str_starts_with($path, 'components.com_sportsmanagement.')) {
            $path = 'components.com_sportsmanagement.' . $path;
        }

        $file = rtrim($base, '/\\') . '/' . str_replace('.', '/', $path) . '.php';

        if (is_file($file)) {
            require_once $file;
            if ($base === JPATH_SITE && $path === 'components.com_sportsmanagement.src.Helper.LegacyCommentsFacade') {
                \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::registerAliases();
            }
        } elseif ($base === JPATH_SITE && str_starts_with($path, 'components.com_sportsmanagement.models.')) {
            LegacySiteModelAliases::loadReviewed(substr($path, strlen('components.com_sportsmanagement.models.')));
        }
    }

    /**
     * Define a legacy configuration constant only when it is not yet set.
     *
     * Prevent duplicate-definition notices when the frontend bootstrap is
     * invoked by multiple view and template compatibility entry points.
     *
     * @param string $name Public legacy constant identifier.
     * @param mixed $value Configuration value to expose.
     * @return void
     */
    private static function setConstant(string $name, mixed $value): void
    {
        if (!\defined($name)) {
            \define($name, $value);
        }
    }
}
