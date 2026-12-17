<?php
/**
 * Compatibility entry point for the native Joomla 5/6 helper.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper;

if (!class_exists(HtmlPresentationHelper::class)) {
    require_once JPATH_SITE . '/components/com_sportsmanagement/src/Helper/HtmlPresentationHelper.php';
}
if (!class_exists('sportsmanagementHelperHtml', false)) {
    class_alias(HtmlPresentationHelper::class, 'sportsmanagementHelperHtml');
}
