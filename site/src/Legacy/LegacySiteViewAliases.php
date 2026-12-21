<?php
/**
 * Format-aware loader for native Joomla 5/6 site view compatibility entry points.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

final class LegacySiteViewAliases
{
    private const HTML_VIEWS = [
        'Billardlivegames', 'Rankingplayerbillard', 'Ical', 'Jltournamenttree', 'Matchreport', 'Globalviews',
        'Predictionuser', 'Rankingmatrix', 'Resultsmatrix', 'Resultsranking',
        'Jlxmlexports', 'Json', 'Jsonfeed', 'Matrix', 'Nextmatch', 'Player', 'Ranking',
        'Rankingalltime', 'Results', 'Rivals', 'Scoresheet', 'Sishandball', 'Sportsmanagement',
        'Teaminfo', 'Teamplan', 'Teamstats', 'Tournamentbracket', 'Treetonode', 'Uefawertung',
    ];
    private const RAW_VIEWS = ['Curve', 'Ical', 'Jsonfeed', 'Scoresheet'];
    private const PDF_VIEWS = ['Ranking'];
    // Only HTML views without a competing legacy format or helper alias.
    private const REVIEWED_HTML_ALIASES = [
        'Jlxmlexports', 'Json', 'Nextmatch', 'Player', 'Rankingalltime', 'Rivals',
        'Sishandball', 'Sportsmanagement', 'Teaminfo', 'Teamplan', 'Teamstats',
        'Tournamentbracket', 'Treetonode', 'Uefawertung',
        // All eight additional aliases passed reduced installation run 50260902452.
        'Billardlivegames', 'Rankingplayerbillard', 'Jltournamenttree', 'Matchreport',
        'Predictionuser', 'Rankingmatrix', 'Resultsmatrix', 'Resultsranking',
    ];

    private static bool $registered = false;

    /**
     * Register lazy aliases for unambiguous native frontend HTML views.
     *
     * Call only in the site client. Matrix and Results retain explicit
     * historical loaders, and views with RAW or PDF entry points are excluded.
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;

        spl_autoload_register(static function (string $class): void {
            foreach (self::REVIEWED_HTML_ALIASES as $view) {
                if (strcasecmp($class, 'sportsmanagementView' . $view) === 0) {
                    self::load($view, 'Html', $class);
                    return;
                }
            }
        });
    }

    private const PROJECT_VIEWS = [
        'Rankingplayerbillard', 'Jltournamenttree', 'Matchreport', 'Rankingmatrix', 'Resultsmatrix', 'Resultsranking',
        'Matrix', 'Nextmatch', 'Player', 'Ranking', 'Rankingalltime', 'Results',
        'Rivals', 'Teaminfo', 'Teamplan', 'Teamstats', 'Tournamentbracket', 'Treetonode', 'Uefawertung',
    ];

    /**
     * Load the requested native view and retain its historical global alias.
     * Formats are explicitly reviewed to avoid aliasing a raw/PDF view as HTML.
     * If Joomla's PSR-4 autoloader is unavailable, load the shared base classes
     * in dependency order before including the fixed native view file.
     * @param string $view Canonical native directory name.
     * @param string $format Canonical output format (Html, Raw or Pdf).
     * @param string $legacy Historical case-insensitive view class name.
     * @return void
     */
    public static function load(string $view, string $format, string $legacy): void
    {
        $allowed = match ($format) {
            'Html' => self::HTML_VIEWS,
            'Raw' => self::RAW_VIEWS,
            'Pdf' => self::PDF_VIEWS,
            default => [],
        };
        if (!in_array($view, $allowed, true) || strcasecmp($legacy, 'sportsmanagementView' . $view) !== 0) {
            throw new \InvalidArgumentException('Invalid SportsManagement site view alias.');
        }

        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\View\\' . $view . '\\' . $format . 'View';
        if (!class_exists($native)) {
            $files = [];
            if (($format === 'Html' || $format === 'Pdf') && in_array($view, self::PROJECT_VIEWS, true)) {
                $files = [
                    'Service/SportsManagementSiteApplicationResolver.php',
                    'Service/SiteModelFactory.php',
                    'View/SportsManagementHtmlView.php',
                    'View/SportsManagementProjectHtmlView.php',
                ];
            } elseif ($format === 'Html' && in_array($view, ['Billardlivegames', 'Predictionuser', 'Globalviews'], true)) {
                $files = [
                    'Service/SportsManagementSiteApplicationResolver.php',
                    'Service/SiteModelFactory.php',
                    'View/SportsManagementHtmlView.php',
                ];
                if ($view === 'Predictionuser') {
                    $files[] = 'View/SportsManagementPredictionHtmlView.php';
                }
            } elseif ($view === 'Ical' && in_array($format, ['Html', 'Raw'], true)) {
                $files[] = 'Service/SportsManagementSiteApplicationResolver.php';
                if ($format === 'Raw') {
                    $files[] = 'Service/SiteModelFactory.php';
                }
            } elseif ($view === 'Jsonfeed' && $format === 'Html') {
                $files[] = 'Service/SportsManagementSiteApplicationResolver.php';
                $files[] = 'View/Jsonfeed/RawView.php';
            } elseif ($view === 'Json') {
                $files[] = 'Service/SportsManagementSiteApplicationResolver.php';
            }
            if ($format === 'Pdf' && $view === 'Ranking') {
                $files[] = 'View/Ranking/HtmlView.php';
            }
            if ($format === 'Html' && $view === 'Matchreport') {
                $files[] = 'View/Matchreport/MatchReportPresentationTrait.php';
            }
            if ($format === 'Html' && $view === 'Rankingmatrix') {
                $files[] = 'View/Resultsrankingmatrix/HtmlView.php';
            }
            $files[] = 'View/' . $view . '/' . $format . 'View.php';
            foreach ($files as $relative) {
                $file = dirname(__DIR__) . '/' . $relative;
                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement native site view dependency could not be loaded: ' . $relative, 500);
                }
                require_once $file;
            }
        }
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native site view could not be loaded: ' . $view . '/' . $format, 500);
        }

        // The global name cannot distinguish output formats. Never register
        // it eagerly or replace an existing alias belonging to another view.
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
