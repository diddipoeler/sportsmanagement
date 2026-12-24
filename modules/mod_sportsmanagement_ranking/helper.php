<?php
/**
 * SportsManagement legacy Ranking helper facade for Joomla 5/6 compatibility.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\RankingEngine;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementRanking\Site\Helper\RankingHelper as NativeRankingHelper;
use Joomla\CMS\Helper\MediaHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementRanking\Site\Helper\RankingCompatibilityHelper;

$nativeDependencies = [
    CountryPresentationHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/CountryPresentationHelper.php',
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    RankingEngine::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/RankingEngine.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    NativeRankingHelper::class => __DIR__ . '/src/Helper/RankingHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    CountryPresentationHelper::class,
    SiteRouteHelper::class,
    RankingEngine::class,
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    NativeRankingHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException('SportsManagement Ranking dependency could not be loaded: ' . $requiredClass, 500);
    }
}

/**
 * Legacy ranking helper facade kept for template overrides and third-party code.
 */
if (!class_exists(RankingCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/RankingCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(RankingCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement Ranking compatibility helper could not be loaded.', 500);
}

if (!class_exists('modJSMRankingHelper', false)) {
    class_alias(RankingCompatibilityHelper::class, 'modJSMRankingHelper');
}
