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
    final class Driver implements \Joomla\Database\DatabaseInterface {
        public array $events = [];
        public array $failures = [];
        public array $blockers = [];

        /** Record operations in order and throw the configured original exception. */
        public function record(string $event): void {
            $this->events[] = $event;
            if (isset($this->failures[$event])) {
                throw $this->failures[$event];
            }
        }

        /** Simulate the start of a database transaction. */
        public function transactionStart(): void { $this->record('start'); }

        /** Simulate a database commit. */
        public function transactionCommit(): void { $this->record('commit'); }

        /** Simulate rollback of a database transaction. */
        public function transactionRollback(): void { $this->record('rollback'); }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class DatabaseEngineMigrationService {
        /** Store the connection used for readiness inspection. */
        public function __construct(private \Fixture\Driver $database) {}
        /** Return the configured blockers or throw a metadata error. */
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

    echo "XML project transaction regression: OK\n";
}
