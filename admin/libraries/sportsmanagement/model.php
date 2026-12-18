<?php
/**
 * Historical administrator model compatibility entry points.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!class_exists('JSMModelAdmin', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelAdmin::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelAdmin.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelAdmin::class, 'JSMModelAdmin');
}

if (!class_exists('JSMModelList', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelList::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelList.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelList::class, 'JSMModelList');
}

if (!class_exists('JSMModelLegacy', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelLegacy::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelLegacy.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelLegacy::class, 'JSMModelLegacy');
}
