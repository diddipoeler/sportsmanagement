<?php
/**
 * Joomla 5/6 compatibility bridge for the SportsManagement Project Map helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementProjectMap\Site\Helper\ProjectMapHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

use Diddipoeler\Module\SportsManagementProjectMap\Site\Helper\ProjectMapCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    ProjectMapHelper::class => __DIR__ . '/src/Helper/ProjectMapHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SiteRouteHelper::class,
    SportsManagementSiteApplicationResolver::class,
    ProjectMapHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement ProjectMap dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(ProjectMapCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/ProjectMapCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(ProjectMapCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement ProjectMap compatibility helper could not be loaded.', 500);
}

if (!class_exists('modJSMprojectmaphelper', false)) {
    class_alias(ProjectMapCompatibilityHelper::class, 'modJSMprojectmaphelper');
}
