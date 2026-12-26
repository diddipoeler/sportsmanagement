<?php
/**
 * Load the native calendar runtime and its explicit compatibility aliases.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementCalendar\Site\Runtime;

\defined('_JEXEC') or die;

final class CalendarBootstrap
{
    /**
     * Load the renderer, shared runtime, date helper and legacy layout functions.
     * Resolve native classes first, with fixed same-directory fallbacks for
     * standalone connectors. Existing external aliases are never redeclared.
     * @return void
     */
    public static function register(): void
    {
        foreach ([
            CalendarRenderer::class => 'CalendarRenderer.php',
            CalendarDate::class => 'CalendarDate.php',
            CalendarRuntime::class => 'CalendarRuntime.php',
        ] as $native => $filename) {
            if (!class_exists($native)) {
                $file = __DIR__ . '/' . $filename;
                if (is_file($file)) {
                    require_once $file;
                }
            }

            if (!class_exists($native)) {
                throw new \RuntimeException('SportsManagement calendar dependency missing: ' . $native, 500);
            }
        }

        foreach ([
            'PHPCalendar' => CalendarRenderer::class,
            'JSMCalendar' => CalendarRuntime::class,
            'modJSMCalendarHelperDate' => CalendarDate::class,
        ] as $legacy => $native) {
            if (!class_exists($legacy, false)) {
                class_alias($native, $legacy);
            }
        }

        require_once dirname(__DIR__) . '/Legacy/CalendarFunctions.php';
    }
}
