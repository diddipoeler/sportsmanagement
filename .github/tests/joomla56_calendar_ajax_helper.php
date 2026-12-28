<?php
/** com_ajax muss den Kalender-Helfer unter dem aus dem Modulnamen abgeleiteten Namen finden. */
declare(strict_types=1);

define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
require $root . '/modules/mod_sportsmanagement_calendar/src/Helper/CalendarHelper.php';
require $root . '/modules/mod_sportsmanagement_calendar/src/Helper/SportsmanagementCalendarHelper.php';

// Gleiche Ableitung wie in components/com_ajax/ajax.php.
$name = implode('', array_map('ucfirst', explode('_', 'sportsmanagement_calendar'))) . 'Helper';
$class = 'Diddipoeler\\Module\\SportsManagementCalendar\\Site\\Helper\\' . $name;

if (!class_exists($class, false) || !method_exists($class, 'refreshAjax') || !method_exists($class, 'getAjax')) {
    throw new RuntimeException('com_ajax findet den Kalender-Helfer nicht: ' . $class);
}

echo "Calendar com_ajax helper passed.\n";
