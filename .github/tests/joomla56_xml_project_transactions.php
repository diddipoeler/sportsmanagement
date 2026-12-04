<?php
/**
 * Regression test for XML project import transaction orchestration.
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
namespace Joomla\CMS\Log {
    class Log {
        public const WARNING = 1;
        public static array $events = [];
        public static bool $fail = false;
        /** Capture warnings or simulate a logging failure. */
        public static function add($message, $priority, $category): void {
            if (self::$fail) {
                throw new \RuntimeException('Logger unavailable');
            }
            self::$events[] = [$message, $priority, $category];
        }
    }
}
namespace Fixture {
    /** Capture the actual finalizer's SQL batch writes without a live database. */
    final class BatchQuery {
        public string $operation = '';
        public string $table = '';
        public array $conditions = [];
        public string $assignment = '';

        /** Capture a scoped UPDATE. */
        public function update(string $table): self {
            $this->operation = 'update';
            $this->table = $table;
            return $this;
        }

        /** Capture a scoped DELETE. */
        public function delete(string $table): self {
            $this->operation = 'delete';
            $this->table = $table;
            return $this;
        }

        /** Capture the CASE assignment for a reference update. */
        public function set(string $assignment): self {
            $this->assignment = $assignment;
            return $this;
        }

        /** Retain the match or project-team scope. */
        public function where(string $condition): self {
            $this->conditions[] = $condition;
            return $this;
        }
    }
    final class Driver implements \Joomla\Database\DatabaseInterface {
        public array $events = [];
        public array $failures = [];
        public array $blockers = [];
        public array $engines = [];
        public bool $exerciseBatches = false;
        public array $batchQueries = [];
        public array $pendingWrites = [];
        public array $committedWrites = [];
        public ?string $falseBatch = null;
        private bool $inTransaction = false;
        private BatchQuery $query;

        /** Record operations in order and throw the configured original exception. */
        public function record(string $event): void {
            $this->events[] = $event;
            if (isset($this->failures[$event])) {
                throw $this->failures[$event];
            }
        }

        /** Start a transaction and initialise its simulated pending writes. */
        public function transactionStart(): void {
            $this->record('start');
            $this->inTransaction = true;
            $this->pendingWrites = [];
        }

        /** Publish simulated pending writes only after a successful commit. */
        public function transactionCommit(): void {
            $this->record('commit');
            $this->committedWrites = array_merge($this->committedWrites, $this->pendingWrites);
            $this->pendingWrites = [];
            $this->inTransaction = false;
        }

        /** Discard pending writes on rollback, retaining the original failure. */
        public function transactionRollback(): void {
            $this->record('rollback');
            $this->pendingWrites = [];
            $this->inTransaction = false;
        }

        /** Return the fixture query builder used by the real finalizer. */
        public function createQuery(): BatchQuery { return new BatchQuery(); }

        /** Quote a trusted fixture SQL identifier. */
        public function quoteName(string $name): string { return '[' . $name . ']'; }

        /** Capture the query awaiting execution. */
        public function setQuery(BatchQuery $query): void { $this->query = $query; }

