<?php
/**
 * Compatibility entry point for the native Joomla 5/6 helper.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\Select2FormBehaviorHelper;

if (!class_exists(Select2FormBehaviorHelper::class)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Helper/Select2FormBehaviorHelper.php';
}
if (!class_exists('JHtmlFormbehavior2', false)) {
    class_alias(Select2FormBehaviorHelper::class, 'JHtmlFormbehavior2');
}
