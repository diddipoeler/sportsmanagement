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
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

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

if (!class_exists(\Diddipoeler\Module\SportsManagementRquotes\Site\Helper\RquotesCompatibilityHelper::class, false)) {
    require_once __DIR__ . '/src/Helper/RquotesCompatibilityHelper.php';
}

if (!class_exists('modRquotesHelper', false)) {
    class_alias(\Diddipoeler\Module\SportsManagementRquotes\Site\Helper\RquotesCompatibilityHelper::class, 'modRquotesHelper');
}
