<?php
/**
 * Legacy compatibility bridge for the Joomla 5/6 Team Stats Ranking module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Module\SportsManagementTeamStatsRanking\Site\Helper\TeamStatsRankingHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementTeamStatsRanking\Site\Helper\TeamStatsRankingCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    TeamStatsRankingHelper::class => __DIR__ . '/src/Helper/TeamStatsRankingHelper.php',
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
    TeamStatsRankingHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Team Stats Ranking dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(TeamStatsRankingCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/TeamStatsRankingCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(TeamStatsRankingCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement TeamStatsRanking compatibility helper could not be loaded.', 500);
}

if (!class_exists('modSportsmanagementTeamStatHelper', false)) {
    class_alias(TeamStatsRankingCompatibilityHelper::class, 'modSportsmanagementTeamStatHelper');
}
