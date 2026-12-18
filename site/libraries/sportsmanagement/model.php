<?php
/**
 * Historical site model compatibility entry points.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!trait_exists('JSMJoomlaServices', false)) {
    if (!trait_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMJoomlaServices::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMJoomlaServices.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMJoomlaServices::class, 'JSMJoomlaServices');
}

if (!class_exists('JSMModelSite', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelSite::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelSite.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelSite::class, 'JSMModelSite');
}

if (!class_exists('JSMModelListSite', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelListSite::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelListSite.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelListSite::class, 'JSMModelListSite');
}

if (!class_exists('JSMModelLegacySite', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelLegacySite::class, false)) {
        require_once dirname(__DIR__, 2) . '/src/Legacy/JSMModelLegacySite.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\JSMModelLegacySite::class, 'JSMModelLegacySite');
}
