<?php
/**
 * Legacy compatibility facade for the native Joomla 5/6 random player module helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;


use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementRandomPlayer\Site\Helper\RandomPlayerHelper;
use Diddipoeler\Module\SportsManagementRandomPlayer\Site\Helper\RandomPlayerCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    RandomPlayerHelper::class => __DIR__ . '/src/Helper/RandomPlayerHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SiteRouteHelper::class,
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    RandomPlayerHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement RandomPlayer dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(RandomPlayerCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/RandomPlayerCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(RandomPlayerCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . RandomPlayerCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMRandomplayerHelper', false)) {
    class_alias(RandomPlayerCompatibilityHelper::class, 'modJSMRandomplayerHelper');
}
