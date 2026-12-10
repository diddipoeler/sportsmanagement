<?php
/**
 * Compatibility entry point for the native administrator projectreferees view.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$native = \Diddipoeler\Component\SportsManagement\Administrator\View\Projectreferees\HtmlView::class;
if (!class_exists($native)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/View/Projectreferees/HtmlView.php';
}
if (!class_exists('sportsmanagementViewProjectreferees', false)) {
    class_alias($native, 'sportsmanagementViewProjectreferees');
}
