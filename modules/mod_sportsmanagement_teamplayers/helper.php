<?php
/**
 * Legacy Joomla 5/6 helper bridge for third-party TeamPlayers template overrides.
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
use Diddipoeler\Module\SportsManagementTeamPlayers\Site\Helper\TeamPlayersHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementTeamPlayers\Site\Helper\TeamPlayersCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    TeamPlayersHelper::class => __DIR__ . '/src/Helper/TeamPlayersHelper.php',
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
    TeamPlayersHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement TeamPlayers dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(TeamPlayersCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/TeamPlayersCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(TeamPlayersCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement TeamPlayers compatibility helper could not be loaded.', 500);
}

if (!class_exists('modSportsmanagementTeamPlayersHelper', false)) {
    class_alias(TeamPlayersCompatibilityHelper::class, 'modSportsmanagementTeamPlayersHelper');
}
