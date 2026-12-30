<?php
/**
 * Verify standard prediction presentation does not need global helper aliases.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Router {
    final class Route {
        public static function _(string $url, bool $xhtml = true): string {
            return $xhtml ? htmlspecialchars($url, ENT_QUOTES, 'UTF-8') : $url;
        }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        public static function buildQuery(array $params): string {
            return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
        public static function root(): string { return 'https://example.test/'; }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key; }
        public static function sprintf(string $key, mixed ...$args): string {
            return $key . ' ' . implode(' ', $args);
        }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        public static function _(string $key, mixed ...$args): mixed {
            return match ($key) {
                'select.option' => (object) ['value' => $args[0], 'text' => $args[1]],
                'select.genericlist' => '<select></select>',
                'form.token' => '<input name="fixture_token" value="1">',
                'behavior.keepalive' => '',
                default => throw new \RuntimeException('Unexpected HTML helper: ' . $key),
            };
        }
        public static function link(string $url, string $text, array $attributes = []): string {
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $text . '</a>';
        }
        public static function image(string $src, string $alt, array $attributes = []): string {
            return '<img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="'
                . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '">';
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    // The safe renderer has its own database regression test. Record delegation
    // without requiring a live Joomla installation or a country table here.
    final class CountryPresentationHelper {
        public static array $calls = [];
        public static function flag(string $code): string {
            self::$calls[] = $code;
            return $code === 'DEU' ? '<span class="fi fi-de"></span>' : '';
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\View {
    abstract class SportsManagementPredictionHtmlView {
        public int $predictionGameID = 15;
        public int $predictionMemberID = 17;
        public int $projectID = 22;
        public int $roundID = 31;
        public int $predictionGroupID = 7;
        public int $databaseSelector = 1;
        public object $predictionMember;
        public object $predictionGame;
        public array $config = [];
        public array $lists = [];
        public bool $showediticon = true;
        public bool $allowedAdmin = true;
        public function getName(): string { return 'predictionusers'; }
        public function renderFile(string $file): string {
            ob_start();
            try {
                require $file;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
    use Diddipoeler\Component\SportsManagement\Site\Helper\PredictionRouteHelper;
    use Diddipoeler\Component\SportsManagement\Site\View\Predictionresults\HtmlView as ResultsView;
    use Diddipoeler\Component\SportsManagement\Site\View\Predictionusers\HtmlView as UsersView;
    use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementPredictionHtmlView;

    define('_JEXEC', 1);
    define('JPATH_ROOT', dirname(__DIR__, 2));

    foreach (['SiteRouteHelper', 'PredictionRouteHelper', 'PersonProfileRouteHelper', 'IconHelper'] as $name) {
        require JPATH_ROOT . '/site/src/Helper/' . $name . '.php';
    }
    require JPATH_ROOT . '/site/src/View/Predictionresults/HtmlView.php';
    require JPATH_ROOT . '/site/src/View/Predictionusers/HtmlView.php';

    function expect(bool $condition, string $description): void {
        if (!$condition) {
            throw new \RuntimeException($description);
        }
    }

    function params(string $url): array {
        parse_str((string) parse_url(html_entity_decode($url, ENT_QUOTES, 'UTF-8'), PHP_URL_QUERY), $result);
        return $result;
    }

    function links(string $html): array {
        preg_match_all('/href="([^"]+)"/', $html, $matches);
        return array_map('params', $matches[1]);
    }

    function hasContext(array $route): bool {
        return ($route['prediction_id'] ?? null) === '15'
            && ($route['pj'] ?? null) === '22'
            && ($route['r'] ?? null) === '31'
            && ($route['pggroup'] ?? null) === '7'
            && ($route['cfg_which_database'] ?? null) === '1';
    }

    $results = new ResultsView();
    $results->config = ['link_name_to' => 1, 'show_logo_small_overview' => 'country_flag'];
    $member = (object) ['id' => 17, 'pmID' => '17:member', 'aliasName' => 'Name <&>', 'show_profile' => 1, 'user_id' => 91];
    $row = ['member' => $member, 'pmID' => 17];
    $html = $results->memberName($row);
    expect(str_contains($html, 'Name &lt;&amp;&gt;') && count(links($html)) === 1, 'Public name needs an escaped native profile link.');
    $profile = links($html)[0];
    expect(hasContext($profile) && $profile['view'] === 'predictionusers' && $profile['uid'] === '17', 'Results profile lost game/project/round/group/database context.');
    $member->show_profile = 0;
    expect(links($results->memberName($row)) === [], 'Hidden profile must not link to details.');
    $results->currentPredictionMemberID = 17;
    expect(count(links($results->memberName($row))) === 1, 'Own profile must remain available.');
    expect($results->teamVisual((object) ['homeCountry' => 'DEU'], 'home') === '<span class="fi fi-de"></span>'
        && CountryPresentationHelper::$calls === ['DEU'], 'Native flag helper not called.');
    expect($results->teamVisual((object) ['awayCountry' => '<bad>'], 'away') === '&lt;bad&gt;', 'Unavailable flag fallback is not escaped.');

    $users = new UsersView();
    $users->predictionMember = $member;
    $member->name = 'Contact <&>';
    $users->config = ['show_user_profile' => 1, 'show_full_name' => 1, 'show_photo' => 1];
    expect($users->memberAvatar() === '' && links($users->memberNameLink()) === [], 'Private profile methods must not disclose image or external link.');
    $users->canViewProfile = true;
    $contact = links($users->memberNameLink())[0];
    expect($contact['option'] === 'com_contact' && $contact['id'] === '91'
        && $contact['cfg_which_database'] === '1', 'Contact link lost the database selector.');
    $users->config['show_user_profile'] = 2;
    $cbe = links($users->memberNameLink())[0];
    expect($cbe['option'] === 'com_cbe' && $cbe['user'] === '91' && $cbe['jlp'] === '15'
        && $cbe['jlpid'] === '17' && $cbe['cfg_which_database'] === '1', 'CBE link lost its numeric member or game context.');
    $users->predictionMemberID = 0;
    expect(links($users->memberNameLink()) === [], 'Incomplete CBE member must not create a route.');
    $users->predictionMemberID = 17;

    // Exercise the real heading layout with no JSMPredictionHelperRoute alias.
    $users->predictionGame = (object) ['name' => 'Prediction game'];
    $users->config = ['show_prediction_heading' => 1, 'show_prediction_button' => 1, 'show_pred_group_link' => 1];
    $users->lists['predictionMembers'] = '<select name="uid"><option value="17">Member</option></select>';
    $heading = $users->renderFile(JPATH_ROOT . '/site/tmpl/predictionheading/default_predictionheading.php');
    $headingLinks = links($heading);
    expect(count($headingLinks) === 7, 'Prediction heading lost navigation links.');
    $views = array_column($headingLinks, 'view');
    expect($views === ['predictionuser', 'predictionentry', 'predictionusers', 'predictionresults', 'predictionranking', 'predictionranking', 'predictionrules'], 'Heading targets changed.');
    foreach (array_slice($headingLinks, 0, 6) as $link) {
        expect(hasContext($link), 'Heading lost database or selection context.');
    }
    expect($headingLinks[0]['layout'] === 'edit' && $headingLinks[0]['uid'] === '17'
        && $headingLinks[1]['uid'] === '17' && $headingLinks[5]['pggrouprank'] === '1', 'Heading edit/entry/group routing changed.');
    expect($headingLinks[6]['prediction_id'] === '15' && $headingLinks[6]['cfg_which_database'] === '1', 'Rules link lost selected database.');
    expect(str_contains($heading, 'name="cfg_which_database" value="1"') && substr_count($heading, 'name="uid"') === 1,
        'Heading form must preserve DB and not submit a duplicate member selector.');
    expect(params(PredictionRouteHelper::rules(15, 99))['cfg_which_database'] === '0', 'Unsupported database leaked into rules URL.');

    // A real ranking row of another private member must not display its avatar.
    $ranking = new class extends SportsManagementPredictionHtmlView {
        public object $rankingProject;
        public array $groupOptions = [], $roundOptions = [], $projectOptions = [], $rankingRows = [];
        public int $groupRanking = 0, $fromRoundID = 0, $toRoundID = 0, $rankingType = 0;
        public mixed $pagination = null;
    };
    $ranking->predictionMember = $member;
    $ranking->rankingProject = (object) ['id' => 22];
    $ranking->lists['ranking_array'] = [];
    $ranking->config = ['table_class' => 'table', 'table_class_responsive' => 'table-responsive',
        'show_user_icon' => 1, 'show_user_icon_width' => 40, 'background_color_ranking' => '#eee', 'link_name_to' => 1,
        'show_tip_details' => 1];
    $ownAvatar = 'site/tmpl/predictionranking/default_ranking.php';
    $privateAvatar = 'site/tmpl/predictionresults/default_results.php';
    $ranking->rankingRows = [
        17 => ['rank' => 1, 'member' => (object) ['name' => 'Own', 'avatar' => $ownAvatar, 'show_profile' => 0]],
        18 => ['rank' => 2, 'member' => (object) ['name' => 'Private', 'avatar' => $privateAvatar, 'show_profile' => 0]],
    ];
    $rankingHtml = $ranking->renderFile(JPATH_ROOT . '/site/tmpl/predictionranking/default_ranking.php');
    expect(str_contains($rankingHtml, 'src="' . $ownAvatar . '"')
        && !str_contains($rankingHtml, 'src="' . $privateAvatar . '"')
        && str_contains($rankingHtml, 'placeholder_150_2.png'), 'Ranking did not protect private avatars.');
    $rankingLinks = links($rankingHtml);
    expect(count($rankingLinks) === 2, 'Own member needs profile and detail links, private member must have neither.');
    foreach ($rankingLinks as $link) {
        expect(hasContext($link) && $link['uid'] === '17', 'Ranking link lost context or disclosed private details.');
    }

    foreach ([
        'site/tmpl/predictionentry/default_view_not_member.php' => 'site/src/View/Predictionentry/tmpl/default_view_not_member.php',
        'site/tmpl/predictionusers/default_info.php' => 'site/src/View/Predictionusers/tmpl/default_info.php',
    ] as $native => $duplicate) {
        $contents = file_get_contents(JPATH_ROOT . '/' . $native);
        expect(str_contains($contents, 'name="cfg_which_database"') && str_contains($contents, 'name="pggroup"'),
            'Prediction form lost selected DB/group: ' . $native);
        $bridge = file_get_contents(JPATH_ROOT . '/' . $duplicate);
        $target = substr($native, strlen('site/'));
        expect(str_contains($bridge, "require JPATH_SITE . '/components/com_sportsmanagement/" . $target . "';"),
            'Compatibility layout does not delegate to the native implementation: ' . $duplicate);
    }
    expect(!class_exists('JSMPredictionHelperRoute', false) && !class_exists('sportsmanagementHelperRoute', false)
        && !class_exists('JSMCountries', false), 'Native views unexpectedly loaded a global helper alias.');
    echo "Native prediction presentation regression checks passed.\n";
}
