<?php
/**
 * Joomla 5/6 compact frontend result-write integrity regression.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryInterface {}
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $name): string { return $name; }
        public static function sprintf(string $name, mixed ...$args): string { return $name; }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        public const ERROR = 400;
        public static array $errors = [];
        public static function add(string $message, int $level, string $category): void {
            self::$errors[] = $message;
        }
    }
}
namespace Joomla\Database {
    class ParameterType {
        public const INTEGER = 'integer';
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class SportsManagementDateHelper {
        public static function toSqlDate(string $value): ?string {
            return $value;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    /**
     * Isolated access-model stand-in for direct compact-results model tests.
     *
     * The actual controller performs its own access checks; the write model
     * must also call its native access model before updating matches.
     */
    class ResultsAccessModel
    {
        /** @var array<int,array<int,int>> Match lists inspected by the model. */
        public static array $checks = [];
        public static array $checkedConnections = [];
        private ?object $writerDatabase = null;

        /**
         * Accept the database selector used by the tested write operation.
         *
         * @param int $databaseSelector Source database selection.
         * @return void
         */
        public function setDatabaseSelector(int $databaseSelector): void
        {
        }

        /** Record the connection already selected by the native writer. */
        public function useWriterDatabase(object $database): void
        {
            $this->writerDatabase = $database;
        }

        /**
         * Accept the current project scope for the access check.
         *
         * @param int $projectId Authorized project ID.
         * @return void
         */
        public function setProjectId(int $projectId): void
        {
        }

        /**
         * Permit isolated fixture writes while recording all access checks.
         *
         * @param array<int,int> $ids Selected match IDs.
         * @return bool True for the stub's authorized test identity.
         */
        public function canEditMatches(array $ids): bool
        {
            if ($this->writerDatabase !== SportsManagementModel::$db) {
                throw new \RuntimeException('ACL check did not reuse the writer connection.');
            }
            self::$checks[] = $ids;
            self::$checkedConnections[] = $this->writerDatabase;

            return true;
        }
    }

    class SportsManagementModel {
        public static ?object $db = null;
        public static ?object $app = null;
        public static int $databaseMode = 0;
        /** Return the writer's explicit database selection, not request input. */
        protected function selectedDatabaseMode(): int { return self::$databaseMode; }
        public function __construct($config = [], ?\Joomla\CMS\MVC\Factory\MVCFactoryInterface $factory = null) {}
        protected function siteApplication(): object { return self::$app; }
        protected function getDatabase(): object { return self::$db; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SiteModelFactory {
        public static array $modes = [];

        /** Supply the access-model fixture and retain the explicit writer mode. */
        public static function create(object $app, string $modelClass, int $selector): object {
            if ($modelClass !== \Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel::class) {
                throw new \RuntimeException('Wrong related model class for result ACL.');
            }
            self::$modes[] = $selector;
            return new \Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel();
        }
    }
}
namespace {
    define('_JEXEC', 1);

    class QueryStub {
        public mixed $selection = null;
        public array $bindings = [];
        public function select(mixed $selection): self {
            $this->selection = $selection;
            return $this;
        }
        public function from(string $table): self { return $this; }
        public function where(string $expr): self { return $this; }
        public function join(string $type, string $expr): self { return $this; }
        public function bind(string $key, mixed $value, mixed $kind): self {
            $this->bindings[$key] = $value;
            return $this;
        }
    }
    class DbStub {
        private ?QueryStub $current = null;
        public array $saved = [];
        public array $queries = [];
        public bool $writeFailure = false;
        public bool $modeReadFailure = false;
        public array $legMatches = [101 => true, 102 => false];
        public function createQuery(): QueryStub { return new QueryStub(); }
        public function quoteName(string $name, string $alias = ''): string {
            return $name;
        }
        public function setQuery(QueryStub $query, int $offset = 0, int $limit = -1): self {
            $this->current = $query;
            $this->queries[] = $query;
            return $this;
        }
        public function loadResult(): mixed {
            if (str_contains((string) $this->current->selection, 'use_legs')) {
                if ($this->modeReadFailure) {
                    throw new \RuntimeException('Unreachable project scoring settings');
                }
                return (int) ($this->legMatches[(int) ($this->current->bindings[':matchId'] ?? 0)] ?? false);
            }
            return '2026-10-10 16:00:00';
        }
        public function updateObject(string $table, object $record, string $key, bool $nulls = false): void {
            if ($this->writeFailure) {
                throw new \RuntimeException('Sensitive DB password abc-private-xyz');
            }
            if ($table !== '#__sportsmanagement_match' || $key !== 'id') {
                throw new \RuntimeException('Unexpected result-table update.');
            }
            $this->saved[] = clone $record;
        }
    }
    class PostInputStub {
        public function getArray(): array { return []; }
        public function get(string $key, mixed $default, string $filter): mixed {
            return $default;
        }
    }
    class ApplicationStub {
        public object $post;
        public array $messages = [];
        public function __construct() { $this->post = new PostInputStub(); }
        public function getInput(): self { return $this; }

        /**
         * Supply predictable project and database selectors for access checks.
         *
         * @param string $key Requested Joomla integer input field.
         * @param int $default Default value for unrecognized fields.
         * @return int Safe test project ID or requested default.
         */
        public function getInt(string $key, int $default = 0): int
        {
            return $key === 'p' ? 5 : $default;
        }
        public function enqueueMessage(string $key, string $type = 'message'): void {
            $this->messages[] = ['key' => $key, 'type' => $type];
        }
    }

    $root = dirname(__DIR__, 2);
    require_once $root . '/site/src/Model/ResultsEditModel.php';

    $base = \Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel::class;
    $db = new DbStub();
    $app = new ApplicationStub();
    $base::$db = $db;
    $base::$app = $app;
    $base::$databaseMode = 1; // Explicit selection differs from the request's zero.
    $model = new \Diddipoeler\Component\SportsManagement\Site\Model\ResultsEditModel();

    $payload = [
        // These untrusted fields MUST NOT select competition scoring rules
        // or move an authorized match to another league/team/project.
        'use_legs' => 0,
        'round_id101' => 999,
        'division_id101' => 999,
        'projectteam1_id101' => 999,
        'projectteam2_id101' => 999,
        'content_id101' => 999,
        'match_number101' => 'R1',
        'team1_result101' => 90,
        'team2_result101' => 90,
        'team1_result_split101' => ['4', '0'],
        'team2_result_split101' => ['2', '3'],
        'match_result_type101' => 2,
        'crowd101' => 150,
    ];
    if (!$model->saveShort($payload, [101, 101])) {
        throw new \RuntimeException('Cannot save valid leg competition result.');
    }
    if (\Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory::$modes !== [1]
        || \Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel::$checkedConnections !== [$db]) {
        throw new \RuntimeException('Result write did not preserve the explicit database and same-connection ACL.');
    }
    if (count($db->saved) !== 1) {
        throw new \RuntimeException('Duplicate selected match ID caused duplicate database writes.');
    }
    $row = $db->saved[0];
    if (($row->team1_result ?? null) !== 1 || ($row->team2_result ?? null) !== 1) {
        throw new \RuntimeException('Leg scoring trusted client-supplied use_legs instead of the project.');
    }
    if (($row->team1_result_split ?? '') !== '4;0'
        || ($row->team2_result_split ?? '') !== '2;3') {
        throw new \RuntimeException('Submitted split scores were not persisted.');
    }
    foreach (['round_id', 'division_id', 'projectteam1_id', 'projectteam2_id', 'content_id'] as $field) {
        if (property_exists($row, $field)) {
            throw new \RuntimeException('Results endpoint allowed reassignment of ' . $field);
        }
    }
    if (($row->match_number ?? null) !== 'R1' || ($row->crowd ?? null) !== 150) {
        throw new \RuntimeException('Legitimate result form data was discarded.');
    }

    $db->saved = [];
    // A tampered flag must also be unable to force leg-based score calculation.
    if (!$model->saveShort([
        'use_legs' => 1,
        'team1_result102' => '2',
        'team2_result102' => '1',
    ], [102])) {
        throw new \RuntimeException('Normal result write failed.');
    }
    $row = $db->saved[0];
    if (($row->team1_result ?? null) !== '2' || ($row->team2_result ?? null) !== '1') {
        throw new \RuntimeException('Normal result accepted forged leg competition mode.');
    }

    $db->saved = [];
    // Updating a match number without split fields must not reset leg scores.
    if (!$model->saveShort([
        'match_number101' => 'R2',
        'use_legs' => 0,
        'team1_result101' => 999,
    ], [101])) {
        throw new \RuntimeException('Partial leg form save failed.');
    }
    $row = $db->saved[0];
    foreach (['team1_result', 'team2_result', 'team1_result_split', 'team2_result_split'] as $field) {
        if (property_exists($row, $field)) {
            throw new \RuntimeException('Partial form cleared protected leg score field: ' . $field);
        }
    }
    $db->saved = [];
    $db->modeReadFailure = true;
    if ($model->saveShort([
        'use_legs' => 0,
        'team1_result101' => 6,
        'team2_result101' => 2,
    ], [101])) {
        throw new \RuntimeException('A scoring rules read failure must reject the result write.');
    }
    if ($db->saved !== []) {
        throw new \RuntimeException('A scoring rules read failure still updated a match.');
    }
    $db->modeReadFailure = false;
    $db->writeFailure = true;
    if ($model->saveShort(['match_number101' => 'R3'], [101])) {
        throw new \RuntimeException('Database write failure was reported as success.');
    }
    $last = end($app->messages);
    if (($last['key'] ?? '') !== 'JERROR_AN_ERROR_HAS_OCCURRED'
        || ($last['type'] ?? '') !== 'error') {
        throw new \RuntimeException('Database failure exposed internal details or lacked error feedback.');
    }
    foreach ($app->messages as $message) {
        if (str_contains($message['key'], 'abc-private-xyz')) {
            throw new \RuntimeException('Sensitive driver errors leaked into frontend messages.');
        }
    }
    // Invalid nested form values must be rejected before any writes, even
    // when the user selected one valid match followed by a malformed one.
    $db->writeFailure = false;
    $db->saved = [];
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        foreach ([
            ['match_date101' => ['2026-10-10']],
            ['match_time101' => ['12:00']],
            ['match_number101' => new \stdClass()],
            ['crowd101' => true],
            ['team1_result101' => ['5']],
            ['team1_result_split101' => [['2']]],
            ['team2_result_split101' => '1;2'],
            ['team1_result_split101' => array_fill(0, 101, '1')],
        ] as $invalid) {
            $beforeQueries = count($db->queries);

            if ($model->saveShort($invalid, [101, 102]) !== false
                || $db->saved !== [] || count($db->queries) !== $beforeQueries) {
                throw new \RuntimeException('Malformed compact result payload reached a database query or write.');
            }
        }

        $beforeQueries = count($db->queries);

        if ($model->saveShort([], range(1, 501)) !== false
            || count($db->queries) !== $beforeQueries || $db->saved !== []) {
            throw new \RuntimeException('Unbounded direct-model match selection was accepted.');
        }
    } finally {
        restore_error_handler();
    }

    if (!$model->saveShort(['match_number102' => 'VALID'], [102])
        || count($db->saved) !== 1
        || ($db->saved[0]->match_number ?? null) !== 'VALID') {
        throw new \RuntimeException('Preflight validation broke legitimate compact result updates.');
    }

    echo "Joomla 5/6 compact results integrity and error handling OK\n";
}
