<?php
/**
 * Isolated regression for the related frontend MVC model factory and database context.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class DatabaseFixture implements DatabaseInterface {}
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {
        public function isClient($name): bool;
        public function bootComponent($name): object;
    }

    final class SiteApplication implements CMSApplicationInterface {
        public mixed $rawSelector = 0;
        public bool $site = true;
        public object $component;
        public array $booted = [];

        /** Return the fixture client type. */
        public function isClient($name): bool { return $name === 'site' && $this->site; }
        /** Record the component selected by the production factory. */
        public function bootComponent($name): object {
            $this->booted[] = $name;
            return $this->component;
        }
        /** Supply the raw database option to the real base model. */
        public function getInput(): object {
            return new class($this->rawSelector) {
                /** Store the current unfiltered request value. */
                public function __construct(private mixed $raw) {}
                /** Provide unrelated integer request defaults, but forbid coercing the database mode. */
                public function getInt($name, $default = 0): int {
                    if ($name === 'cfg_which_database') {
                        throw new \RuntimeException('Database selector passed through integer input.');
                    }
                    return $default;
                }
                /** Return the stored value without integer coercion. */
                public function get($name, $default, $filter): mixed {
                    if ($name !== 'cfg_which_database' || $filter !== 'raw') {
                        throw new \RuntimeException('Expected raw database selector.');
                    }
                    return $this->raw;
                }
            };
        }
    }
}

namespace Joomla\CMS {
    final class Factory {
        public static \Joomla\Database\DatabaseInterface $database;
        /** Return the fixture database service container. */
        public static function getContainer(): object {
            return new class {
                /** Expose only the expected Joomla database binding. */
                public function get($key): object {
                    if ($key !== \Joomla\Database\DatabaseInterface::class) {
                        throw new \RuntimeException('Unexpected container service.');
                    }
                    return Factory::$database;
                }
            };
        }
    }
}

