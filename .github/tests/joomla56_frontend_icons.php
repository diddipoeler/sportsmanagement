<?php
/**
 * Joomla 5/6 regression test for frontend icon presentation.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;

define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
require $root . '/site/src/Helper/IconHelper.php';

/**
 * Assert an icon presentation contract.
 * @param bool $condition Assertion condition.
 * @param string $message Error on failure.
 * @return void
 */
function expectIcon(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

foreach ([
    'address' => 'map-marker-alt', 'email' => 'envelope', 'team' => 'users',
    'birthday' => 'birthday-cake', 'history' => 'history', 'report' => 'file-alt',
    'comment' => 'comment-alt', 'filter' => 'filter',
] as $name => $symbol) {
    $html = IconHelper::label($name, 'A & B');
    expectIcon(str_contains($html, 'fa-' . $symbol . ' fa-fw') && str_contains($html, 'aria-hidden="true"')
        && str_contains($html, 'A &amp; B'), 'Icon or visible label missing: ' . $name);
}
expectIcon(IconHelper::icon('invalid" onclick="x') === '', 'Unexpected icon name was allowed.');
expectIcon(IconHelper::label('unknown', '<script>') === '&lt;script&gt;', 'Unknown icon lost safe fallback label.');
expectIcon(str_contains(IconHelper::icon('comment', '<comment>'), 'class="visually-hidden">&lt;comment&gt;'),
    'Icon-only commentary needs an escaped screen-reader label.');
foreach (['Clubinfo', 'Teaminfo', 'Roster', 'Player', 'Clubplan', 'Matchreport'] as $name) {
    $view = file_get_contents($root . '/site/src/View/' . $name . '/HtmlView.php');
    expectIcon(str_contains($view, "useStyle('fontawesome')"), 'Missing local Font Awesome in ' . $name);
}
foreach ([
    'site/tmpl/clubinfo/default_clubinfo.php',
    'site/tmpl/teaminfo/default_teaminfo.php',
    'site/tmpl/teaminfo/default_teamseasons.php',
    'site/tmpl/roster/default_players.php',
    'site/tmpl/roster/default_players_small_bore_rifle.php',
    'site/tmpl/roster/default_players_card.php',
    'site/tmpl/roster/default_players_johncage.php',
    'site/tmpl/roster/default_staff.php',
    'site/tmpl/roster/default_staff_card.php',
    'site/tmpl/roster/default_staff_johncage.php',
    'site/tmpl/roster/default_person_player.php',
    'site/tmpl/player/default_info.php',
    'site/tmpl/player/default_playercareer.php',
    'site/tmpl/clubplan/default_datenav.php',
    'site/tmpl/clubplan/default_matches.php',
    'site/tmpl/clubplan/default_matches_sorted_by_date.php',
    'site/tmpl/matchreport/default_details.php',
    'site/tmpl/matchreport/default_commentary.php',
    'site/tmpl/matchreport/default_events_ticker.php',
    'site/tmpl/roster/default_players_tabletennis.php',
] as $path) {
    $template = file_get_contents($root . '/' . $path);
    expectIcon(str_contains($template, 'IconHelper::'), 'Missing template icon: ' . $path);
}
$filter = file_get_contents($root . '/site/tmpl/clubplan/default_datenav.php');
expectIcon(str_contains($filter, 'name="reload View"') && str_contains($filter, "HTMLHelper::_('form.token')"),
    'Date filter submission or CSRF token changed.');
$seasons = file_get_contents($root . '/site/tmpl/teaminfo/default_teamseasons.php');
foreach (['roster', 'results', 'ranking'] as $view) {
    expectIcon(str_contains($seasons, "SiteRouteHelper::view('" . $view . "',"), 'Season navigation missing: ' . $view);
}
$ticker = file_get_contents($root . '/site/tmpl/matchreport/default_events_ticker.php');
expectIcon(!str_contains($ticker, 'discuss.gif') && str_contains($ticker, '$pic_out') && str_contains($ticker, '$pic_in'),
    'Comment icon or sport-specific substitution images changed.');
echo "Frontend icon presentation and view contracts passed.\n";
