<?php
/**
 * Compatibility entry point for the native Joomla 5/6 helper.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;

if (!class_exists(SportsManagementDatabaseResolver::class)) {
    $resolverFile = JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php';

    if (is_file($resolverFile)) {
        require_once $resolverFile;
    }
}

if (!class_exists(SportsManagementDatabaseResolver::class)) {
    throw new \RuntimeException('SportsManagement database resolver could not be loaded.', 500);
}

$maxImportTime = 480;
if ((int) ini_get('max_execution_time') < $maxImportTime) {
    @set_time_limit($maxImportTime);
}

if (!class_exists(CountriesHelper::class)) {
    require_once JPATH_SITE . '/components/com_sportsmanagement/src/Helper/CountriesHelper.php';
}
if (!class_exists('JSMCountries', false)) {
    class_alias(CountriesHelper::class, 'JSMCountries');
}
