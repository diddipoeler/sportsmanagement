<?php
/**
 * simpleGMapGeocoder compatibility helper for SportsManagement.
 *
 * @version    0.1.3
 * @author     Heiko Holtkamp <heiko@rvs.uni-bielefeld.de>
 * @copyright  Copyright (c) 2010 Heiko Holtkamp
 * @license    GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

if (!class_exists('JSMsimpleGMapGeocoder', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\Geocoding\JSMsimpleGMapGeocoder::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Geocoding/JSMsimpleGMapGeocoder.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\Geocoding\JSMsimpleGMapGeocoder::class, 'JSMsimpleGMapGeocoder');
}
