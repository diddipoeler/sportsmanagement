<?php
/**
 * Verify native importer and geocoding classes and native calendar classes.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);
define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
$admin = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Legacy\\';
$site = 'Diddipoeler\\Component\\SportsManagement\\Site\\Legacy\\';

// Load the actual namespaced implementations, independently of any old helper file.
foreach ([
    'admin/src/Legacy/Xml/SportsManagementLegacyXmlParser.php' => $admin . 'Xml\\SportsManagementLegacyXmlParser',
    'admin/src/Legacy/Xml/XMLTag.php' => $admin . 'Xml\\XMLTag',
    'admin/src/Legacy/Xml/SportsManagementLegacyPhp5XmlParser.php' => $admin . 'Xml\\SportsManagementLegacyPhp5XmlParser',
    'admin/src/Legacy/Scheduling/RRobin.php' => $admin . 'Scheduling\\RRobin',
    'admin/src/Legacy/Scheduling/RoundRobin.php' => $admin . 'Scheduling\\RoundRobin',
    'admin/src/Legacy/Xml/SofeeXmlParser.php' => $admin . 'Xml\\SofeeXmlParser',
    'admin/src/Legacy/Diagnostics/TVarDumper.php' => $admin . 'Diagnostics\\TVarDumper',
    'admin/src/Legacy/Calendar/CalendarEvent.php' => $admin . 'Calendar\\CalendarEvent',
    'admin/src/Legacy/Calendar/IcalRecurrenceParser.php' => $admin . 'Calendar\\IcalRecurrenceParser',
    'admin/src/Helper/CsvParser.php' => 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Helper\\CsvParser',
    'admin/src/Legacy/Calendar/IcalParser.php' => $admin . 'Calendar\\IcalParser',
    'admin/src/Legacy/Csv/ParseCsv.php' => $admin . 'Csv\\ParseCsv',
    'site/src/Legacy/Geocoding/JSMsimpleGMapGeocoder.php' => $site . 'Geocoding\\JSMsimpleGMapGeocoder',
] as $entry => $native) {
    require_once $root . '/' . $entry;
    if (!class_exists($native, false) || (new ReflectionClass($native))->getName() !== $native) {
        throw new RuntimeException('Incorrect native importer class: ' . $native);
    }
}
$eventClass = $admin . 'Calendar\\CalendarEvent';
$event = new $eventClass(['summary' => '<test>']);
if (!str_contains($event->printData(), '&lt;test&gt;')) {
    throw new RuntimeException('Calendar event escaping changed.');
}
echo "Thirteen native importer and calendar classes verified.\n";
