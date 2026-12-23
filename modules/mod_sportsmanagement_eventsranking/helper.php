<?php
/**
 * Legacy compatibility bridge for mod_sportsmanagement_eventsranking.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Module\SportsManagementEventsRanking\Site\Helper\EventsRankingHelper;
use Diddipoeler\Module\SportsManagementEventsRanking\Site\Helper\EventsRankingCompatibilityHelper;

$nativeDependencies = [
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    EventsRankingHelper::class => __DIR__ . '/src/Helper/EventsRankingHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SiteRouteHelper::class,
    SportsManagementDatabaseResolver::class,
    EventsRankingHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement EventsRanking dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(EventsRankingCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/EventsRankingCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(EventsRankingCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . EventsRankingCompatibilityHelper::class, 500);
}

if (!class_exists('modSMEventsrankingHelper', false)) {
    class_alias(EventsRankingCompatibilityHelper::class, 'modSMEventsrankingHelper');
}
