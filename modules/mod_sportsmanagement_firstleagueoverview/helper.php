<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 first league overview helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementFirstLeagueOverview\Site\Helper\FirstLeagueOverviewHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementFirstLeagueOverview\Site\Helper\FirstLeagueOverviewCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    FirstLeagueOverviewHelper::class => __DIR__ . '/src/Helper/FirstLeagueOverviewHelper.php',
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
    FirstLeagueOverviewHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement FirstLeagueOverview dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(FirstLeagueOverviewCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/FirstLeagueOverviewCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(FirstLeagueOverviewCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement FirstLeagueOverview compatibility helper could not be loaded.', 500);
}

if (!class_exists('modjsmfirstleagueoverview', false)) {
    class_alias(FirstLeagueOverviewCompatibilityHelper::class, 'modjsmfirstleagueoverview');
}
