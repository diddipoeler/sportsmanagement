<?php
/**
 * Legacy helper adapter for callers that still instantiate modJSMClubiconsHelper.
 * The active Joomla 5/6 implementation lives in src/Helper/ClubiconsHelper.php.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\RankingEngine;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementClubicons\Site\Helper\ClubiconsHelper;
use Diddipoeler\Module\SportsManagementClubicons\Site\Helper\ClubiconsCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    RankingEngine::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/RankingEngine.php',
    ClubiconsHelper::class => __DIR__ . '/src/Helper/ClubiconsHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class)) {
        if (!is_file($file)) {
            throw new \RuntimeException('SportsManagement Clubicons dependency file is missing: ' . $class, 500);
        }

        require_once $file;
    }
}

foreach ([
    SiteRouteHelper::class,
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    RankingEngine::class,
    ClubiconsHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Clubicons dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(ClubiconsCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/ClubiconsCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(ClubiconsCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . ClubiconsCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMClubiconsHelper', false)) {
    class_alias(ClubiconsCompatibilityHelper::class, 'modJSMClubiconsHelper');
}
