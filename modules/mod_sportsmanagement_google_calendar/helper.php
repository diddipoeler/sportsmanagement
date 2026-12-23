<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 Google Calendar module helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarHelper;
use Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarCompatibilityHelper;

$nativeDependencies = [
    GoogleCalendarHelper::class => __DIR__ . '/src/Helper/GoogleCalendarHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

if (!class_exists(GoogleCalendarHelper::class)) {
    throw new \RuntimeException('SportsManagement native Google Calendar module helper could not be loaded.', 500);
}

if (!class_exists(GoogleCalendarCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/GoogleCalendarCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(GoogleCalendarCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . GoogleCalendarCompatibilityHelper::class, 500);
}

if (!class_exists('ModJSMGoogleCalendarHelper', false)) {
    class_alias(GoogleCalendarCompatibilityHelper::class, 'ModJSMGoogleCalendarHelper');
}

if (!class_exists('ModGoogleCalendarHelper', false)) {
    class_alias('ModJSMGoogleCalendarHelper', 'ModGoogleCalendarHelper');
}
