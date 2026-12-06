<?php
/**
 * Verify optional data-service failures do not interrupt native module dispatch.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
}

namespace Joomla\CMS {
    final class Factory {
        public static bool $fail = false;

        /** Supply a test database or simulate an unavailable service. */
        public static function getContainer(): object {
            return new class {
                /** Resolve the fixture database interface. */
                public function get(string $name): object {
                    if (Factory::$fail) {
                        throw new \RuntimeException('private database details');
                    }
                    return new class implements \Joomla\Database\DatabaseInterface {};
                }
            };
        }
    }
}

namespace Joomla\CMS\Log {
    final class Log {
        public const ERROR = 3;
        public static array $entries = [];

        /** Capture diagnostic output for redaction assertions. */
        public static function add(string $message, int $level, string $category): void {
            self::$entries[] = [$message, $level, $category];
        }
    }
}

namespace Joomla\CMS\Helper {
    interface HelperFactoryAwareInterface {}
    trait HelperFactoryAwareTrait {
        /** Return the fixture helper factory. */
        protected function getHelperFactory(): object {
            return new class {
                /** Resolve a helper with controlled data or exception. */
                public function getHelper(string $name): object {
                    return new class {
                        /** Return fixture data or simulate a failed query. */
                        public function getData(mixed ...$args): mixed {
                            if ($GLOBALS['moduleFixtureFailure']) {
                                throw new \RuntimeException('private helper details');
                            }
                            return $GLOBALS['moduleFixturePayload'];
                        }
                    };
                }
            };
        }
    }
}

namespace Joomla\CMS\Dispatcher {
    class AbstractModuleDispatcher {
        /** Supply framework-owned layout variables for the fixture. */
        protected function getLayoutData(): array|false {
            return $GLOBALS['moduleFixtureData'];
        }

        /** Supply a site application with language and non-HTML document stubs. */
        protected function getApplication(): object {
            return new class {
                /** Check the requested application client. */
                public function isClient(string $client): bool { return $client === 'site'; }

                /** Provide a language service for the dispatcher. */
                public function getLanguage(): object {
                    return new class {
                        /** Return the active fixture language. */
                        public function getTag(): string { return 'de-DE'; }

                        /** Accept the requested language location. */
                        public function load(mixed ...$args): bool { return true; }
                    };
                }

                /** Use a non-HTML response to isolate data loading from assets. */
                public function getDocument(): object { return new \stdClass(); }
            };
        }
    }
}

namespace {
    define('_JEXEC', 1);
    define('JPATH_SITE', dirname(__DIR__, 2));
    define('JPATH_ADMINISTRATOR', JPATH_SITE . '/admin');
    $params = new class {
        private array $values = [];

        /** Store the layout selection made by the dispatcher. */
        public function set(string $key, mixed $value): void {
            $this->values[$key] = $value;
        }

        /** Read a fixture parameter or return the supplied default. */
        public function get(string $key, mixed $default = null): mixed {
            return $this->values[$key] ?? $default;
        }
    };
    $module = (object) ['id' => 17];
    $appContext = new \stdClass();
    $inputContext = new \stdClass();
    $GLOBALS['moduleFixtureData'] = [
        'module' => $module, 'params' => $params,
        'app' => $appContext, 'input' => $inputContext, 'template' => 'cassiopeia',
    ];
    $cases = [
        'teamplayers' => ['TeamPlayers', ['players' => [1], 'roster' => [2]], 'players', [1]],
        'firstleagueoverview' => ['FirstLeagueOverview', ['projects' => [3]], 'firstleagueoverview', [3]],
        'eventsranking' => ['EventsRanking', [4], 'rankingData', [4]],
        'teamstatistics_counter' => ['TeamStatisticsCounter', [5], 'data', [5]],
        'top_tipper' => ['TopTipper', ['rankingRows' => [6], 'module' => 'invalid'], 'rankingRows', [6]],
        'matches' => ['Matches', ['matches' => [7]], 'matches', [7]],
        'ajax_top_navigation_menu' => ['AjaxTopNavigationMenu', [
            'clientConfig' => ['fixture' => true], 'app' => 'invalid', 'input' => 'invalid',
            'template' => 'invalid', 'module' => 'invalid',
        ], 'clientConfig', ['fixture' => true]],
        'calendar' => ['Calendar', [
            'matches' => [8], 'app' => 'invalid', 'input' => 'invalid',
            'template' => 'invalid', 'module' => 'invalid',
        ], 'matches', [8]],
    ];

    foreach ($cases as $element => [$namespace, $payload, $key, $expected]) {
        require JPATH_SITE . '/modules/mod_sportsmanagement_' . $element . '/src/Dispatcher/Dispatcher.php';
        $class = 'Diddipoeler\\Module\\SportsManagement' . $namespace . '\\Site\\Dispatcher\\Dispatcher';
        $dispatcher = new $class();
        $method = new \ReflectionMethod($dispatcher, 'getLayoutData');
        $GLOBALS['moduleFixtureFailure'] = true;
        $before = count(\Joomla\CMS\Log\Log::$entries);
        if ($method->invoke($dispatcher) !== false || count(\Joomla\CMS\Log\Log::$entries) !== $before + 1) {
            throw new \RuntimeException($element . ' did not isolate helper failure');
        }
        $GLOBALS['moduleFixtureFailure'] = false;
        $GLOBALS['moduleFixturePayload'] = $payload;
        if (in_array($element, ['teamplayers', 'firstleagueoverview', 'eventsranking',
            'teamstatistics_counter', 'matches'], true)) {
            \Joomla\CMS\Factory::$fail = true;
            if ($method->invoke($dispatcher) !== false) {
                throw new \RuntimeException($element . ' did not isolate database failure');
            }
            \Joomla\CMS\Factory::$fail = false;
        }
        $result = $method->invoke($dispatcher);
        if (!is_array($result) || $result[$key] !== $expected
            || $result['module'] !== $module || $result['params'] !== $params
            || $result['app'] !== $appContext || $result['input'] !== $inputContext
            || $result['template'] !== 'cassiopeia') {
            throw new \RuntimeException($element . ' changed valid layout data');
        }

        if ($element === 'calendar') {
            $GLOBALS['moduleFixturePayload'] = null;
            $before = count(\Joomla\CMS\Log\Log::$entries);
            if ($method->invoke($dispatcher) !== false
                || count(\Joomla\CMS\Log\Log::$entries) !== $before + 1) {
                throw new \RuntimeException('Calendar accepted invalid helper data');
            }
        }

        $context = $GLOBALS['moduleFixtureData'];
        $GLOBALS['moduleFixtureData'] = false;
        if ($method->invoke($dispatcher) !== false) {
            throw new \RuntimeException($element . ' ignored Joomla skip decision');
        }
        $GLOBALS['moduleFixtureData'] = $context;
    }

    foreach (\Joomla\CMS\Log\Log::$entries as [$message, $level, $category]) {
        if (str_contains($message, 'private ') || !str_contains($message, 'RuntimeException')
            || $level !== \Joomla\CMS\Log\Log::ERROR || $category !== 'com_sportsmanagement') {
            throw new \RuntimeException('Module diagnostic exposed private exception details');
        }
    }
    echo "Eight native module dispatchers isolate optional helper and database failures.\n";
}
