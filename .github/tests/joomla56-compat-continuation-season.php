<?php
/**
 * Verify project-scoped current-season joins and PHP 8-safe imported records.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Keep translated country and federation labels deterministic. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\CMS\Log {
    final class Log
    {
        public const ERROR = 1;
        public static array $entries = [];

        /** Record diagnostic information without exposing database secrets. */
        public static function add(string $message, int $type, string $category): void
        {
            self::$entries[] = [$message, $type, $category];
        }
    }
}

namespace Joomla\CMS\Uri {
    final class Uri
    {
        /** Return a fixed root for flag image assertions. */
        public static function root(): string { return 'https://example.org/'; }
    }
}

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 1; }
}

namespace Joomla\Registry {
    final class Registry
    {
        public function __construct(private array $values = []) {}

        /** Retrieve a module configuration value without Joomla bootstrap. */
        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementDatabaseResolver
    {
        /** Keep the fixture database when the active selector is valid. */
        public static function resolve(
            \Joomla\Database\DatabaseInterface $database,
            int $selector
        ): \Joomla\Database\DatabaseInterface {
            return $database;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/modules/mod_sportsmanagement_act_season/src/Helper/ActSeasonHelper.php';

    final class ActSeasonQueryFixture
    {
        public array $joins = [];
        public array $filters = [];

        /** Accept a column selection for the query contract test. */
        public function select(array $columns): self { return $this; }

        /** Record the source table without hitting a database. */
        public function from(string $table): self { return $this; }

        /** Track every native Joomla SQL join for project ownership. */
        public function join(string $type, string $condition): self
        {
            $this->joins[] = $condition;
            return $this;
        }

        /** Accept a SQL filter expression without changing the fixture. */
        public function where(string $condition): self { return $this; }

        /** Accept an integer list bound by the Joomla query builder. */
        public function whereIn(string $column, array $values, int $type): self { return $this; }

        /** Accept the requested stable sort order for current projects. */
        public function order(array $columns): self { return $this; }
    }

    final class ActSeasonDatabaseFixture implements \Joomla\Database\DatabaseInterface
    {
        public ?ActSeasonQueryFixture $query = null;
        public bool $fail = false;
        public ?array $rows = null;

        /** Return a query spy or a secret-bearing simulated SQL exception. */
        public function createQuery(): ActSeasonQueryFixture
        {
            if ($this->fail) {
                throw new \RuntimeException('SQLSTATE password=private-secret');
            }

            return new ActSeasonQueryFixture();
        }

        /** Leave table identifiers readable for ownership checks. */
        public function quoteName(string $identifier, ?string $alias = null): string
        {
            return $identifier;
        }

        /** Store the prepared native query without executing SQL. */
        public function setQuery(ActSeasonQueryFixture $query): void
        {
            $this->query = $query;
        }

        /** Return a mix of valid and malformed legacy import records. */
        public function loadObjectList(): array
        {
            return $this->rows ?? [
                (object) [
                    'id' => '0005', 'name' => 'Liga', 'project_alias' => 'main',
                    'round_id' => '0012', 'round_alias' => 'final',
                    'country' => 'deu', 'alpha2' => 'de', 'country_name' => 'Germany',
                    'country_picture' => '', 'federation' => '0007', 'federation_name' => 'Europa',
                ],
                (object) [
                    'id' => ['100'], 'name' => 'Invalid', 'federation' => 1,
                ],
                ['id' => 200],
                (object) [
                    'id' => 6, 'name' => ['not text'], 'project_alias' => ['bad'],
                    'round_id' => '12trailing', 'round_alias' => new \stdClass(),
                    'country' => ['invalid'], 'alpha2' => false,
                    'country_name' => ['invalid'], 'country_picture' => new \stdClass(),
                    'federation' => true, 'federation_name' => new \stdClass(),
                ],
            ];
        }
    }

    $database = new ActSeasonDatabaseFixture();
    $params = new \Joomla\Registry\Registry(['cfg_which_database' => 0, 'cfg_flags_css' => 1]);
    $app = new class implements \Joomla\CMS\Application\CMSApplicationInterface {
        public array $messages = [];
        /** Record frontend errors so successful queries can assert none. */
        public function enqueueMessage(string $message, string $type): void
        {
            $this->messages[] = [$message, $type];
        }
    };

    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        $data = (new \Diddipoeler\Module\SportsManagementActSeason\Site\Helper\ActSeasonHelper())
            ->getData([1], $params, $app, $database);
    } finally {
        restore_error_handler();
    }

    if ($app->messages !== [] || count($data['list']) !== 2
        || $data['list'][0]->project_slug !== '5:main'
        || $data['list'][0]->roundcode !== '12:final'
        || $data['list'][0]->country !== 'DEU'
        || $data['list'][0]->federation !== 7
        || $data['federations'][7]->name !== 'Europa'
        || $data['list'][1]->name !== ''
        || $data['list'][1]->roundcode !== ''
        || $data['list'][1]->federation !== 0
        || $data['list'][1]->country !== ''
        || !isset($data['countriesByFederation'][7]['DEU'])) {
        throw new \RuntimeException('Current-season import rows were not validated consistently.');
    }

    $federationRows = [
        (object) ['federation' => '0007', 'federation_name' => 'Regional'],
        (object) ['federation' => 7, 'federation_name' => 'Duplicate'],
        (object) ['federation' => 3, 'federation_name' => ['not a name']],
        (object) ['federation' => '0009', 'federation_name' => null],
        (object) ['federation' => true, 'federation_name' => 'invalid bool'],
        (object) ['federation' => ['1'], 'federation_name' => 'invalid array'],
        (object) ['federation' => '7trailing', 'federation_name' => 'invalid suffix'],
        (object) ['federation' => PHP_INT_MAX . '0', 'federation_name' => 'overflow'],
        (object) ['federation' => 0, 'federation_name' => 'invalid zero'],
        (object) ['federation' => -2, 'federation_name' => 'invalid negative'],
        (object) ['federation' => new \stdClass(), 'federation_name' => 'invalid object'],
        ['federation' => 10, 'federation_name' => 'not an object row'],
    ];

    // Give each object a valid project ID so malformed federation fields,
    // duplicate names and empty names exercise the actual native grouping.
    foreach ($federationRows as $index => $row) {
        if (is_object($row)) {
            $row->id = 100 + $index;
        }
    }
    $federationDb = new ActSeasonDatabaseFixture();
    $federationDb->rows = $federationRows;
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });
    try {
        $federations = (new \Diddipoeler\Module\SportsManagementActSeason\Site\Helper\ActSeasonHelper())
            ->getData([1], $params, $app, $federationDb)['federations'];
    } finally {
        restore_error_handler();
    }
    if (array_keys($federations) !== [3, 9, 7]
        || $federations[7]->name !== 'Regional'
        || $federations[3]->name !== '3'
        || $federations[9]->name !== '9') {
        throw new \RuntimeException('Native federation grouping accepted malformed or duplicate values.');
    }

