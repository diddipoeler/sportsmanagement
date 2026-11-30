<?php
/**
 * Regression test for XML project finalizer scoped writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectFinalizerService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectFinalizerService.php';

    final class FinalizerQuery
    {
        public string $operation;
        public string $table;
        public string $assignment = '';
        public array $conditions = [];
        public array $bindings = [];

        /** Capture the update operation and target table. */
        public function update(string $table): self
        {
            $this->operation = 'update';
            $this->table = $table;
            return $this;
        }

        /** Capture the deletion operation and target table. */
        public function delete(string $table): self
        {
            $this->operation = 'delete';
            $this->table = $table;
            return $this;
        }

        /** Record the reference assignment. */
        public function set(string $assignment): self
        {
            $this->assignment = $assignment;
            return $this;
        }

        /** Record every query scope condition. */
        public function where(string $condition): self
        {
            $this->conditions[] = $condition;
            return $this;
        }

        /** Record the bound identifier and parameter type. */
        public function bind(string $name, mixed $value, string $type): self
        {
            $this->bindings[$name] = [$value, $type];
            return $this;
        }
    }

    final class FinalizerDatabase implements DatabaseInterface
    {
        public array $executed = [];
        public bool $success = true;
        public ?Throwable $failure = null;
        private FinalizerQuery $query;

        /** Return a fresh fixture query. */
        public function createQuery(): FinalizerQuery { return new FinalizerQuery(); }

        /** Quote the supplied fixture identifier. */
        public function quoteName(string $name): string { return '[' . $name . ']'; }

        /** Capture the query awaiting execution. */
        public function setQuery(FinalizerQuery $query): void { $this->query = $query; }

        /** Record a write and simulate success, false or a driver exception. */
        public function execute(): bool
        {
            $this->executed[] = $this->query;
            if ($this->failure !== null) {
                throw $this->failure;
            }
            return $this->success;
        }
    }

    /** Assert a scoped write invariant with a descriptive failure message. */
    function verifyFinalizer(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $update = new ReflectionMethod(XmlProjectFinalizerService::class, 'updateMemberReferences');
    $delete = new ReflectionMethod(XmlProjectFinalizerService::class, 'deleteProjectStagingRows');
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $update->invoke($service, '#__sportsmanagement_match_player', 'teamplayer_id', 7, 42, []);
    $delete->invoke($service, '#__sportsmanagement_team_player', []);
    verifyFinalizer($database->executed === [], 'Empty scope must not perform writes');

    $cases = [
        [$update, ['#__sportsmanagement_match_player', 'teamplayer_id', 7, 42, [12, 19]], 'Unable to remap imported match member references.'],
        [$delete, ['#__sportsmanagement_team_player', [3, 5]], 'Unable to remove processed project staging records.'],
    ];

    foreach ($cases as [$method, $args, $message]) {
        $database = new FinalizerDatabase();
        $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
        verifyFinalizer(count($database->executed) === 1, 'Expected exactly one write');
        $query = $database->executed[0];
        verifyFinalizer($query->table === '[' . $args[0] . ']', 'Wrong target table');
        if ($method === $update) {
            verifyFinalizer($query->operation === 'update', 'Wrong update operation');
            verifyFinalizer($query->assignment === '[teamplayer_id] = :newId', 'Wrong reference assignment');
            verifyFinalizer($query->conditions === ['[teamplayer_id] = :oldId', '[match_id] IN (12,19)'], 'Incorrect match scope');
            verifyFinalizer($query->bindings === [':newId' => [42, 'integer'], ':oldId' => [7, 'integer']], 'Incorrect identifier bindings');
        } else {
            verifyFinalizer($query->operation === 'delete', 'Wrong delete operation');
            verifyFinalizer($query->conditions === ['[projectteam_id] IN (3,5)'], 'Incorrect staging deletion scope');
        }

        $database = new FinalizerDatabase();
        $database->success = false;
        try {
            $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
            throw new LogicException('False execution result ignored');
        } catch (RuntimeException $exception) {
            verifyFinalizer($exception->getCode() === 500 && $exception->getMessage() === $message, 'Incorrect write failure');
            verifyFinalizer(count($database->executed) === 1, 'Unexpected additional write');
        }

        $database = new FinalizerDatabase();
        $database->failure = new RuntimeException('Simulated driver exception');
        try {
            $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
            throw new LogicException('Driver exception ignored');
        } catch (RuntimeException $exception) {
            verifyFinalizer($exception === $database->failure, 'Original driver exception replaced');
        }
    }

    echo "XML project finalizer regression: OK\n";
}
