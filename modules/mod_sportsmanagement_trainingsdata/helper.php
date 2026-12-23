<?php
/**
 * SportsManagement TrainingsData legacy helper bridge for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) 2015 diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementTrainingsData\Site\Helper\TrainingsDataHelper;
use Diddipoeler\Module\SportsManagementTrainingsData\Site\Helper\TrainingsDataCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    TrainingsDataHelper::class => __DIR__ . '/src/Helper/TrainingsDataHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    TrainingsDataHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement TrainingsData dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(TrainingsDataCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/TrainingsDataCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(TrainingsDataCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . TrainingsDataCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMTrainingsData', false)) {
    class_alias(TrainingsDataCompatibilityHelper::class, 'modJSMTrainingsData');
}
