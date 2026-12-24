<?php
/**
 * SportsManagement legacy helper bridge for third-party template overrides.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Module\SportsManagementSportsTypeStatistics\Site\Helper\SportsTypeStatisticsHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementSportsTypeStatistics\Site\Helper\SportsTypeStatisticsCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsTypeStatisticsHelper::class => __DIR__ . '/src/Helper/SportsTypeStatisticsHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsTypeStatisticsHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Sports Type Statistics dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(SportsTypeStatisticsCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/SportsTypeStatisticsCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(SportsTypeStatisticsCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement SportsTypeStatistics compatibility helper could not be loaded.', 500);
}

if (!class_exists('modJSMSportsHelper', false)) {
    class_alias(SportsTypeStatisticsCompatibilityHelper::class, 'modJSMSportsHelper');
}
