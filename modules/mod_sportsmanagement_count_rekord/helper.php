<?php
/**
 * Legacy compatibility bridge for the Joomla 5/6 SportsManagement count record module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;


use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementCountRekord\Site\Helper\CountRekordHelper;
use Diddipoeler\Module\SportsManagementCountRekord\Site\Helper\CountRekordCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    CountRekordHelper::class => __DIR__ . '/src/Helper/CountRekordHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    CountRekordHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement CountRekord dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(CountRekordCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/CountRekordCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(CountRekordCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . CountRekordCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMStatistikRekordHelper', false)) {
    class_alias(CountRekordCompatibilityHelper::class, 'modJSMStatistikRekordHelper');
}