namespace Joomla\CMS\MVC\Model {
    abstract class BaseDatabaseModel {
        private \Joomla\Database\DatabaseInterface $db;
        /** Accept Joomla's constructor options in native project subclasses. */
        public function __construct($config = [], $factory = null) {}
        /** Record the actual database bound by the native JSM base model. */
        public function setDatabase(\Joomla\Database\DatabaseInterface $db): void { $this->db = $db; }
        /** Expose the stored database to the native model. */
        protected function getDatabase(): \Joomla\Database\DatabaseInterface { return $this->db; }
    }
}

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {
        public function getMVCFactory(): object;
    }

    final class FactoryFixture {
        public ?object $result = null;
        public array $calls = [];
        /** Record Joomla MVC creation options and return the configured fixture. */
        public function createModel($name, $prefix, array $config): ?object {
            $this->calls[] = [$name, $prefix, $config];
            return $this->result;
        }
    }

    final class ComponentFixture implements MVCFactoryServiceInterface {
        /** Store the fake Joomla MVC factory. */
        public function __construct(private FactoryFixture $factory) {}
        /** Return the factory to the production component boundary. */
        public function getMVCFactory(): object { return $this->factory; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementSiteApplicationResolver {
        public static \Joomla\CMS\Application\SiteApplication $app;
        /** Supply the fixture site application to the real native model. */
        public static function resolve(): \Joomla\CMS\Application\SiteApplication { return self::$app; }
    }
    final class SportsManagementDatabaseResolver {
        public static \Joomla\Database\DatabaseInterface $alternate;
        public static array $selectors = [];
        /** Record the validated selector and return the appropriate test connection. */
        public static function resolve(
            \Joomla\Database\DatabaseInterface $db,
            int $selector
        ): \Joomla\Database\DatabaseInterface {
            self::$selectors[] = $selector;
            return $selector === 1 ? self::$alternate : $db;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Model/SportsManagementModel.php';
    require dirname(__DIR__, 2) . '/site/src/Service/SiteModelFactory.php';
    require dirname(__DIR__, 2) . '/site/src/Model/SportsManagementProjectModel.php';
    foreach (['Hitlist', 'Clubs', 'Matrix', 'Ical', 'Referees', 'Scoresheet', 'Stats', 'Teams', 'Playground', 'Nextmatch'] as $name) {
        require dirname(__DIR__, 2) . '/site/src/Model/' . $name . 'Model.php';
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    final class RelatedFixtureModel extends SportsManagementModel {
        /** Expose the protected database mode for regression assertions. */
        public function mode(): int { return $this->selectedDatabaseMode(); }
        /** Expose the trusted same-connection binding for a regression check. */
        public function bindCheckedConnection(\Joomla\Database\DatabaseInterface $db): void {
            $this->bindResolvedDatabase($db);
        }
    }
    final class WrongFixtureModel extends SportsManagementModel {}
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\RelatedFixtureModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\WrongFixtureModel;
    use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
    use Joomla\CMS\Application\SiteApplication;
    use Joomla\CMS\Factory;
    use Joomla\CMS\MVC\Factory\ComponentFixture;
    use Joomla\CMS\MVC\Factory\FactoryFixture;
    use Joomla\Database\DatabaseFixture;

    /** Fail the regression with a useful diagnostic. */
    function check(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    /** Require the production factory to reject an invalid component context or result. */
    function rejected(callable $call): void {
        try {
            $call();
        } catch (\RuntimeException $error) {
            check($error->getCode() === 500, 'Unexpected failure type or status.');
            return;
        }
        throw new \RuntimeException('Invalid related model creation was accepted.');
    }

    set_error_handler(static function (int $level, string $message): never {
        throw new \ErrorException($message, 0, $level);
    });
    try {
        $app = new SiteApplication();
        SportsManagementSiteApplicationResolver::$app = $app;
        $factory = new FactoryFixture();
        $component = new ComponentFixture($factory);
        $app->component = $component;
        Factory::$database = new DatabaseFixture();
        SportsManagementDatabaseResolver::$alternate = new DatabaseFixture();

        // The real base class must reject coerced input and honour exact legacy zero padding.
        foreach ([[1, 1], ['0001', 1], ['1bad', 0], [[], 0], [true, 0], [1.0, 0], [str_repeat('0', 65) . '1', 0]] as [$raw, $expected]) {
            $app->rawSelector = $raw;
            $model = new RelatedFixtureModel();
            $model->setDatabase(Factory::$database);
            check($model->mode() === $expected, 'Malformed request database mode.');
            check(SiteModelFactory::normalizeDatabaseMode($raw) === $expected, 'Shared presentation database mode diverged from model mode.');
            check(SiteModelFactory::validateDatabaseMode($raw) === ($expected === 1 ? 1 : null), 'Explicit mode validation accepted malformed input.');
            check($model->getSportsManagementDatabase() === ($expected ? SportsManagementDatabaseResolver::$alternate : Factory::$database), 'Wrong resolved database instance.');
        }

        // Native constructors must initialise their retained presentation/legacy
        // fields with the same mode as the actual database binding.
        foreach ([0, '0', '0000'] as $raw) {
            check(SiteModelFactory::validateDatabaseMode($raw) === 0, 'Valid explicit primary mode was rejected.');
        }
        foreach ([[1, 1], ['0001', 1], ['1suffix', 0], [[], 0], [true, 0], [1.0, 0], [2, 0]] as [$raw, $expected]) {
            $app->rawSelector = $raw;
            foreach (['Hitlist', 'Clubs', 'Matrix', 'Ical', 'Referees', 'Scoresheet', 'Stats', 'Teams', 'Playground', 'Nextmatch'] as $name) {
                $class = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $name . 'Model';
                $native = new $class();
                $native->setDatabase(Factory::$database);
                $mode = $name === 'Nextmatch' ? $native->getDatabaseSelector() : $class::$cfg_which_database;
                check($mode === $expected, $name . ' constructor coerced the raw database option.');
                check($native->getSportsManagementDatabase() === ($expected ? SportsManagementDatabaseResolver::$alternate : Factory::$database),
                    $name . ' selected different presentation and database modes.');
            }
        }

        // A re-bound scoresheet must reuse the connection already selected by the instance,
        // not resolve a new one using the stale public static compatibility mirror.
        $app->rawSelector = 0;
        $scoresheet = new \Diddipoeler\Component\SportsManagement\Site\Model\ScoresheetModel();
        $scoresheet->setDatabaseSelector(1);
        $callsBeforeRead = count(SportsManagementDatabaseResolver::$selectors);
        $dbForRead = (new \ReflectionMethod($scoresheet, 'database'))->invoke($scoresheet, 1);
        check($dbForRead === SportsManagementDatabaseResolver::$alternate
            && count(SportsManagementDatabaseResolver::$selectors) === $callsBeforeRead,
            'Scoresheet did not reuse the rebound database instance.');

        // Explicit caller selection wins over conflicting request state in both directions.
        foreach ([[0, 1], [1, 0], [1, 8]] as [$raw, $selector]) {
            $app->rawSelector = $raw;
            $model = new RelatedFixtureModel();
            $factory->result = $model;
            $created = SiteModelFactory::create($app, RelatedFixtureModel::class, $selector);
            $expected = $selector === 1 ? 1 : 0;
            check($created === $model && $created->mode() === $expected, 'Explicit related model mode lost.');
            check($created->getSportsManagementDatabase() === ($expected ? SportsManagementDatabaseResolver::$alternate : Factory::$database), 'Wrong explicit related database binding.');
            check($factory->calls[array_key_last($factory->calls)] === ['RelatedFixture', 'Site', ['ignore_request' => true]], 'Wrong Joomla MVC factory options.');
        }

        // Compatibility callers without an explicit mode use strict raw input;
        // related factory configuration survives except unsafe request-state loading.
        foreach ([['0001', 1], ['1suffix', 0], [[], 0]] as [$raw, $expected]) {
            $app->rawSelector = $raw;
            $model = new RelatedFixtureModel();
            $factory->result = $model;
            $created = SiteModelFactory::create($app, RelatedFixtureModel::class, null, [
                'ignore_request' => false, 'name' => 'fixture',
            ]);
            check($created->mode() === $expected, 'Implicit selector was coerced.');
            check($factory->calls[array_key_last($factory->calls)] === [
                'RelatedFixture', 'Site', ['ignore_request' => true, 'name' => 'fixture'],
            ], 'Factory lost config or enabled request-state processing.');
        }

        // Reusing a writer's actual connection must not resolve a new fallback.
        $calls = count(SportsManagementDatabaseResolver::$selectors);
        $model->bindCheckedConnection(SportsManagementDatabaseResolver::$alternate);
        check($model->getSportsManagementDatabase() === SportsManagementDatabaseResolver::$alternate,
            'Same-connection binding did not retain the supplied instance.');
        check(count(SportsManagementDatabaseResolver::$selectors) === $calls, 'Already authorised connection was resolved again.');

        $count = count($app->booted);
        rejected(static fn () => SiteModelFactory::create($app, 'Other\\Model', 0));
        check(count($app->booted) === $count, 'Invalid class escaped validation.');
        $app->site = false;
        rejected(static fn () => SiteModelFactory::create($app, RelatedFixtureModel::class, 0));
        check(count($app->booted) === $count, 'Non-site client booted the component.');
        $app->site = true;

        $app->component = new \stdClass();
        rejected(static fn () => SiteModelFactory::create($app, RelatedFixtureModel::class, 0));
        $app->component = $component;
        foreach ([null, new \stdClass(), new WrongFixtureModel()] as $invalid) {
            $factory->result = $invalid;
            $calls = count(SportsManagementDatabaseResolver::$selectors);
            rejected(static fn () => SiteModelFactory::create($app, RelatedFixtureModel::class, 1));
            check(count(SportsManagementDatabaseResolver::$selectors) === $calls, 'Wrong model was rebound.');
        }
        check(array_unique($app->booted) === ['com_sportsmanagement'], 'Wrong booted component.');
    } finally {
        restore_error_handler();
    }

    echo "Related native site model factory and database context OK\n";
}