        /** Record each actual finalizer batch and simulate its write outcome. */
        public function execute(): bool {
            $event = $this->query->operation . ':' . (count($this->batchQueries) + 1);
            $this->batchQueries[] = $this->query;
            $this->record($event);
            if ($this->falseBatch === $event) {
                return false;
            }
            if ($this->inTransaction) {
                $this->pendingWrites[] = $event;
            } else {
                $this->committedWrites[] = $event;
            }
            return true;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class DatabaseEngineMigrationService {
        /** Store the connection used for readiness inspection. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Return the configured standalone table engine metadata and record the inspection. */
        public function inspect(): array {
            $this->database->record('inspect');
            return $this->database->engines;
        }
        /**
         * Return the fixture's configured project transaction blockers.
         * Record the metadata inspection so tests can verify readiness checks
         * occur before project writes and transaction startup.
         *
         * @return array Configured missing or nontransactional table identifiers.
         */
        public function xmlProjectTransactionBlockers(): array {
            $this->database->record('inspect');
            return $this->database->blockers;
        }
    }
    class XmlProjectReferenceImportService {
        /** Retain the same destination connection for reference writes. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Simulate preparation of project references and identifiers. */
        public function prepare($post, $parsed, $step, $id): array {
            $this->database->record('references');
            return ['post' => $post, 'projectId' => 42, 'messages' => ['references']];
        }
    }
    class XmlProjectTemplateImportService {
        /** Retain the same connection for template writes. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Simulate template import. */
        public function import(...$args): array {
            $this->database->record('templates');
            return ['messages' => ['templates' => 'ok']];
        }
    }
    class XmlProjectStructureImportService {
        /** Retain the same connection for project structure writes. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Simulate project structure import and mapping generation. */
        public function import(...$args): array {
            $this->database->record('structure');
            return ['maps' => [], 'messages' => ['structure' => 'ok']];
        }
    }
    class XmlProjectContinuationService {
        /** Retain the same connection for dependent record writes. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Simulate continuation and preservation of previous messages. */
        public function import($post, $parsed, $maps, $messages, ...$args): array {
            $this->database->record('continuation');
            if ($this->database->exerciseBatches) {
                $service = new XmlProjectFinalizerService($this->database);
                $remap = new \ReflectionMethod($service, 'remapMemberReferences');
                $remap->invoke($service, '#__sportsmanagement_match_player', 'teamplayer_id', [12 => 15, 15 => 27], range(1, 501));
                $cleanup = new \ReflectionMethod($service, 'deleteProjectStagingRows');
                $cleanup->invoke($service, '#__sportsmanagement_team_player', range(1, 501));
            }
            return $messages + ['continuation' => 'ok'];
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectImportService;
    use Fixture\Driver;
    use Joomla\CMS\Log\Log;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectImportService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectFinalizerService.php';

    /** Assert a transaction orchestration invariant. */
    function verifyTransaction(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    /** Execute the actual project orchestrator with simulated import writers. */
    function runImport(Driver $driver, string $step = '1000'): array {
        return (new XmlProjectImportService($driver))->import(['season' => 1], [], $step, 1, '1.0');
    }

    /** Capture the exception produced by a failing import. */
    function captureFailure(Driver $driver): \Throwable {
        try {
            runImport($driver);
        } catch (\Throwable $exception) {
            return $exception;
        }
        throw new \LogicException('Expected import failure');
    }

    $stages = ['references', 'templates', 'structure', 'continuation'];
    $driver = new Driver();
    $messages = runImport($driver);
    verifyTransaction($driver->events === ['inspect', 'start', ...$stages, 'commit'], 'Incorrect successful transaction order');
    verifyTransaction(count($messages) === 4 && $messages['continuation'] === 'ok', 'Import result changed');
    verifyTransaction(Log::$events === [], 'Unexpected success warning');

    $driver = new Driver();
    runImport($driver, '14');
    verifyTransaction($driver->events === ['inspect', 'start', 'references', 'commit'], 'Short import stage order changed');

    foreach (['start', ...$stages, 'commit'] as $point) {
        $driver = new Driver();
        $original = new \RuntimeException('Simulated ' . $point . ' failure');
        $driver->failures[$point] = $original;
        verifyTransaction(captureFailure($driver) === $original, 'Original exception lost: ' . $point);
        $sequence = ['inspect', 'start', ...$stages, 'commit'];
        $expected = array_slice($sequence, 0, array_search($point, $sequence, true) + 1);
        if ($point !== 'start') {
            $expected[] = 'rollback';
        }
        verifyTransaction($driver->events === $expected, 'Wrong failure sequence: ' . $point);
    }

    $driver = new Driver();
    $driver->failures['structure'] = new \RuntimeException('Original import failure');
    $driver->failures['rollback'] = new \RuntimeException('Private rollback details');
    $exception = captureFailure($driver);
    verifyTransaction($exception->getCode() === 500 && $exception->getPrevious() === $driver->failures['structure'], 'Rollback failure lost original cause');
    verifyTransaction($driver->events === ['inspect', 'start', 'references', 'templates', 'structure', 'rollback'], 'Wrong rollback failure sequence');
    verifyTransaction(count(Log::$events) === 1 && !str_contains(Log::$events[0][0], 'Private rollback details'), 'Incorrect rollback warning');

    foreach (['myisam', 'metadata'] as $mode) {
        Log::$events = [];
        $driver = new Driver();
        if ($mode === 'myisam') {
            $driver->blockers = ['match' => 'MYISAM'];
        } else {
            $driver->failures['inspect'] = new \RuntimeException('Metadata unavailable');
        }
        runImport($driver);
        verifyTransaction($driver->events === ['inspect', ...$stages], 'Legacy mode changed: ' . $mode);
        verifyTransaction(count(Log::$events) === 1, 'Missing legacy warning');
    }

    $driver = new Driver();
    $driver->blockers = ['match' => 'MYISAM'];
    $driver->failures['templates'] = new \RuntimeException('Legacy import failed');
    Log::$fail = true;
    verifyTransaction(captureFailure($driver) === $driver->failures['templates'], 'Logging masked legacy error');
    verifyTransaction($driver->events === ['inspect', 'references', 'templates'], 'Legacy failure retried or rolled back');

    // PHP engine errors must receive the same rollback protection as exceptions.
    Log::$fail = false;
    Log::$events = [];
    $driver = new Driver();
    $driver->failures['continuation'] = new \TypeError('Simulated PHP type failure');
    verifyTransaction(captureFailure($driver) === $driver->failures['continuation'], 'PHP error lost');
    verifyTransaction($driver->events === ['inspect', 'start', ...$stages, 'rollback'], 'PHP error did not trigger rollback');

    // Even an unavailable logger must preserve the rollback failure diagnostic.
    $driver = new Driver();
    $driver->failures['structure'] = new \RuntimeException('Import failed');
    $driver->failures['rollback'] = new \RuntimeException('Rollback failed');
    Log::$fail = true;
    $exception = captureFailure($driver);
    verifyTransaction($exception->getCode() === 500 && $exception->getPrevious() === $driver->failures['structure'], 'Logger masked rollback failure');
    verifyTransaction($driver->events === ['inspect', 'start', 'references', 'templates', 'structure', 'rollback'], 'Rollback failure caused unexpected operations');
    Log::$fail = false;

    // A failed commit followed by a failed rollback must never retry the import.
    Log::$events = [];
    $driver = new Driver();
    $driver->failures['commit'] = new \RuntimeException('Commit outcome unknown');
    $driver->failures['rollback'] = new \RuntimeException('Connection unavailable');
    $exception = captureFailure($driver);
    verifyTransaction($exception->getCode() === 500 && $exception->getPrevious() === $driver->failures['commit'], 'Commit failure lost after rollback failure');
    verifyTransaction($driver->events === ['inspect', 'start', ...$stages, 'commit', 'rollback'], 'Failed commit retried import');
    verifyTransaction(count(Log::$events) === 1 && !str_contains(Log::$events[0][0], 'Connection unavailable'), 'Rollback diagnostic exposed driver details');

    // Metadata failures must not trigger transaction operations in legacy mode.
    Log::$events = [];
    $driver = new Driver();
    $driver->failures['inspect'] = new \RuntimeException('Metadata denied');
    $driver->failures['references'] = new \RuntimeException('Reference write failed');
    verifyTransaction(captureFailure($driver) === $driver->failures['references'], 'Metadata failure masked write failure');
    verifyTransaction($driver->events === ['inspect', 'references'], 'Unverified transaction or import retry occurred');
    verifyTransaction(count(Log::$events) === 1, 'Missing metadata fallback warning');

    // Run the real finalizer batch helpers within the orchestrator's transaction.
    $batchEvents = ['update:1', 'update:2', 'delete:3', 'delete:4'];
    $driver = new Driver();
    $driver->exerciseBatches = true;
    runImport($driver);
    verifyTransaction($driver->events === ['inspect', 'start', ...$stages, ...$batchEvents, 'commit'], 'Finalizer batches escaped the transaction');
    verifyTransaction($driver->committedWrites === $batchEvents && $driver->pendingWrites === [], 'Successful batches were not committed');

    foreach (['update:2', 'delete:4'] as $point) {
        foreach ([false, true] as $returnsFalse) {
            $driver = new Driver();
            $driver->exerciseBatches = true;
            $original = new \RuntimeException('Simulated late batch driver failure');
            if ($returnsFalse) {
                $driver->falseBatch = $point;
            } else {
                $driver->failures[$point] = $original;
            }
            $exception = captureFailure($driver);
            verifyTransaction($returnsFalse ? $exception->getCode() === 500 : $exception === $original, 'Late batch failure was not propagated');
            $attempted = array_slice($batchEvents, 0, array_search($point, $batchEvents, true) + 1);
            verifyTransaction($driver->events === ['inspect', 'start', ...$stages, ...$attempted, 'rollback'], 'Late batch failure did not stop subsequent operations');
            verifyTransaction($driver->committedWrites === [] && $driver->pendingWrites === [], 'Earlier simulated batch writes survived rollback');
        }
    }

    // The historical nontransactional path cannot undo successful prior writes.
    Log::$events = [];
    $driver = new Driver();
    $driver->exerciseBatches = true;
    $driver->blockers = ['team_player' => 'MYISAM'];
    $driver->falseBatch = 'delete:4';
    verifyTransaction(captureFailure($driver)->getCode() === 500, 'Legacy batch failure was not reported');
    verifyTransaction($driver->events === ['inspect', ...$stages, ...$batchEvents], 'Legacy batch failure retried or attempted rollback');
    verifyTransaction($driver->committedWrites === ['update:1', 'update:2', 'delete:3'] && count(Log::$events) === 1, 'Legacy partial-write risk was not preserved or reported');

    require dirname(__DIR__, 2) . '/admin/src/Service/XmlStandaloneImportTransaction.php';
    $standaloneTypes = [
        'clubs' => ['club'],
        'teams' => ['team', 'club', 'playground'],
        'persons' => ['person', 'season_person_id'],
        'playgrounds' => ['playground'],
        'events' => ['eventtype', 'sports_type'],
        'positions' => ['position', 'sports_type'],
        'statistics' => ['statistic'],
        'results' => ['match', 'round', 'project'],
    ];
    foreach ($standaloneTypes as $type => $tables) {
        foreach (['success', 'writer', 'commit', 'start', 'legacy', 'metadata'] as $mode) {
            $driver = new Driver();
            $driver->engines = array_fill_keys($tables, 'INNODB');
            if ($mode === 'legacy') {
                $driver->engines[end($tables)] = 'MYISAM';
            }
            $point = $mode === 'metadata' ? 'inspect' : $mode;
            $original = new \RuntimeException('Standalone fixture failure');
            if (in_array($mode, ['writer', 'commit', 'start', 'metadata'], true)) {
                $driver->failures[$point] = $original;
            }
            $service = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlStandaloneImportTransaction($driver);
            $failure = null;
            $report = null;
            try {
                $report = $service->run($type, static function () use ($driver): array {
                    $driver->record('writer');
                    return ['ok' => 'saved'];
                });
            } catch (\Throwable $error) {
                $failure = $error;
            }
            $expected = match ($mode) {
                'success' => ['inspect', 'start', 'writer', 'commit'],
                'writer' => ['inspect', 'start', 'writer', 'rollback'],
                'commit' => ['inspect', 'start', 'writer', 'commit', 'rollback'],
                'start' => ['inspect', 'start'],
                default => ['inspect', 'writer'],
            };
            verifyTransaction($driver->events === $expected, 'Wrong standalone sequence: ' . $type . '/' . $mode);
            if (in_array($mode, ['writer', 'commit', 'start'], true)) {
                verifyTransaction($failure === $original, 'Standalone failure lost');
            } else {
                verifyTransaction($failure === null && $report === ['ok' => 'saved'], 'Standalone report changed');
            }
        }
    }

    echo "XML project transaction regression: OK\n";
}
