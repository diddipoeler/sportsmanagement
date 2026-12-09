<?php
/**
 * Compatibility alias for the native administrator projectreferee editor.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\View\Projectreferee\HtmlView;

if (!class_exists(HtmlView::class)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/View/Projectreferee/HtmlView.php';
}

if (!class_exists('sportsmanagementViewProjectReferee', false)) {
    class_alias(HtmlView::class, 'sportsmanagementViewProjectReferee');
}
