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
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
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
