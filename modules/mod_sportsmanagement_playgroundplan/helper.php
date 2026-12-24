<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 playground plan module helper.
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
use Diddipoeler\Module\SportsManagementPlaygroundPlan\Site\Helper\PlaygroundPlanHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementPlaygroundPlan\Site\Helper\PlaygroundPlanCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    PlaygroundPlanHelper::class => __DIR__ . '/src/Helper/PlaygroundPlanHelper.php',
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
    PlaygroundPlanHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement PlaygroundPlan dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(PlaygroundPlanCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/PlaygroundPlanCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(PlaygroundPlanCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement PlaygroundPlan compatibility helper could not be loaded.', 500);
}

if (!class_exists('modSportsmanagementPlaygroundplanHelper', false)) {
    class_alias(PlaygroundPlanCompatibilityHelper::class, 'modSportsmanagementPlaygroundplanHelper');
}
