<?php
/**
 * Legacy helper facade for the Joomla 5/6 current-season module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementActSeason\Site\Helper\ActSeasonHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

use Diddipoeler\Module\SportsManagementActSeason\Site\Helper\ActSeasonCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    ActSeasonHelper::class => __DIR__ . '/src/Helper/ActSeasonHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (class_exists($class)) {
        continue;
    }

    if (!is_file($file)) {
        throw new \RuntimeException('SportsManagement ActSeason dependency file is missing: ' . basename($file), 500);
    }

    require_once $file;
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    ActSeasonHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement ActSeason dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(ActSeasonCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/ActSeasonCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(ActSeasonCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement ActSeason compatibility helper could not be loaded.', 500);
}

if (!class_exists('modJSMActSeasonHelper', false)) {
    class_alias(ActSeasonCompatibilityHelper::class, 'modJSMActSeasonHelper');
}


if (!class_exists('ModSportsmanagementActSeasonHelper', false)) {
    class_alias('modJSMActSeasonHelper', 'ModSportsmanagementActSeasonHelper');
}
