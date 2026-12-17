<?php
/**
 * Compatibility entry point for the native Joomla 5/6 administrator helper.
 * @version    5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;

if (!class_exists(SportsManagementHelper::class)) {
    require_once dirname(__DIR__) . '/src/Helper/SportsManagementHelper.php';
}
if (!class_exists('sportsmanagementHelper', false)) {
    class_alias(SportsManagementHelper::class, 'sportsmanagementHelper');
}
