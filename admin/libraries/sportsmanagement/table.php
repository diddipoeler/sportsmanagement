<?php
/**
 * Historical SportsManagement table compatibility entry point.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!class_exists('JSMTable', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\TableCompatibility::class)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/TableCompatibility.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\TableCompatibility::class, 'JSMTable');
}
