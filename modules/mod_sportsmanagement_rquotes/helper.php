<?php
/**
 * Legacy compatibility facade for the Joomla 5/6 random quotes helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementRquotes\Site\Helper\RquotesHelper;
use Diddipoeler\Module\SportsManagementRquotes\Site\Helper\RquotesCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    RquotesHelper::class => __DIR__ . '/src/Helper/RquotesHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    RquotesHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement Rquotes dependency could not be loaded: ' . $requiredClass, 500);
    }
}

if (!class_exists(RquotesCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/RquotesCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(RquotesCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . RquotesCompatibilityHelper::class, 500);
}

if (!class_exists('modRquotesHelper', false)) {
    class_alias(RquotesCompatibilityHelper::class, 'modRquotesHelper');
}
