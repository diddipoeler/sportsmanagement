<?php
/**
 * Joomla 5/6 regression test for ranking row colors and team navigation.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Return the fixture translation key unchanged. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\CMS\HTML {
    final class HTMLHelper
    {
        /** Render a minimal escaped anchor for the template fixture. */
        public static function link(string $url, string $label, array $attributes = []): string
        {
            $attrs = '';
            foreach ($attributes as $name => $value) {
                $attrs .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
            }
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . $attrs . '>' . $label . '</a>';
        }

        /** Render a minimal escaped label for a team action icon. */
        public static function image(string $path, string $alt, array $attributes = []): string
        {
            return '<img src="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8')
                . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '">';
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class SiteRouteHelper
    {
        /** Generate an inspectable route with the supplied fixture parameters. */
        public static function view(string $view, array $parameters): string
        {
            return 'index.php?' . http_build_query(['view' => $view] + $parameters);
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
    use Diddipoeler\Component\SportsManagement\Site\Helper\TeamPresentationHelper;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Helper/RankingPresentationHelper.php';
    require dirname(__DIR__, 2) . '/site/src/Helper/TeamPresentationHelper.php';
    require dirname(__DIR__, 2) . '/site/src/Helper/ResultsPresentationHelper.php';
    require dirname(__DIR__, 2) . '/site/src/Helper/TeamplanTeamPresentationHelper.php';

    /** Small view double that renders the actual shared ranking row layout. */
    final class RankingFixture
    {
        public array $teams = [];
        public array $favteams = [17];
        public array $previousRanking = [];
        public array $config = [];
        public array $columns = [['code' => 'WINS']];
        public object $project;
        public int $cfg_which_database = 1;
        public int $season_id = 4;

        /** Escape strings in the same manner as a Joomla HTML view. */
        public function escape(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }

        /** Render the actual shared template for a selected table and rank. */
        public function render(string $tableId, int $rank, bool $rowColor, array $overrides = []): string
        {
            $this->project = (object) ['id' => 8, 'slug' => '8:league'];
            $this->teams = [
                31 => (object) [
                    'id' => 17, 'name' => 'North & South', 'project_id' => 8, 'projectteamid' => 31,
                    'projectteam_slug' => '31:north', 'division_id' => 2, 'club_id' => 6,
                ],
            ];
            $this->config = $overrides + [
                'use_background_row_color' => $rowColor ? 1 : 0,
                'show_info_link' => 1,
                'show_team_link' => 1,
                'show_plan_link' => 1,
                'show_club_link' => 1,
            ];
            $ranking = [31 => (object) ['rank' => $rank, 'cnt_won' => 3]];
            $colors = [['from' => 1, 'to' => 2, 'color' => '#bdd8be']];
            $divisionId = 2;
            $showLastRank = true;
            $showLogo = true;
            $teamIcon = static fn (object $team, string $target): string => 'Logo';

            ob_start();
            require dirname(__DIR__, 2) . '/site/tmpl/ranking/default_rankingrows.php';
            return (string) ob_get_clean();
        }
    }

    /** Fail clearly if a rendered template contract changes unexpectedly. */
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $view = new RankingFixture();
    foreach (['ranking-current-2', 'ranking-home-2', 'ranking-away-2', 'ranking-first-2', 'ranking-second-2'] as $table) {
        $html = $view->render($table, 2, true);
        check(preg_match_all('/<td[^>]*style="[^"]*--bs-table-bg:#bdd8be;[^"]*box-shadow:none;"/', $html) === 6,
            'Every colored row cell must override the Bootstrap table background and shadow.');
        check(str_contains($html, '<details class="jsm-team-actions">') && str_contains($html, '<summary'), 'Missing native team disclosure.');
        check(str_contains($html, $table . '-t17p8'), 'Team action ID is not unique per ranking table.');
        check(str_contains($html, 'North &amp; South'), 'Team name is not escaped.');
        check(str_contains($html, 'view=roster') && str_contains($html, 'view=teamplan') && str_contains($html, 'view=clubinfo'), 'Configured team links are missing.');
        check(str_contains($html, 'cfg_which_database=1') && str_contains($html, 's=4')
            && str_contains($html, 'p=8') && str_contains($html, 'ptid=31%3Anorth'), 'Team route lost its project or season context.');
        check(!str_contains($html, 'onclick=') && !str_contains($html, 'javascript:'), 'Legacy event handler returned to native ranking.');
    }

    $allActions = $view->render('ranking-current-2', 2, true, [
        'show_alltime_team_link' => 1,
        'show_curve_link' => 1,
        'show_teaminfo_link' => 1,
        'show_teamstats_link' => 1,
        'show_clubplan_link' => 1,
        'show_rivals_link' => 1,
    ]);
    foreach ([
        'roster' => 'fa-users', 'rosteralltime' => 'fa-history',
        'teamplan' => 'fa-calendar', 'curve' => 'fa-chart-line',
        'teaminfo' => 'fa-id-card', 'clubinfo' => 'fa-shield-alt',
        'teamstats' => 'fa-chart-bar', 'clubplan' => 'fa-calendar-alt',
        'rivals' => 'fa-exchange-alt',
    ] as $destination => $symbol) {
        check((bool) preg_match('~<a href="[^"]*view=' . $destination . '&amp;[^"]*"[^>]*>\s*<span class="fa ' . $symbol . ' fa-fw" aria-hidden="true">~', $allActions),
            'Modern action or correct destination missing: ' . $destination);
    }
    check(substr_count($allActions, 'class="btn btn-sm btn-outline-primary"') === 9, 'Nine modern action buttons expected.');
    check(substr_count($allActions, 'class="visually-hidden"') === 9 && substr_count($allActions, 'aria-label=') === 9,
        'Modern actions need accessible names.');
    check(!str_contains($allActions, 'jl_images/'), 'Old PNG icons returned to ranking.');
    $legacy = TeamPresentationHelper::renderActions($view->teams[31], ['show_team_link' => 1]);
    check(str_contains($legacy, 'user_32x32.png'), 'Existing non-ranking callers changed unexpectedly.');
    $rankingView = file_get_contents(dirname(__DIR__, 2) . '/site/src/View/Ranking/HtmlView.php');
    check(str_contains($rankingView, "useStyle('fontawesome')"), 'Local Joomla Font Awesome stylesheet not enabled.');

    // Every migrated view must enable the local stylesheet; the common helper
    // must keep direct navigation independent of the expandable action menu.
    $root = dirname(__DIR__, 2);
    foreach (['Results', 'Teamplan', 'Rankingalltime', 'Statsranking', 'Eventsranking', 'Rivals'] as $name) {
        $source = file_get_contents($root . '/site/src/View/' . $name . '/HtmlView.php');
        check(str_contains($source, "useStyle('fontawesome')"), 'Missing local icons in ' . $name);
    }
    foreach (['rivals/default_rivals.php', 'rankingalltime/default_rankingrows.php',
        'statsranking/default_stats.php', 'eventsranking/default_eventsrank.php'] as $template) {
        $source = file_get_contents($root . '/site/tmpl/' . $template);
        check(str_contains($source, 'modernActionIcons: true') && str_contains($source, 'nativeDisclosure: true'),
            'Missing native icon navigation in ' . $template);
    }
    $team = $view->teams[31];
    $settings = ['show_info_link' => 1, 'show_team_link' => 1, 'show_club_link' => 1];
    $direct = 'index.php?view=teaminfo&tid=17';
    $directMenu = TeamPresentationHelper::formatName(
        $team, 'direct-', $settings, false, null, 1, 4, $direct, true, true
    );
    check(str_contains($directMenu, 'view=teaminfo&amp;tid=17')
        && str_contains($directMenu, '</a><details')
        && str_contains($directMenu, 'view=roster')
        && !str_contains($directMenu, 'javascript:'), 'Direct link or independent disclosure broken.');
    $directOnly = TeamPresentationHelper::formatName(
        $team, 'direct-', ['show_info_link' => 0] + $settings, false, null, 1, 4, $direct, true, true
    );
    check(str_contains($directOnly, 'view=teaminfo') && !str_contains($directOnly, '<details'),
        'Disabled icon links changed direct navigation.');
    $result = \Diddipoeler\Component\SportsManagement\Site\Helper\ResultsPresentationHelper::renderTeamName(
        $team, 'results-', $settings, false, null, 1, 4
    );
    check(str_contains($result, 'fa-users') && str_contains($result, 'fa-shield-alt')
        && str_contains($result, 'cfg_which_database=1') && !str_contains($result, '.png'),
        'Results navigation or routing context broken.');
    $planTeam = clone $team;
    $planTeam->team_slug = '17:north';
    $planTeam->project_slug = '8:league';
    $planTeam->club_slug = '6:club';
    $plan = \Diddipoeler\Component\SportsManagement\Site\Helper\TeamplanTeamPresentationHelper::renderName(
        $planTeam, 'plan-', $settings, false, $direct, 1, 4
    );
    check(str_contains($plan, 'data-jsm-teamplan-toggle') && str_contains($plan, 'fa-users')
        && str_contains($plan, 'fa-shield-alt') && !str_contains($plan, '.png'), 'Teamplan action buttons broken.');
    check(str_contains($plan, 'p=8%3Aleague') && str_contains($plan, 'tid=17%3Anorth')
        && str_contains($plan, 'ptid=31%3Anorth') && str_contains($plan, 'cid=6%3Aclub')
        && str_contains($plan, 'cfg_which_database=1') && str_contains($plan, 's=4'),
        'Teamplan action routes lost their original slug context.');

    $html = $view->render('ranking-current-2', 1, false);
    check(preg_match_all('/<td[^>]*style="[^"]*--bs-table-bg:#bdd8be;/', $html) === 1,
        'Rank-only mode must color only the position cell.');
    check(!str_contains($view->render('ranking-current-2', 3, true), '--bs-table-bg:'), 'Unmatched rank received a color.');
    check(!str_contains($view->render('ranking-current-2', 1, true, ['show_info_link' => 0]), '<details'), 'Disabled team links became visible.');
    check(str_contains($view->render('ranking-current-2', 1, true, ['show_info_link' => 2]), '<details'), 'Favorite-only links missing for a favorite.');
    $view->favteams = [];
    check(!str_contains($view->render('ranking-current-2', 1, true, ['show_info_link' => 2]), '<details'), 'Favorite-only links leaked to another team.');
    check(!str_contains($view->render('ranking-current-2', 1, true, ['show_team_link' => 0, 'show_plan_link' => 0, 'show_club_link' => 0]), '<details'), 'An empty menu was rendered.');
    check(RankingPresentationHelper::cellBackground('red;display:none') === '', 'Unsafe CSS declaration accepted.');

    echo "Ranking row colors and native team links: OK\n";
}
