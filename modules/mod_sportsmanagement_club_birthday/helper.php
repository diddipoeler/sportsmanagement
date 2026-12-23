<?php
/**
 * Legacy compatibility bridge for the Joomla 5/6 club birthday helper.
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
use Diddipoeler\Module\SportsManagementClubBirthday\Site\Helper\ClubBirthdayHelper;
use Diddipoeler\Module\SportsManagementClubBirthday\Site\Helper\ClubBirthdayCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    ClubBirthdayHelper::class => __DIR__ . '/src/Helper/ClubBirthdayHelper.php',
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
    ClubBirthdayHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Club Birthday dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(ClubBirthdayCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/ClubBirthdayCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(ClubBirthdayCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . ClubBirthdayCompatibilityHelper::class, 500);
}

if (!class_exists('modSportsmanagementClubBirthdayHelper', false)) {
    class_alias(ClubBirthdayCompatibilityHelper::class, 'modSportsmanagementClubBirthdayHelper');
}
