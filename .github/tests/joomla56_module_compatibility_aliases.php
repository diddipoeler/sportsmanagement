<?php
/**
 * Verify the native Joomla 5/6 module compatibility classes and historical aliases.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Registry {
    final class Registry
    {
        /** Store supplied compatibility settings. */
        public function __construct(private array $settings = []) {}

        /** Return the supplied setting, or the requested default. */
        public function get(string $key, mixed $default = null): mixed
        {
            return $this->settings[$key] ?? $default;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    define('JPATH_SITE', $root);
    require_once $root . '/site/src/Service/SportsManagementDatabaseResolver.php';
    require_once $root . '/site/src/Service/SportsManagementSiteApplicationResolver.php';

    $modules = [
        'google_calendar' => ['GoogleCalendar', 'GoogleCalendarCompatibilityHelper', ['ModJSMGoogleCalendarHelper', 'ModGoogleCalendarHelper']],
        'gcalendar' => ['Gcalendar', 'GcalendarCompatibilityHelper', ['sportsmanagementModGCalendarHelper']],
        'rquotes' => ['Rquotes', 'RquotesCompatibilityHelper', ['modRquotesHelper']],
    ];

    foreach ($modules as $module => [$namespace, $class, $aliases]) {
        $base = $root . '/modules/mod_sportsmanagement_' . $module;
        $native = 'Diddipoeler\\Module\\SportsManagement' . $namespace . '\\Site\\Helper\\' . $class;
        if (($argv[1] ?? '') === 'native-first') {
            require_once $base . '/src/Helper/' . $class . '.php';
        }
        // Direct historical includes must work even before Joomla's namespace map
        // is rebuilt, and repeated includes must not redeclare any class.
        require $base . '/helper.php';
        require $base . '/helper.php';

        foreach ($aliases as $alias) {
            if (!class_exists($alias, false) || (new \ReflectionClass($alias))->getName() !== $native) {
                throw new \RuntimeException('Historical module alias does not resolve to native class: ' . $alias);
            }
        }
    }

    $calendar = new \ModGoogleCalendarHelper(['api_key' => ['invalid'], 'calendar_id' => 'example']);
    if ($calendar->nextEvents(5) !== []) {
        throw new \RuntimeException('Malformed credentials reached the native Google Calendar transport.');
    }
    if (!(new \ReflectionMethod('sportsmanagementModGCalendarHelper', 'getCalendars'))->isStatic()
        || !(new \ReflectionMethod('modRquotesHelper', 'getRandomRquote'))->isStatic()) {
        throw new \RuntimeException('Historical static module API changed.');
    }

    echo "Native module compatibility aliases passed.\n";
}
