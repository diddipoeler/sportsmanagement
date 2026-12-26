<?php
/**
 * Exercise native calendar bootstrap and retained compatibility entry points.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarBootstrap;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarDate;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarFunctions;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarRenderer;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarRuntime;

define('_JEXEC', 1);
$base = dirname(__DIR__, 2) . '/modules/mod_sportsmanagement_calendar';
$legacy = [
    $base . '/calendarClass.php',
    $base . '/calendarFunctions.php',
    $base . '/connectors/calendarRuntime_j5.php',
];
$legacyFirst = in_array('--legacy-first', $argv, true);
if ($legacyFirst) {
    foreach ($legacy as $entry) {
        require_once $entry;
    }
}
require $base . '/src/Runtime/CalendarBootstrap.php';
CalendarBootstrap::register();
CalendarBootstrap::register();
if (!$legacyFirst) {
    foreach ($legacy as $entry) {
        if (in_array(realpath($entry), get_included_files(), true)) {
            throw new RuntimeException('Native calendar bootstrap loaded a historical entry: ' . $entry);
        }
    }
}
foreach ([
    'PHPCalendar' => CalendarRenderer::class,
    'JSMCalendar' => CalendarRuntime::class,
    'modJSMCalendarHelperDate' => CalendarDate::class,
] as $alias => $native) {
    if (!class_exists($alias, false) || (new ReflectionClass($alias))->getName() !== $native) {
        throw new RuntimeException('Incorrect calendar alias: ' . $alias);
    }
}
if (get_parent_class(CalendarRuntime::class) !== CalendarRenderer::class
    || getMonthList(2) !== CalendarFunctions::monthList(2)
    || getYearList(2026) !== CalendarFunctions::yearList(2026)
    || getEvents('2026-01-15') !== CalendarFunctions::events('2026-01-15')
    || !function_exists('getCalender')) {
    throw new RuntimeException('Native calendar compatibility is incomplete.');
}
CalendarRuntime::$matches = [['date' => '2026-01-15']];
if (JSMCalendar::$matches !== CalendarRuntime::$matches) {
    throw new RuntimeException('Calendar alias lost shared connector state.');
}
// Compatibility entry points can also be opened after the native bootstrap.
foreach ($legacy as $entry) {
    require_once $entry;
}
echo "Calendar native bootstrap and compatibility passed.\n";
