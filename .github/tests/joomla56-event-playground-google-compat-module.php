<?php
/**
 * PHP 8.3/8.4 regression checks for the native Google Calendar module.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Registry {
    final class Registry
    {
        /**
         * Store a legacy module setting array for standalone tests.
         * @param array<string,mixed> $values Module parameters.
         */
        public function __construct(private array $values) {}

        /**
         * Retrieve a legacy module parameter or its default.
         * @param string $key Requested key.
         * @param mixed $default Value when missing.
         * @return mixed Configured value.
         */
        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }
    }
}

namespace Joomla\CMS\Log {
    final class Log
    {
        public const ERROR = 1;
        public static array $messages = [];

        /**
         * Collect generic runtime error messages without writing to disk.
         * @param string $message Error summary.
         * @param int $type Joomla log severity.
         * @param string $category Joomla log category.
         * @return void
         */
        public static function add(string $message, int $type, string $category): void
        {
            self::$messages[] = [$message, $type, $category];
        }
    }
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS\Cache {
    interface CacheControllerFactoryInterface {}
    final class CacheFixture implements CacheControllerFactoryInterface
    {
        public array $calls = [];
        public function createCacheController(string $kind, array $options): self
        {
            if ($kind !== 'callback' || $options['defaultgroup'] !== 'mod_sportsmanagement_google_calendar') {
                throw new \RuntimeException('Unexpected cache configuration.');
            }
            return $this;
        }
        public function call(array $callback, string $key, string $id, int $count): array
        {
            if ($callback[1] !== 'loadNextEvents' || !$callback[0] instanceof \Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarHelper) {
                throw new \RuntimeException('Unexpected native callback.');
            }
            $this->calls[] = [$key, $id, $count];
            return [(object) ['summary' => 'Sport']];
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/modules/mod_sportsmanagement_google_calendar/src/Helper/GoogleCalendarHelper.php';

    $native = \Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarHelper::class;
    $helper = new $native();
    $app = new class implements \Joomla\CMS\Application\CMSApplicationInterface {};
    $cache = new \Joomla\CMS\Cache\CacheFixture();
    $module = (object) ['id' => 1];

    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        foreach ([
            [1, 1], [0, 1], [-4, 5], [2501, 2500],
            ['0002', 2], ['0000', 1], ['2500', 2500],
            [null, 5], [true, 5], [false, 5], [1.5, 5],
            [['1'], 5], [new \stdClass(), 5], ['5junk', 5],
            [' 5', 5], ['1e3', 5], ['-1', 5],
            [str_repeat('9', 150), 5],
            [str_repeat('9', 20), 5],
        ] as [$raw, $expected]) {
            $before = count($cache->calls);
            $params = new \Joomla\Registry\Registry(['api_key' => 'api-key', 'calendar_id' => 'club@example.org', 'max_list_events' => $raw]);
            $events = $helper->getData($params, $module, $app, $cache)['events'];

            if ($events !== [(object) ['summary' => 'Sport']]) {
                // Object identity is irrelevant in a delegated fetch: inspect
                // just the event shape and the outgoing limit below instead.
                if (count($events) !== 1 || ($events[0]->summary ?? null) !== 'Sport') {
                    throw new \RuntimeException('Native event results changed.');
                }
            }

            if (count($cache->calls) !== $before + 1
                || $cache->calls[$before] !== ['api-key', 'club@example.org', $expected]) {
                throw new \RuntimeException('Invalid or overflowed native calendar count.');
            }
        }

        if (\Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarHelper::duration((object) []) !== '') {
            throw new \RuntimeException('Native duration helper accepted a missing date.');
        }

        foreach ([
            ['api_key' => ['bad'], 'calendar_id' => 'club@example.org'],
            ['api_key' => str_repeat('k', 257), 'calendar_id' => 'club@example.org'],
            ['api_key' => 'valid', 'calendar_id' => str_repeat('x', 1025)],
            ['api_key' => "key\nbad", 'calendar_id' => 'club@example.org'],
            ['api_key' => 'valid', 'calendar_id' => ['bad']],
            ['api_key' => '', 'calendar_id' => 'club@example.org'],
        ] as $settings) {
            $invalid = new \Joomla\Registry\Registry($settings);
            $before = count($cache->calls);

            if ($helper->getData($invalid, $module, $app, $cache) !== ['events' => []] || count($cache->calls) !== $before) {
                throw new \RuntimeException('Malformed credentials reached the Google API adapter.');
            }
        }

        if (\Joomla\CMS\Log\Log::$messages !== []) {
            throw new \RuntimeException('Valid or rejected settings generated an unexpected error.');
        }
    } finally {
        restore_error_handler();
    }

    echo "Joomla 5/6 native Google Calendar count and credential regressions passed.\n";
}