    $joinedRound = false;
    foreach ($database->query?->joins ?? [] as $join) {
        if (str_contains($join, '#__sportsmanagement_round')
            && str_contains($join, 'r.project_id')
            && str_contains($join, 'pro.id')) {
            $joinedRound = true;
        }
    }

    if (!$joinedRound) {
        throw new \RuntimeException('A current-round lookup was not scoped to the selected project.');
    }

    $empty = ['list' => [], 'federations' => [], 'countriesByFederation' => []];
    $moduleHelper = new \Diddipoeler\Module\SportsManagementActSeason\Site\Helper\ActSeasonHelper();

    // Malformed module settings cannot silently query the default database.
    foreach ([['1'], true, -1, '1garbage', PHP_INT_MAX . '0'] as $selector) {
        $database->query = null;
        $invalid = new \Joomla\Registry\Registry(['cfg_which_database' => $selector]);

        if ($moduleHelper->getData([1], $invalid, $app, $database) !== $empty
            || $database->query !== null || $app->messages !== []
            || \Joomla\CMS\Log\Log::$entries !== []) {
            throw new \RuntimeException('Invalid database selector queried an unexpected connection.');
        }
    }

    $database->fail = true;
    $result = $moduleHelper->getData([1], $params, $app, $database);
    $logs = \Joomla\CMS\Log\Log::$entries;

    if ($result !== $empty
        || $app->messages !== [['JERROR_AN_ERROR_HAS_OCCURRED', 'error']]
        || count($logs) !== 1
        || !str_contains($logs[0][0], 'RuntimeException')
        || str_contains($logs[0][0], 'private-secret')
        || $logs[0][1] !== \Joomla\CMS\Log\Log::ERROR
        || $logs[0][2] !== 'jsmerror') {
        throw new \RuntimeException('Database error disclosure or current-season fallback regression.');
    }

    echo "Module current-season query ownership, input and error privacy passed.\n";
}
