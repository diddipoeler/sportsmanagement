<?php
/**
 * Load the historical Browser class only when requested.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyBrowserLoader
{
    private static bool $registered = false;

    /** Register a bounded compatibility loader without loading the Browser library. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        spl_autoload_register(static function (string $class): void {
            if (strcasecmp($class, 'Browser') !== 0 || class_exists('Browser', false)) {
                return;
            }

            // Existing installations may retain a customized historical copy.
            // Prefer that copy so a later require_once of it cannot redeclare Browser.
            $legacy = dirname(__DIR__, 2) . '/helpers/browser.php';
            require_once is_file($legacy) ? $legacy : __DIR__ . '/Browser/Browser.php';
        });
        self::$registered = true;
    }
}
