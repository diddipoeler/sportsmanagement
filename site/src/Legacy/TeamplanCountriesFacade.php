<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;

/**
 * Compatibility entry point for historical teamplan country flag calls.
 * All country reads and rendering now use the native presentation helper.
 */
final class TeamplanCountriesFacade
{
    /**
     * Delegate the legacy country flag, picture or map request to the native renderer.
     * @param mixed $countryCode Country or FIFA identifier.
     * @param mixed $attributes Optional legacy image attributes.
     * @param mixed $picture Request the stored flag image path.
     * @param mixed $flagMap Request the stored map image path.
     * @return string Escaped flag markup or a validated stored image path.
     */
    public static function getCountryFlag($countryCode, $attributes = '', $picture = false, $flagMap = false): string
    {
        return CountryPresentationHelper::legacyFlag($countryCode, $attributes, $picture, $flagMap);
    }
}
