<?php
/**
 * Verify player profile routing and event rendering in the shared match trait.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Router {
    final class Route {
        /** Retain the query route for assertions without a Joomla router instance. */
        public static function _($url, $xhtml = true) { return $url; }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Encode the native route helper parameters in the fixture. */
        public static function buildQuery($parts) { return http_build_query($parts); }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Render a link preserving already escaped player name markup. */
        public static function link($url, $name) { return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $name . '</a>'; }
        /** Supply representative substitution icons without loading Joomla assets. */
        public static function image($url, $alt, $attributes) { return '<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'; }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Return the requested language key in this isolated fixture. */
        public static function _($key) { return $key; }
    }
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    define('JPATH_SITE', $root);
    require $root . '/site/src/Helper/SiteRouteHelper.php';
    require $root . '/site/src/Service/MatchNameFormatter.php';
    require $root . '/site/src/Service/SiteModelFactory.php';
    require $root . '/site/src/Service/MatchPictureResolver.php';
    require $root . '/site/src/Service/MatchTimelineFormatter.php';
    require $root . '/site/src/Service/MatchTooltipFormatter.php';
    require $root . '/site/src/View/Matchreport/MatchReportPresentationTrait.php';
    $view = new class {
        use \Diddipoeler\Component\SportsManagement\Site\View\Matchreport\MatchReportPresentationTrait;
        public $input;
        public $project;
        public $match;
        public array $config = [];
        public array $matchevents = [];
    };
    $view->input = new class {
        public mixed $database = '0001';
        /** Supply the raw database option for validated presentation routing. */
        public function get($key, $default, $filter) {
            if ($key !== 'cfg_which_database' || $filter !== 'raw') {
                throw new RuntimeException('Unexpected selector input.');
            }
            return $this->database;
        }
        /** Supply the season, refusing filtered database-mode coercion. */
        public function getInt($key, $default = 0) {
            if ($key === 'cfg_which_database') {
                throw new RuntimeException('Database mode was coerced by integer input.');
            }
            return $key === 's' ? 8 : $default;
        }
    };
    $view->project = (object) ['id' => 4, 'slug' => '4:liga', 'fav_team' => '7', 'fs_sport_type_name' => 'soccer'];
    $view->config = ['name_format' => 3, 'event_link_player' => 1, 'show_event_notice' => 1, 'show_event_minute' => 1, 'show_player_profile_link' => 2];
    $event = (object) ['event_type_id' => 2, 'ptid' => 11, 'event_time' => 12,
        'firstname1' => '<Tom>', 'lastname1' => 'Müller', 'playerid' => 9, 'team_id' => 7, 'notice' => '<note>'];
    $view->matchevents = [$event];
    $html = $view->showEvents(2, 11);
    if (!str_contains($html, 'cfg_which_database=1&amp;s=8&amp;p=4%3Aliga&amp;tid=7&amp;pid=9')
        || !str_contains($html, '&lt;Tom&gt; Müller') || !str_contains($html, '&lt;note&gt;')
        || str_contains($html, '<Tom>') || $view->showEvents(2, 12) !== '') {
        throw new RuntimeException('Unexpected event rendering or route.');
    }
    foreach (['1junk', true, 1.0, [], 2] as $invalid) {
        $view->input->database = $invalid;
        if (!str_contains($view->showEvents(2, 11), 'cfg_which_database=0&amp;')) {
            throw new RuntimeException('Invalid route database option activated the alternate database.');
        }
    }
    $view->input->database = '0001';
    $event->playerid = '9junk';
    if (str_contains($view->showEvents(2, 11), '<a ')) {
        throw new RuntimeException('Invalid player ID linked.');
    }
    $sub = (object) ['in_out_time' => 12, 'team_id' => 7, 'firstname' => 'Tom',
        'lastname' => 'Müller', 'person_id' => 9, 'out_firstname' => 'Max', 'out_lastname' => 'Meier', 'out_person_id' => 10];
    $html = $view->showSubstitution($sub);
    if (substr_count($html, '<a ') !== 2 || !str_contains($html, 'pid=10') || !str_contains($html, 'pid=9')) {
        throw new RuntimeException('Favorite team substitution links missing.');
    }
    $sub->team_id = 6;
    if (str_contains($view->showSubstitution($sub), '<a ')) {
        throw new RuntimeException('Non-favorite team was linked.');
    }
    $view->project->game_regular_time = 90;
    $view->match = (object) ['match_result_type' => 0];
    $view->config['use_tabs_events'] = 2;
    $event->event_id = 17;
    $type = (object) ['name' => 'Goal', 'icon' => 'images/goal.png'];
    $timeline = $view->_formatTimelineEvent($event, $type, 'Tom', '', 'Müller', '', 1);
    if (!str_contains($timeline, 'href="#event-17"') || !str_contains($timeline, 'top: -25px;')
        || str_contains($timeline, 'onclick=') || substr_count($timeline, '<img ') !== 1) {
        throw new RuntimeException('Timeline navigation is not a native anchor.');
    }
    $view->config['use_tabs_events'] = 1;
    if (str_contains($view->_formatTimelineEvent($event, $type, 'Tom', '', 'Müller', ''), '<a ')) {
        throw new RuntimeException('Non-ticker timeline event was linked.');
    }
    echo "Match presentation and native player routing passed.\n";
}
