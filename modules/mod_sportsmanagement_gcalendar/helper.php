<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 GCalendar helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementGcalendar\Site\Helper\GcalendarHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

$nativeDependencies = [
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    GcalendarHelper::class => __DIR__ . '/src/Helper/GcalendarHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementSiteApplicationResolver::class,
    GcalendarHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement GCalendar dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(\Diddipoeler\Module\SportsManagementGcalendar\Site\Helper\GcalendarCompatibilityHelper::class, false)) {
    require_once __DIR__ . '/src/Helper/GcalendarCompatibilityHelper.php';
}

if (!class_exists('sportsmanagementModGCalendarHelper', false)) {
    class_alias(\Diddipoeler\Module\SportsManagementGcalendar\Site\Helper\GcalendarCompatibilityHelper::class, 'sportsmanagementModGCalendarHelper');
}
