<?php
/**
 * Load the bundled score sheet PDF library without a legacy helper entry point.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class ScoresheetDependencyService
{
    /**
     * Load and validate the bundled PDF filter classes once on demand.
     * Uses fixed installation paths, retaining the existing library class names
     * and direct rendering mode; missing libraries raise a Joomla exception.
     * @return void
     */
    public static function load(): void
    {
        \defined('FPDM_DIRECT') or define('FPDM_DIRECT', true);

        $scoreSheetDependencies = [
            'FilterASCIIHex' => dirname(__DIR__, 2) . '/helpers/scoresheet/FilterASCIIHex.php',
            'FilterASCII85' => dirname(__DIR__, 2) . '/helpers/scoresheet/FilterASCII85.php',
            'FilterFlate' => dirname(__DIR__, 2) . '/helpers/scoresheet/FilterFlate.php',
            'FilterLZW' => dirname(__DIR__, 2) . '/helpers/scoresheet/FilterLZW.php',
            'FilterStandard' => dirname(__DIR__, 2) . '/helpers/scoresheet/FilterStandard.php',
            'FPDM' => dirname(__DIR__, 2) . '/helpers/scoresheet/fpdm.php',
        ];

        foreach ($scoreSheetDependencies as $class => $file) {
            if (!class_exists($class, false) && is_file($file)) {
                require_once $file;
            }
        }

        foreach (array_keys($scoreSheetDependencies) as $requiredClass) {
            if (!class_exists($requiredClass)) {
                throw new \RuntimeException(
                    'SportsManagement ScoreSheet dependency could not be loaded: ' . $requiredClass,
                    500
                );
            }
        }
    }
}
