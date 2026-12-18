<?php
/**
 * Verify migrated importer and geocoding classes retain their legacy aliases.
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

foreach ([
    'admin/helpers/Event.php' => ['Event' => $admin . 'Calendar\\CalendarEvent'],
    'admin/helpers/ical.php' => ['ical' => $admin . 'Calendar\\IcalParser'],
    'admin/helpers/icaljsm.php' => ['icaljsm' => $admin . 'Calendar\\IcalRecurrenceParser'],
    'admin/helpers/XMLParser.class.php' => ['SportsManagementLegacyXmlParser' => $admin . 'Xml\\SportsManagementLegacyXmlParser'],
    'admin/helpers/parser_php5.php' => [
        'SportsManagementLegacyPhp5XmlParser' => $admin . 'Xml\\SportsManagementLegacyPhp5XmlParser',
        'XMLTag' => $admin . 'Xml\\XMLTag',
    ],
    'admin/helpers/RRobin.class.php' => ['RRobin' => $admin . 'Scheduling\\RRobin'],
    'admin/helpers/class.roundrobin.php' => ['roundrobin' => $admin . 'Scheduling\\RoundRobin'],
    'admin/helpers/SofeeXmlParser.php' => ['SofeeXmlParser' => $admin . 'Xml\\SofeeXmlParser'],
    'admin/helpers/TVarDumper.php' => ['TVarDumper' => $admin . 'Diagnostics\\TVarDumper'],
    'admin/helpers/parsecsv.lib.php' => ['parseCSV' => $admin . 'Csv\\ParseCsv'],
    'site/helpers/simpleGMapGeocoder.php' => ['JSMsimpleGMapGeocoder' => $site . 'Geocoding\\JSMsimpleGMapGeocoder'],
] as $entry => $aliases) {
    require $root . '/' . $entry;
    require $root . '/' . $entry;
    foreach ($aliases as $alias => $native) {
        if ((new ReflectionClass($alias))->getName() !== $native) {
            throw new RuntimeException('Incorrect historical importer alias: ' . $alias);
        }
    }
}
$event = new Event(['summary' => '<test>']);
if (!str_contains($event->printData(), '&lt;test&gt;')) {
    throw new RuntimeException('Calendar event escaping changed.');
}
echo "Twelve helper aliases verified.\n";
