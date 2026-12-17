<?php
/**
 * Compatibility entry point for the native Joomla 5/6 helper.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RouteHelper;

if (!class_exists(RouteHelper::class)) {
    require_once JPATH_SITE . '/components/com_sportsmanagement/src/Helper/RouteHelper.php';
}
if (!class_exists('sportsmanagementHelperRoute', false)) {
    class_alias(RouteHelper::class, 'sportsmanagementHelperRoute');
}
