<?php
/**
 * All-time ranking display and stable rank regression.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text {
        /** Return the fixture language key. */
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Render an escaped test link. */
        public static function link(string $url, string $label, array $attributes = []): string {
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
        }
        /** Render a simple test image with accessible alternative text. */
        public static function image(string $path, string $alt, array $attributes = []): string {
            return '<img src="' . htmlspecialchars($path, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '">';
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class SiteRouteHelper {
        /** Produce an inspectable route from the view and parameters. */
        public static function view(string $view, array $parameters): string {
            return 'index.php?' . http_build_query(['view' => $view] + $parameters);
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    abstract class SportsManagementModel {
        public static object $input;
        /** Accept fixture constructor options without loading Joomla. */
        public function __construct($config = [], $factory = null) {}
        /** Return the isolated application fixture. */
        protected function siteApplication(): object {
            return new class {
                /** Provide the shared request fixture. */
                public function getInput(): object { return SportsManagementModel::$input; }
            };
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\RankingalltimeCalculatorModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel;
    use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Legacy/Ranking/JSMRankingTeamClass.php';
    require $root . '/site/src/Model/RankingalltimeCalculatorModel.php';
    require $root . '/site/src/Helper/IconHelper.php';
    require $root . '/site/src/Helper/RankingPresentationHelper.php';
    require $root . '/site/src/Helper/TeamPresentationHelper.php';

    /** Throw when the actual production template violates a regression contract. */
    function check(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }

    /** Minimal request and URI fixtures for sorting and context retention. */
    final class RequestFixture {
        public string $order = 'name';
        public string $dir = 'ASC';
        /** Read a selected display key or an optional request default. */
        public function getString(string $key, string $default = ''): string { return (string) ($this->{$key} ?? $default); }
        /** Read a selected command parameter or request default. */
        public function getCmd(string $key, string $default = ''): string { return $this->getString($key, $default); }
    }
    final class UriFixture {
        public array $params = ['view' => 'rankingalltime', 'cfg_which_database' => 1, 'l' => 9, 'points' => '3,1,0'];
        /** Record a new sort variable without modifying the original URI. */
        public function setVar(string $key, string $value): void { $this->params[$key] = $value; }
        /** Return the complete fixture URL. */
        public function toString(): string { return 'index.php?' . http_build_query($this->params); }
    }
    $input = new RequestFixture();
    SportsManagementModel::$input = $input;
    $calculator = new RankingalltimeCalculatorModel();
    $teams = [
        1 => (object) ['team_id' => 1, 'name' => 'Zulu', 'sum_points' => 9, 'cnt_wot' => 2],
        2 => (object) ['team_id' => 2, 'name' => 'Alpha & Beta', 'sum_points' => 3, 'cnt_wot' => 0],
        3 => (object) ['team_id' => 3, 'name' => 'Mid', 'sum_points' => 9, 'cnt_wot' => 1],
    ];
    $calculator->teams = $teams;
    $byName = $calculator->getCurrentRanking(['pointsdesc'])[0];
    check(array_keys($byName) === [2, 3, 1], 'Name sort did not affect display ordering.');
    check($byName[1]->rank === 1 && $byName[3]->rank === 1 && $byName[2]->rank === 2, 'Display sort changed competition ranks.');
    $input->order = 'wot';
    $input->dir = 'DESC';
    check(array_keys($calculator->getCurrentRanking(['pointsdesc'])[0]) === [1, 3, 2], 'Overtime column sort failed.');
    $input->order = 'rank';
    $input->dir = 'DESC';
    $reverse = $calculator->getCurrentRanking(['pointsdesc'])[0];
    check(array_key_first($reverse) === 2 && $reverse[2]->rank === 2, 'Rank sort is not independent of rank calculation.');

    final class ViewFixture {
        public array $current = [];
        public array $teams = [];
        public array $colors = [['from' => 1, 'to' => 1, 'color' => '#abc', 'description' => 'Top']];
        public array $previousRanking = [];
        public array $tableconfig = [];
        public array $overallconfig = [];
        public ?object $project = null;
        public int $division = 0;
        public int $databaseSelector = 1;
        public object $input;
        public object $uri;
        /** Escape HTML like a Joomla view. */
        public function escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
        /** Render a permitted production partial in this view's scope. */
        public function render(string $part): string {
            ob_start();
            require dirname(__DIR__, 2) . '/site/tmpl/rankingalltime/default_' . $part . '.php';
            return (string) ob_get_clean();
        }
    }
    $view = new ViewFixture();
    $view->input = $input;
    $view->uri = new UriFixture();
    $view->current = $byName;
    foreach ($teams as $id => $team) {
        $view->teams[$id] = (object) ((array) $team + ['id' => $id, 'project_id' => 8, 'season_id' => 4, 'projectteamid' => 30 + $id]);
    }
    $view->tableconfig = [
        'ordered_columns' => 'PLAYED,POINTS,START,UNKNOWN', 'ordered_columns_names' => 'Pl,Pts,Start,<Custom>',
        'use_background_row_color' => 1, 'show_logo_small_table' => 'no_logo', 'last_ranking' => 0,
        'column_sorting' => 1, 'show_info_link' => 1, 'show_team_link' => 1,
    ];
    $rows = $view->render('rankingrows');
    preg_match_all('/<tr>(.*?)<\/tr>/s', $rows, $matches);
    check(count($matches[1]) === 3, 'Unexpected number of rows.');
    check(!str_contains($matches[1][0], '--bs-table-bg:#abc;'), 'Color followed display order instead of rank.');
    check(preg_match_all('/<td[^>]*--bs-table-bg:#abc;/', $matches[1][1]) === 6, 'Whole-row ranking color did not reach every cell.');
    check(str_contains($rows, '<details class="jsm-team-actions">') && str_contains($rows, 'view=roster'), 'Native team navigation is absent.');
    check(str_contains($rows, 's=4') && str_contains($rows, 'ptid=32') && str_contains($rows, 'cfg_which_database=1'), 'Historical team route lost its context.');
    check(str_contains($rows, 'Alpha &amp; Beta') && !str_contains($rows, 'javascript:'), 'Unsafe or legacy team markup.');
    $headers = $view->render('rankingheading');
    check(preg_match_all('/<th scope="col"/', $headers) === 6 && str_contains($headers, '&lt;Custom&gt;'), 'Header count or escaping differs from body.');
    check(str_contains($headers, 'l=9') && str_contains($headers, 'points=3%2C1%2C0'), 'Sort link lost league or point settings.');
    $view->tableconfig['use_background_row_color'] = 0;
    $rows = $view->render('rankingrows');
    check(preg_match_all('/<td[^>]*--bs-table-bg:#abc;/', $rows) === 2, 'Rank-only mode colored other cells.');
    check(str_contains($view->render('colorlegend'), 'background:#abc'), 'Legend does not reuse the table color.');
    $view->tableconfig['show_colors_legend'] = 0;
    check(trim($view->render('colorlegend')) === '', 'Disabled legend still appeared.');
    check(RankingPresentationHelper::safeColor('#12345') === '', 'Invalid hex CSS color accepted.');
    echo "All-time ranking display and stable ranks: OK\n";
}
