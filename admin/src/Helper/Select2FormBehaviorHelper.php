<?php
/**
 * Legacy Select2 form behaviour helper for the SportsManagement administrator.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

/**
 * Utility class for legacy Select2 form behaviours.
 */
abstract class Select2FormBehaviorHelper
{
    /**
     * @var array<string, array<string, bool>> Loaded selectors.
     */
    protected static $loaded = [];

    /**
     * Register and load Select2 assets through Joomla's Web Asset Manager.
     * Encode the selector as a JavaScript string rather than interpolating it
     * into a quoted expression. The legacy options fragment must be trusted
     * JavaScript supplied by component code, not raw request input.
     *
     * @param string      $selector Selector for Select2 elements.
     * @param string      $option   Trusted JavaScript options fragment for Select2.
     * @param mixed       $debug    Legacy compatibility argument; retained for callers.
     *
     * @return void
     */
    public static function select2($selector = '.advancedSelect', $option = '', $debug = null)
    {
        if (isset(static::$loaded[__METHOD__][$selector])) {
            return;
        }

        $encodedSelector = json_encode((string) $selector, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

        /** @var AdministratorApplication $app */
        $app = Factory::getContainer()->get(AdministratorApplication::class);
        $wa  = $app->getDocument()->getWebAssetManager();

        $select2Asset = 'com_sportsmanagement.select2';
        $localeAsset  = 'com_sportsmanagement.select2.locale.cs';
        $styleAsset   = 'com_sportsmanagement.select2';

        if (!$wa->assetExists('script', $select2Asset)) {
            $wa->registerScript(
                $select2Asset,
                Uri::root() . 'administrator/components/com_sportsmanagement/assets/js/select2.min.js',
                [],
                [],
                ['jquery']
            );
        }

        if (!$wa->assetExists('script', $localeAsset)) {
            $wa->registerScript(
                $localeAsset,
                Uri::root() . 'administrator/components/com_sportsmanagement/assets/js/select2_locale_cs.js',
                [],
                [],
                [$select2Asset]
            );
        }

        if (!$wa->assetExists('style', $styleAsset)) {
            $wa->registerStyle(
                $styleAsset,
                Uri::root() . 'administrator/components/com_sportsmanagement/assets/css/select2.css'
            );
        }

        $wa->useScript($select2Asset)
            ->useScript($localeAsset)
            ->useStyle($styleAsset)
            ->addInlineScript(
                "jQuery(document).ready(function () {\n"
                . "    jQuery(" . $encodedSelector . ").select2({\n"
                . "        " . $option . "\n"
                . "    });\n"
                . "});",
                [],
                [],
                [$localeAsset]
            );

        static::$loaded[__METHOD__][$selector] = true;
    }
}
