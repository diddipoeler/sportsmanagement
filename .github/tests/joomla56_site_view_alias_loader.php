<?php
/**
 * Standalone regression for format-aware frontend view compatibility loading.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\View {
    // Only the class declaration is needed: the test does not render Joomla views.
    class HtmlView {}
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require_once $root . '/site/src/Legacy/LegacySiteViewAliases.php';

    if (($argv[1] ?? '') === '--lazy-html') {
        LegacySiteViewAliases::register();
        LegacySiteViewAliases::register();
        $views = ['Jlxmlexports', 'Json', 'Nextmatch', 'Player', 'Rankingalltime', 'Rivals',
            'Sishandball', 'Sportsmanagement', 'Teaminfo', 'Teamplan', 'Teamstats',
            'Tournamentbracket', 'Treetonode', 'Uefawertung',
            'Billardlivegames', 'Rankingplayerbillard', 'Jltournamenttree', 'Matchreport',
            'Predictionuser', 'Rankingmatrix', 'Resultsmatrix', 'Resultsranking'];
        foreach ($views as $view) {
            $alias = 'sportsmanagementView' . $view;
            $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\View\\' . $view . '\\HtmlView';
            if (class_exists($alias, false) || !class_exists($alias)
                || (new \ReflectionClass($alias))->getName() !== $native) {
                throw new \RuntimeException('Lazy HTML alias failed: ' . $alias);
            }
        }
        foreach (['Matrix', 'Results', 'Ranking', 'Jsonfeed', 'Curve', 'Ical', 'Scoresheet',
            'Globalviews', 'Unknown'] as $view) {
            if (class_exists('sportsmanagementView' . $view)) {
                throw new \RuntimeException('Unreviewed or format-ambiguous alias registered: ' . $view);
            }
        }
        echo 'All 22 lazy frontend HTML aliases and format guards passed.' . PHP_EOL;
        exit(0);
    }

    if (in_array($argv[1] ?? '', ['--ranking-pdf-first', '--scoresheet-html-first', '--ical-html-first'], true)) {
        $ranking = $argv[1] === '--ranking-pdf-first';
        $view = $ranking ? 'Ranking' : ($argv[1] === '--ical-html-first' ? 'Ical' : 'Scoresheet');
        $first = $ranking ? 'Pdf' : 'Html';
        $second = $ranking ? 'Html' : 'Raw';
        $alias = 'sportsmanagementView' . $view;
        $prefix = 'Diddipoeler\\Component\\SportsManagement\\Site\\View\\' . $view . '\\';
        require $root . '/site/views/' . strtolower($view) . '/view.' . strtolower($first) . '.php';
        require $root . '/site/views/' . strtolower($view) . '/view.' . strtolower($first) . '.php';
        require $root . '/site/views/' . strtolower($view) . '/view.' . strtolower($second) . '.php';
        if ((new \ReflectionClass($alias))->getName() !== $prefix . $first . 'View'
            || (new \ReflectionClass($prefix . $second . 'View'))->getName() !== $prefix . $second . 'View') {
            throw new \RuntimeException('Format-specific aliases collided: ' . $view);
        }
        if ($ranking && (new \ReflectionMethod($prefix . 'PdfView', 'prepareView'))->getDeclaringClass()->getName()
            !== $prefix . 'HtmlView') {
            throw new \RuntimeException('Ranking PDF does not reuse native ranking preparation.');
        }
        echo 'Distinct frontend formats and first-loaded historical alias passed.' . PHP_EOL;
        exit(0);
    }

    if (($argv[1] ?? '') === '--jsonfeed-html') {
        $file = $root . '/site/views/jsonfeed/view.html.php';
        require $file;
        require $file;
        if ((new \ReflectionClass('sportsmanagementViewJSONFeed'))->getName() !==
            'Diddipoeler\\Component\\SportsManagement\\Site\\View\\Jsonfeed\\HtmlView') {
            throw new \RuntimeException('HTML feed entry point resolved the wrong format.');
        }
        // A later RAW loader must not replace the alias for this request.
        require $root . '/site/views/jsonfeed/view.raw.php';
        if ((new \ReflectionClass('sportsmanagementViewJSONFeed'))->getName() !==
            'Diddipoeler\\Component\\SportsManagement\\Site\\View\\Jsonfeed\\HtmlView') {
            throw new \RuntimeException('HTML feed alias unexpectedly changed.');
        }
        echo 'HTML JSON feed alias passed.' . PHP_EOL;
        exit(0);
    }

    $html = ['Billardlivegames', 'Rankingplayerbillard', 'Jltournamenttree', 'Matchreport', 'Globalviews',
        'Predictionuser', 'Rankingmatrix', 'Resultsmatrix', 'Resultsranking', 'Jlxmlexports', 'Json', 'Matrix', 'Nextmatch', 'Player', 'Ranking', 'Rankingalltime',
        'Results', 'Rivals', 'Sishandball', 'Sportsmanagement', 'Teaminfo', 'Teamplan', 'Teamstats',
        'Tournamentbracket', 'Treetonode', 'Uefawertung'];
    $retiredHtml = ['Matchreport', 'Rankingplayerbillard', 'Billardlivegames', 'Jltournamenttree', 'Jlxmlexports', 'Nextmatch', 'Predictionuser', 'Rankingalltime',
        'Rankingmatrix', 'Resultsmatrix', 'Resultsranking', 'Rivals', 'Teamstats', 'Treetonode', 'Uefawertung',
        'Sportsmanagement', 'Teamplan', 'Tournamentbracket', 'Json', 'Player', 'Sishandball', 'Teaminfo'];
    $raw = ['Curve', 'Ical', 'Jsonfeed', 'Scoresheet'];
    foreach (['Html' => $html, 'Raw' => $raw] as $format => $views) {
        foreach ($views as $view) {
            $alias = 'sportsmanagementView' . $view;
            $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\View\\' . $view . '\\' . $format . 'View';
            if (class_exists($alias)) {
                throw new \RuntimeException('Alias was registered eagerly: ' . $alias);
            }
            $file = $root . '/site/views/' . strtolower($view) . '/view.' . strtolower($format) . '.php';
            // Reviewed source-retired HTML bridges use the central loader directly.
            // Other view formats must still exercise the direct include fallback.
            if ($format === 'Html' && in_array($view, $retiredHtml, true)) {
                if (file_exists($file) || is_link($file)) {
                    throw new \RuntimeException('Retired HTML bridge unexpectedly exists: ' . $view);
                }
                LegacySiteViewAliases::load($view, $format, $alias);
                LegacySiteViewAliases::load($view, $format, $alias);
            } else {
                require $file;
                require $file;
            }
            if (!class_exists($alias, false) || (new \ReflectionClass($alias))->getName() !== $native) {
                throw new \RuntimeException('Wrong native view for ' . $alias);
            }
        }
    }
    foreach ([['Ical', 'Pdf', 'sportsmanagementViewIcal'], ['Scoresheet', 'Pdf', 'sportsmanagementViewScoresheet'],
              ['../Matrix', 'Html', 'sportsmanagementViewMatrix'], ['Matrix', 'Html', 'unrelatedClass']] as $invalid) {
        try {
            LegacySiteViewAliases::load(...$invalid);
            throw new \RuntimeException('Unreviewed view alias was accepted');
        } catch (\InvalidArgumentException $expected) {
            // Expected: the historical global alias alone cannot select an output format.
        }
    }
    LegacySiteViewAliases::load('Ical', 'Html', 'sportsmanagementViewIcal');
    if ((new \ReflectionClass('sportsmanagementViewIcal'))->getName() !==
        'Diddipoeler\\Component\\SportsManagement\\Site\\View\\Ical\\RawView') {
        throw new \RuntimeException('Raw view alias changed unexpectedly');
    }
    LegacySiteViewAliases::load('Ranking', 'Pdf', 'sportsmanagementViewRanking');
    LegacySiteViewAliases::load('Scoresheet', 'Html', 'sportsmanagementViewScoresheet');
    foreach (['Ranking' => 'Html', 'Scoresheet' => 'Raw'] as $view => $format) {
        $alias = 'sportsmanagementView' . $view;
        if ((new \ReflectionClass($alias))->getName() !==
            'Diddipoeler\\Component\\SportsManagement\\Site\\View\\' . $view . '\\' . $format . 'View') {
            throw new \RuntimeException('Original alias unexpectedly replaced: ' . $view);
        }
    }
    echo 'All native site view bridge aliases and format guards passed.' . PHP_EOL;
}
