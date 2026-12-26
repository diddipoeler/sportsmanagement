<?php
/**
 * Exercise native calendar bootstrap and retained compatibility entry points.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\CalendarConnectorLoader;
use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\SportsmanagementConnector;
use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\JEventsConnector;
use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\LivescoreConnector;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarBootstrap;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarDate;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarFunctions;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarRenderer;
use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarRuntime;

define('_JEXEC', 1);
require_once dirname(__DIR__, 2) . '/site/src/Service/SportsManagementSiteApplicationResolver.php';
$base = dirname(__DIR__, 2) . '/modules/mod_sportsmanagement_calendar';
$legacy = [
    $base . '/calendarClass.php',
    $base . '/calendarFunctions.php',
    $base . '/connectors/calendarRuntime_j5.php',
    $base . '/connectors/sportsmanagement_j5.php',
    $base . '/connectors/jevents_j5.php',
    $base . '/connectors/livescore_j5.php',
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
require_once $base . '/src/Connector/CalendarConnectorLoader.php';
CalendarConnectorLoader::load(SportsmanagementConnector::class);
if (!$legacyFirst && (class_exists(JEventsConnector::class, false) || class_exists(LivescoreConnector::class, false))) {
    throw new RuntimeException('Calendar loaded an optional provider eagerly.');
}
CalendarConnectorLoader::load(JEventsConnector::class);
CalendarConnectorLoader::load(LivescoreConnector::class);
CalendarConnectorLoader::load(SportsmanagementConnector::class);
foreach ([
    'SportsmanagementConnector' => SportsmanagementConnector::class,
    'JEventsConnector' => JEventsConnector::class,
    'LivescoreConnector' => LivescoreConnector::class,
] as $alias => $native) {
    if (!class_exists($alias, false) || (new ReflectionClass($alias))->getName() !== $native
        || get_parent_class($native) !== CalendarRuntime::class) {
        throw new RuntimeException('Incorrect calendar provider alias or parent: ' . $alias);
    }
}
SportsmanagementConnector::$prefix = 'alias-test';
if (\SportsmanagementConnector::$prefix !== CalendarRuntime::$prefix) {
    throw new RuntimeException('Calendar connector alias lost shared state.');
}
try {
    CalendarConnectorLoader::load('NotAConnector');
    throw new RuntimeException('Unsupported calendar connector accepted.');
} catch (InvalidArgumentException $expected) {
    // The rejection is intentional.
}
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
