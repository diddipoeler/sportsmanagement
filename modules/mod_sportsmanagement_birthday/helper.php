<?php
/**
 * Legacy compatibility facade for the Joomla 5/6 birthday module helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

use Diddipoeler\Component\SportsManagement\Site\Helper\PersonNameFormatter;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayHelper;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

use Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayCompatibilityHelper;

use Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayDataCompatibilityHelper;

$nativeDependencies = [
    PersonNameFormatter::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/PersonNameFormatter.php',
    SiteRouteHelper::class => JPATH_SITE . '/components/com_sportsmanagement/src/Helper/SiteRouteHelper.php',
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    BirthdayHelper::class => __DIR__ . '/src/Helper/BirthdayHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (class_exists($class)) {
        continue;
    }

    if (!is_file($file)) {
        throw new \RuntimeException('SportsManagement Birthday dependency file is missing: ' . basename($file), 500);
    }

    require_once $file;
}

foreach ([
    PersonNameFormatter::class,
    SiteRouteHelper::class,
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement Birthday dependencies could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(BirthdayHelper::class)) {
    throw new \RuntimeException('SportsManagement native Birthday module helper could not be loaded.', 500);
}

if (!function_exists('jsm_birthday_sort')) {
    /**
     * Sort birthday rows using the native birthday helper's person ordering.
     * Keeps the historical global function available to template overrides without duplicating the Joomla 5/6 sorting logic.
     *
     * @param array $rows Person records to order.
     * @param mixed $arguments Legacy sort arguments or separator.
     * @param bool $keys Whether to preserve the original row keys.
     * @return array Sorted birthday records.
     */
    function jsm_birthday_sort(array $rows, $arguments = '-', $keys = true): array
    {
        return BirthdayHelper::sortPersons($rows, $arguments, (bool) $keys);
    }
}

if (!class_exists(BirthdayDataCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/BirthdayDataCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(BirthdayDataCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement Birthday compatibility helper could not be loaded.', 500);
}

if (!class_exists('modSportsmanagementBirthdayDataHelper', false)) {
    class_alias(BirthdayDataCompatibilityHelper::class, 'modSportsmanagementBirthdayDataHelper');
}

if (!class_exists(BirthdayCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/BirthdayCompatibilityHelper.php';
    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(BirthdayCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement Birthday compatibility helper could not be loaded.', 500);
}

if (!class_exists('modSportsmanagementBirthdayHelper', false)) {
    class_alias(BirthdayCompatibilityHelper::class, 'modSportsmanagementBirthdayHelper');
}
