<?php
/**
 * Legacy helper bridge for the Joomla 5/6 SportsManagement playground ticker module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;


use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementPlaygroundTicker\Site\Helper\PlaygroundTickerHelper;
use Diddipoeler\Module\SportsManagementPlaygroundTicker\Site\Helper\PlaygroundTickerCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    PlaygroundTickerHelper::class => __DIR__ . '/src/Helper/PlaygroundTickerHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    PlaygroundTickerHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement PlaygroundTicker dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(PlaygroundTickerCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/PlaygroundTickerCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(PlaygroundTickerCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . PlaygroundTickerCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMPlaygroundTicker', false)) {
    class_alias(PlaygroundTickerCompatibilityHelper::class, 'modJSMPlaygroundTicker');
}


if (!class_exists('modJSMPlaygroundTickerHelper', false)) {
    class_alias('modJSMPlaygroundTicker', 'modJSMPlaygroundTickerHelper');
}

if (!class_exists('ModSportsmanagementPlaygroundTickerHelper', false)) {
    class_alias('modJSMPlaygroundTicker', 'ModSportsmanagementPlaygroundTickerHelper');
}
