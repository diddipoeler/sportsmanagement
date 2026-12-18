<?php
/**
 * Historical administrator controller compatibility entry points.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!class_exists('JSMControllerAdmin', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\AdministratorControllerCompatibility::class)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/AdministratorControllerCompatibility.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\AdministratorControllerCompatibility::class, 'JSMControllerAdmin');
}

if (!class_exists('JSMControllerForm', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\FormControllerCompatibility::class)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/FormControllerCompatibility.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\FormControllerCompatibility::class, 'JSMControllerForm');
}
