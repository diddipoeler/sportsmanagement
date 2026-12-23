<?php
/**
 * Compatibility facade for the Joomla 5/6 UEFA ranking module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  (C) 2015-2026
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Module\SportsManagementUefaWertung\Site\Helper\UefaWertungHelper;
use Diddipoeler\Module\SportsManagementUefaWertung\Site\Helper\UefaWertungCompatibilityHelper;

$nativeDependencies = [
    SportsManagementDatabaseResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
    UefaWertungHelper::class => __DIR__ . '/src/Helper/UefaWertungHelper.php',
];

foreach ($nativeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    UefaWertungHelper::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement UEFA ranking dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

if (!class_exists(UefaWertungCompatibilityHelper::class)) {
    $compatibilityFile = __DIR__ . '/src/Helper/UefaWertungCompatibilityHelper.php';

    if (is_file($compatibilityFile)) {
        require_once $compatibilityFile;
    }
}

if (!class_exists(UefaWertungCompatibilityHelper::class)) {
    throw new \RuntimeException('SportsManagement module compatibility helper could not be loaded: ' . UefaWertungCompatibilityHelper::class, 500);
}

if (!class_exists('modJSMUefaWERTUNG', false)) {
    class_alias(UefaWertungCompatibilityHelper::class, 'modJSMUefaWERTUNG');
}
