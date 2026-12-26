<?php
/**
 * Standalone regression for the real legacy SportsManagement site model bases.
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
namespace Joomla\CMS\Application {
    class SiteApplication
    {
        /** Store the request input fixture. */
        public function __construct(private object $input) {}
        /** Return the same request input for every model. */
        public function getInput(): object { return $this->input; }
    }
}
namespace Joomla\CMS {
    class Factory
    {
        public static object $container;
        /** Return the fixture dependency injection container. */
        public static function getContainer(): object { return self::$container; }
    }
}
namespace Joomla\CMS\Log {
    class Log
    {
        public const ALL = 0;
        /** Accept legacy logger registration without external side effects. */
        public static function addLogger(array $options, int $priority, array $categories): void {}
    }
}
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel
    {
        public \Joomla\Database\DatabaseInterface $database;
        /** Accept the legacy model constructor configuration. */
        public function __construct(array $config = []) {}
        /** Record the exact driver bound by the real legacy model. */
        public function setDatabase(\Joomla\Database\DatabaseInterface $db): void { $this->database = $db; }
    }
    class ListModel extends BaseDatabaseModel {}
    class AdminModel extends BaseDatabaseModel {}
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementDatabaseResolver
    {
        public static \Joomla\Database\DatabaseInterface $external;
        public static array $selectors = [];
        /** Record the raw selector outcome and simulate local/external resolution. */
        public static function resolve(\Joomla\Database\DatabaseInterface $db, int $selector): \Joomla\Database\DatabaseInterface
        {
            self::$selectors[] = $selector;
            return $selector === 1 ? self::$external : $db;
        }
    }
}
namespace {
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\Database\DatabaseInterface;
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver as Resolver;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Legacy/LegacySiteLibraryAliases.php';
    \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteLibraryAliases::registerModels();
    foreach (['JSMModelSite', 'JSMModelListSite', 'JSMModelLegacySite'] as $alias) {
        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Legacy\\' . $alias;
        if ((new \ReflectionClass($alias))->getName() !== $native) {
            throw new \RuntimeException('Expected namespaced model alias: ' . $alias);
        }
    }


    final class FixtureDriver implements DatabaseInterface
    {
        /** Create a distinct query object retaining its originating connection. */
        public function createQuery(): object { return (object) ['driver' => $this]; }
    }

    $local = new FixtureDriver();
    Resolver::$external = new FixtureDriver();
    $input = new class {
        public mixed $raw = 0;
        /** Return the uncoerced database request value. */
        public function get(string $key, mixed $default, string $filter): mixed
        {
            if ($key !== 'cfg_which_database' || $filter !== 'raw') {
                throw new \RuntimeException('Expected unfiltered database selector.');
            }
            return $this->raw;
        }
        /** Supply the component and view request context. */
        public function getCmd(string $key): string { return $key === 'option' ? 'com_sportsmanagement' : 'results'; }
    };
    $app = new SiteApplication($input);
    \Joomla\CMS\Factory::$container = new class($local, $app) {
        /** Store the local driver and active site application. */
        public function __construct(private DatabaseInterface $db, private SiteApplication $app) {}
        /** Return only supported Joomla services. */
        public function get(string $key): object
        {
            return match ($key) {
                DatabaseInterface::class => $this->db,
                SiteApplication::class => $this->app,
                default => throw new \RuntimeException('Unexpected service: ' . $key),
            };
        }
    };

    // Treat dynamic-property deprecations as failures in the real model bases.
    set_error_handler(
        /** Convert PHP diagnostics into test failures. */
        static function (int $severity, string $message, string $file, int $line): bool {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }
    );
    try {
        $admin = new \JSMModelSite();
        if ($admin->jsmapp !== $app || $admin->jsmjinput !== $input
            || $admin->jsmoption !== 'com_sportsmanagement' || $admin->jsmview !== 'results') {
            throw new \RuntimeException('Legacy admin-style site context changed.');
        }

        foreach ([
            [0, 0], [1, 1], ['0', 0], ['1', 1], ['0001', 1],
            [str_repeat('0', 63) . '1', 1], [str_repeat('0', 64) . '1', 0],
            ['1junk', 0], ['1.5', 0], [' 1', 0], [true, 0], [1.0, 0], [['1'], 0],
        ] as [$raw, $selector]) {
            $input->raw = $raw;
            foreach ([\JSMModelListSite::class, \JSMModelLegacySite::class] as $class) {
                $before = count(Resolver::$selectors);
                $model = new $class();
                $expected = $selector === 1 ? Resolver::$external : $local;
                if (count(Resolver::$selectors) !== $before + 1
                    || Resolver::$selectors[$before] !== $selector
                    || $model->jsmdb !== $expected || $model->database !== $expected
                    || $model->jsmquery->driver !== $expected
                    || $model->jsmapp !== $app || $model->jsmjinput !== $input) {
                    throw new \RuntimeException('Legacy model database or context regression: ' . $class);
                }
                if ($model instanceof \JSMModelListSite) {
                    foreach (['jsmsubquery1', 'jsmsubquery2', 'jsmsubquery3'] as $name) {
                        if ($model->{$name}->driver !== $expected) {
                            throw new \RuntimeException('Legacy subquery driver changed: ' . $name);
                        }
                    }
                }
            }
        }
    } finally {
        restore_error_handler();
    }

    echo "Legacy frontend model runtime regression: OK\n";
}
