<?php
/**
 * Legacy helper bridge for third-party overrides.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel;
use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementProjectModel;
use Diddipoeler\Component\SportsManagement\Site\Model\TeamstatsModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementTeamStatisticsCounter\Site\Helper\TeamStatisticsCounterHelper;
use Diddipoeler\Module\SportsManagementTeamStatisticsCounter\Site\Helper\TeamStatisticsCounterCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    SportsManagementModel::class => JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
    SportsManagementProjectModel::class => JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
    TeamstatsModel::class => JPATH_SITE . '/components/com_sportsmanagement/src/Model/TeamstatsModel.php',
    TeamStatisticsCounterHelper::class => __DIR__ . '/src/Helper/TeamStatisticsCounterHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    SportsManagementModel::class,
    SportsManagementProjectModel::class,
    TeamstatsModel::class,
    TeamStatisticsCounterHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Team Statistics Counter dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(TeamStatisticsCounterCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/TeamStatisticsCounterCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(TeamStatisticsCounterCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . TeamStatisticsCounterCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMTeamStatisticsCounter', false)) {
    class_alias(TeamStatisticsCounterCompatibilityHelper::class, 'modJSMTeamStatisticsCounter');
}
