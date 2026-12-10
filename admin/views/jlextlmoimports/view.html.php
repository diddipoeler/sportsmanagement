<?php
/**
 * Compatibility alias for the native administrator import view.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\View\Jlextlmoimports\HtmlView;

if (!class_exists(HtmlView::class)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/View/Jlextlmoimports/HtmlView.php';
}

if (!class_exists('sportsmanagementViewjlextlmoimports', false)) {
    class_alias(HtmlView::class, 'sportsmanagementViewjlextlmoimports');
}
