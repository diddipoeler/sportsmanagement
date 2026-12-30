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
    'search' => 'search', 'clear' => 'times', 'league' => 'trophy',
    'image' => 'image', 'published' => 'check', 'unpublished' => 'times',
] as $name => $symbol) {
    $html = IconHelper::label($name, 'A & B');
    expectIcon(str_contains($html, 'fa-' . $symbol . ' fa-fw') && str_contains($html, 'aria-hidden="true"')
        && str_contains($html, 'A &amp; B'), 'Icon or visible label missing: ' . $name);
}
expectIcon(IconHelper::icon('invalid" onclick="x') === '', 'Unexpected icon name was allowed.');
expectIcon(IconHelper::label('unknown', '<script>') === '&lt;script&gt;', 'Unknown icon lost safe fallback label.');
expectIcon(str_contains(IconHelper::icon('comment', '<comment>'), 'class="visually-hidden">&lt;comment&gt;'),
    'Icon-only commentary needs an escaped screen-reader label.');
foreach (['Clubinfo', 'Teaminfo', 'Roster', 'Player', 'Clubplan', 'Matchreport',
    'Stats', 'Teamstats', 'Statsrankingteams', 'Curve', 'Hitlist', 'Nextmatch', 'Rosteralltime', 'Event', 'Resultsranking', 'Rankingmatrix', 'Resultsmatrix', 'Resultsrankingmatrix', 'Matrix',
    'Allclubs', 'Allteams', 'Allpersons', 'Allprojects', 'Allleagues', 'Allplaygrounds', 'Staff', 'Referee', 'Referees', 'Playground', 'Clubs', 'Teams', 'Allprojectrounds', 'Leaguechampionoverview',
    'Jltournamenttree', 'Tournamentbracket', 'Teamstree', 'Treetonode',
    'Eventsranking', 'Rankingalltime', 'Rankingplayerbillard', 'Statsranking', 'Teamplan', 'Rivals', 'Sishandball'] as $name) {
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
    'site/tmpl/stats/default_stats.php',
    'site/tmpl/stats/default_attendance_stats.php',
    'site/tmpl/teamstats/default_stats.php',
    'site/tmpl/teamstats/default_attendance_stats.php',
    'site/tmpl/statsrankingteams/default_stats.php',
    'site/tmpl/curve/default_sectionheader.php',
    'site/tmpl/hitlist/default_items.php',
    'site/tmpl/nextmatch/default_details.php',
    'site/tmpl/nextmatch/default_stats.php',
    'site/tmpl/rosteralltime/default_players.php',
    'site/tmpl/rosteralltime/default_players_tab.php',
    'site/tmpl/event/default.php',
    'site/tmpl/resultsranking/default.php',
    'site/tmpl/resultsmatrix/default.php',
    'site/tmpl/resultsrankingmatrix/default.php',
    'site/tmpl/rankingmatrix/default.php',
    'site/tmpl/matrix/default.php',
    'site/tmpl/allclubs/default.php',
    'site/tmpl/allclubs/default_items.php',
    'site/tmpl/allteams/default.php',
    'site/tmpl/allteams/default_items.php',
    'site/tmpl/allpersons/default.php',
    'site/tmpl/allpersons/default_items.php',
    'site/tmpl/allprojects/default.php',
    'site/tmpl/allprojects/default_items.php',
    'site/tmpl/allleagues/default.php',
    'site/tmpl/allleagues/default_items.php',
    'site/tmpl/allplaygrounds/default.php',
    'site/tmpl/allplaygrounds/default_items.php',
    'site/tmpl/staff/default_info.php',
    'site/tmpl/referee/default_info.php',
    'site/tmpl/staff/default_career.php',
    'site/tmpl/referee/default_career.php',
    'site/tmpl/playground/default_playground.php',
    'site/tmpl/playground/default_teams.php',
    'site/tmpl/clubs/default_clubs.php',
    'site/tmpl/teams/default_teams.php',
    'site/tmpl/referees/default_referees.php',
    'site/tmpl/leaguechampionoverview/default.php',
    'site/tmpl/allprojectrounds/default_results_all.php',
    'site/tmpl/predictionheading/default_predictionheading.php',
    'site/tmpl/predictionentry/default_view_tippentry_do.php',
    'site/tmpl/predictionentry/default_view_not_member.php',
    'site/tmpl/predictionentry/default_view_tippentry_done.php',
    'site/tmpl/predictionranking/default_ranking.php',
    'site/tmpl/predictionresults/default_results.php',
    'site/tmpl/predictionresults/default_show_help.php',
    'site/tmpl/predictionrules/default_info.php',
    'site/tmpl/predictionuser/edit.php',
    'site/tmpl/predictionuser/default_rankflashchart.php',
    'site/tmpl/predictionuser/default_pointsflashchart.php',
    'site/tmpl/predictionusers/default_rankflashchart.php',
    'site/tmpl/predictionusers/default_pointsflashchart.php',
    'site/tmpl/predictionusers/default_info.php',
    'site/tmpl/predictionusers/default.php',
    'site/tmpl/predictionuser/default.php',
    'site/tmpl/jltournamenttree/default.php',
    'site/tmpl/tournamentbracket/default.php',
    'site/tmpl/treetonode/default_treetonode.php',
    'site/tmpl/teamstree/default.php',
    'site/tmpl/eventsranking/default_eventsrank.php',
    'site/tmpl/statsranking/default_stats.php',
    'site/tmpl/rivals/default_rivals.php',
    'site/tmpl/teamplan/default_matches_native.php',
    'site/tmpl/rankingalltime/default_rankingheading.php',
    'site/tmpl/rankingalltime/default_rankingnav.php',
    'site/tmpl/teamplan/default.php',
    'site/tmpl/teamplan/default_sectionheader.php',
    'site/tmpl/rankingplayerbillard/default.php',
    'site/tmpl/uefawertung/default.php',
    'site/tmpl/billardlivegames/default.php',
    'site/tmpl/sishandball/default.php',
    'site/tmpl/globalviews/default_backbutton.php',
    'site/tmpl/globalviews/default_projectnavigation.php',
    'site/tmpl/globalviews/default_projectheading.php',
    'site/tmpl/globalviews/default_footer.php',
    'site/tmpl/globalviews/default_jsm_tips.php',
    'site/tmpl/globalviews/default_jsm_warnings.php',
    'site/tmpl/globalviews/default_jsm_notes.php',
    'site/tmpl/globalviews/default_googlemap.php',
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
foreach (['matrix' => 'table', 'print' => 'print', 'excel' => 'file-excel', 'curve' => 'chart-line'] as $name => $symbol) {
    expectIcon(str_contains(IconHelper::label($name, 'Export & more'), 'fa-' . $symbol)
        && str_contains(IconHelper::label($name, 'Export & more'), 'Export &amp; more'), 'Competition icon missing.');
}
foreach (['allclubs', 'allteams', 'allpersons', 'allprojects', 'allleagues', 'allplaygrounds'] as $directory) {
    $filter = file_get_contents($root . '/site/tmpl/' . $directory . '/default.php');
    expectIcon(str_contains($filter, "IconHelper::label('search',") && str_contains($filter, "IconHelper::label('clear',")
        && str_contains($filter, 'type="submit"') && str_contains($filter, 'btn-outline-secondary'),
        'Directory filter presentation changed: ' . $directory);
}
$exports = file_get_contents($root . '/site/tmpl/allprojectrounds/default_results_all.php');
expectIcon(str_contains($exports, "downpdf('allprojectrounds')") && str_contains($exports, "downexcel('allprojectrounds')"),
    'Round export actions changed.');
$predictionView = file_get_contents($root . '/site/src/View/SportsManagementPredictionHtmlView.php');
expectIcon(str_contains($predictionView, "useStyle('fontawesome')"), 'Prediction asset missing.');
foreach (['edit' => 'edit', 'save' => 'save', 'rules' => 'book', 'joker' => 'star', 'bracket' => 'sitemap', 'settings' => 'sliders-h', 'folder' => 'folder-open'] as $name => $symbol) {
    expectIcon(str_contains(IconHelper::icon($name, 'A & B'), 'fa-' . $symbol)
        && str_contains(IconHelper::icon($name, 'A & B'), 'A &amp; B'), 'Missing tournament or prediction icon.');
}
foreach (['predictionentry/default_view_tippentry_do.php' => ['predictionentry.addtipp'],
          'predictionentry/default_view_not_member.php' => ['predictionentry.register'],
          'predictionuser/edit.php' => ['predictionuser.save', 'predictionuser.cancel']] as $path => $tasks) {
    $form = file_get_contents($root . '/site/tmpl/' . $path);
    foreach ($tasks as $task) {
        expectIcon(str_contains($form, 'value="' . $task . '"'), 'Prediction form task changed: ' . $task);
    }
    expectIcon(str_contains($form, "HTMLHelper::_('form.token')"), 'Missing prediction CSRF token: ' . $path);
}
$tree = file_get_contents($root . '/site/tmpl/teamstree/default.php');
expectIcon(str_contains($tree, 'data-bs-toggle="collapse"') && str_contains($tree, 'collapse show'), 'Bootstrap 5 tree collapse contract missing.');
$link = file_get_contents($root . '/site/tmpl/treetonode/default_treetonode.php');
expectIcon(str_contains($link, "SiteRouteHelper::view('matchreport'") && !str_contains($link, 'history-icon-png--21.png'), 'Tournament match report link changed.');
foreach (['pdf' => 'file-pdf', 'help' => 'question-circle', 'info' => 'info-circle',
          'warning' => 'exclamation-triangle', 'tip' => 'lightbulb', 'draw' => 'equals'] as $name => $symbol) {
    expectIcon(str_contains(IconHelper::icon($name, 'A & B'), 'fa-' . $symbol)
        && str_contains(IconHelper::icon($name, 'A & B'), 'A &amp; B'), 'Missing shared icon.');
}
$base = file_get_contents($root . '/site/src/View/SportsManagementHtmlView.php');
expectIcon(str_contains($base, "useStyle('fontawesome')") && str_contains($base, 'if (!$document instanceof HtmlDocument)'),
    'Shared asset must be enabled only on HTML documents.');
$teamplan = file_get_contents($root . '/site/tmpl/teamplan/default.php');
expectIcon(str_contains($teamplan, 'id="exportButton"') && str_contains($teamplan, 'id="btnPrint"')
    && str_contains($teamplan, "loadTemplate('matches_native')"), 'Native team plan export or layout changed.');
$nav = file_get_contents($root . '/site/tmpl/rankingalltime/default_rankingnav.php');
expectIcon(str_contains($nav, 'name="reload View"') && str_contains($nav, "HTMLHelper::_('form.token')"), 'All-time ranking filter changed.');
$matchHelper = file_get_contents($root . '/site/src/Helper/TeamplanMatchPresentationHelper.php');
expectIcon(str_contains($matchHelper, "SiteRouteHelper::view('nextmatch'") && str_contains($matchHelper, 'HTMLHelper::image($image,')
    && !str_contains($matchHelper, 'history-icon-png--21.png'), 'Existing match routes or configured report images changed.');
echo "Frontend icon presentation and view contracts passed.\n";
