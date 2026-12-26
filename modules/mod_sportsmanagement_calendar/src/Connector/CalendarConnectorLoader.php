<?php
/**
 * Load a calendar provider from its native class and register a historical alias.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementCalendar\Site\Connector;

\defined('_JEXEC') or die;

final class CalendarConnectorLoader
{
    /**
     * Resolve only the requested provider and keep its former class name available.
     * Fixed source paths support both Joomla autoloading and standalone callers.
     * @param string $native Fully qualified native calendar connector class.
     * @return void
     */
    public static function load(string $native): void
    {
        $supported = [
            SportsmanagementConnector::class => 'SportsmanagementConnector',
            JEventsConnector::class => 'JEventsConnector',
            LivescoreConnector::class => 'LivescoreConnector',
        ];

        if (!isset($supported[$native])) {
            throw new \InvalidArgumentException('Unsupported SportsManagement calendar connector.');
        }

        $legacy = $supported[$native];
        if (!class_exists($native)) {
            require_once __DIR__ . '/' . $legacy . '.php';
        }

        if (!class_exists($native, false)) {
            throw new \RuntimeException('SportsManagement calendar connector could not be loaded: ' . $native, 500);
        }

        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
