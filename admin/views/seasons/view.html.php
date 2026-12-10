<?php
/**
 * Compatibility entry point for the native administrator seasons view.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$native = \Diddipoeler\Component\SportsManagement\Administrator\View\Seasons\HtmlView::class;
if (!class_exists($native)) {
    require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/View/Seasons/HtmlView.php';
}
if (!class_exists('sportsmanagementViewSeasons', false)) {
    class_alias($native, 'sportsmanagementViewSeasons');
}
