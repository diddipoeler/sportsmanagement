<?php
/**
 * Historical site view compatibility entry point.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!class_exists('sportsmanagementView', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\sportsmanagementView::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/sportsmanagementView.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\sportsmanagementView::class, 'sportsmanagementView');
}
