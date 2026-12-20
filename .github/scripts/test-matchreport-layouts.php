<?php
/**
 * Verify the native match report layout paths and repeatable event ordering.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
require $root . '/site/src/Service/MatchReportEventOrder.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportEventOrder;

$legacy = glob($root . '/site/views/matchreport/tmpl/*.php');
if (count($legacy) !== 27) {
    throw new RuntimeException('Unexpected number of compatibility layouts.');
}

foreach ($legacy as $path) {
    $file = basename($path);
    $expected = "require JPATH_SITE . '/components/com_sportsmanagement/tmpl/matchreport/" . $file . "';";
    $source = file_get_contents($path);
    if (!str_contains($source, $expected) || !str_contains($source, "defined('_JEXEC')")
        || str_contains($source, '?>') || !is_file($root . '/site/tmpl/matchreport/' . $file)) {
        throw new RuntimeException('Invalid native layout bridge: ' . $file);
    }
}

$late = (object) ['event_time' => '90+2'];
$early = (object) ['event_time' => 2];
$equal = (object) ['event_time' => 45];
$sub = (object) ['in_out_time' => '45'];
$input = [$late, $equal, $early, $sub];
if (MatchReportEventOrder::ordered($input) !== [$early, $equal, $sub, $late]
    || MatchReportEventOrder::ordered($input, true) !== [$late, $equal, $sub, $early]
    || MatchReportEventOrder::ordered([$early, null, $sub]) !== [$early, $sub]
    || $input !== [$late, $equal, $early, $sub] || property_exists($early, 'in_out_time')) {
    throw new RuntimeException('Unexpected match event sorting or mutation.');
}
$ticker = file_get_contents($root . '/site/tmpl/matchreport/default_events_ticker.php');
$tabs = file_get_contents($root . '/site/tmpl/matchreport/default_events_tabs.php');
if (str_contains($ticker, 'function compareMatchEventsSubs') || str_contains($ticker, '$me->in_out_time =')
    || !str_contains($tabs, "HTMLHelper::_('bootstrap.tab')") || !str_contains($tabs, 'show active')
    || str_contains($tabs, 'version_compare(JVERSION')) {
    throw new RuntimeException('Legacy event rendering returned.');
}
echo "All 27 compatibility layouts and event ordering passed.\n";
