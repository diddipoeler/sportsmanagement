<?php
/**
 * Verify native playground history validation, ownership and atomic detail writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    final class ParameterType {
        public const INTEGER = 'integer';
    }
}

namespace Joomla\CMS {
    final class Factory {
        /** Provide a timestamp fixture for the actual date conversion helper. */
        public static function getDate(int $timestamp): \DateTimeImmutable {
            return new \DateTimeImmutable('@' . $timestamp);
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $fixtureDatabase;

        /** Return the in-memory history database. */
        protected function getDatabase(): object { return $this->fixtureDatabase; }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\PlaygroundModel;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Helper/SportsManagementDateHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/PlaygroundModel.php';

    /** Compare expected and actual fixture results independently of assert settings. */
    function historyAssert(mixed $expected, mixed $actual, string $context): void {
        if ($expected !== $actual) {
            throw new \RuntimeException($context . ': ' . var_export($actual, true));
        }
    }

    /** Simulate the detail table and its transaction without any live database. */
    final class HistoryDatabase {
        public array $rows = [1 => ['playground_id' => 14, 'notes' => 'Original'],
            2 => ['playground_id' => 14, 'notes' => 'Second'],
            3 => ['playground_id' => 15, 'notes' => 'Foreign']];
        public array $events = [];
        public string $fail = '';
        private array $snapshot = [];
        private int $id = 0;
        private int $owner = 0;

        /** Snapshot fixture records when the transaction starts. */
        public function transactionStart(bool $savepoint): void {
            $this->snapshot = $this->rows;
            $this->events[] = 'start';
        }
        /** Commit unless a failure is requested. */
        public function transactionCommit(bool $savepoint): void {
            if ($this->fail === 'commit') {
                throw new \RuntimeException('Fixture commit failure');
            }
            $this->events[] = 'commit';
        }
        /** Restore all fixture records on rollback. */
        public function transactionRollback(bool $savepoint): void {
            $this->rows = $this->snapshot;
            $this->events[] = 'rollback';
        }
        /** Provide the fluent query fixture. */
        public function createQuery(): self { return $this; }
        /** Accept a fixed SQL identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Accept the selected column. */
        public function select(string $column): self { return $this; }
        /** Accept the fixed source table. */
        public function from(string $table): self { return $this; }
        /** Accept a bound predicate. */
        public function where(string $predicate): self { return $this; }
        /** Capture bound record and owner identifiers. */
        public function bind(string $key, mixed $value, mixed $type): self {
            if ($key === ':detailId') {
                $this->id = $value;
            } elseif ($key === ':playgroundId') {
                $this->owner = $value;
            }
            return $this;
        }
        /** Accept a completed ownership query. */
        public function setQuery(object $query, int $offset = 0, int $limit = 0): self { return $this; }
        /** Return a detail ID only for the correct owner. */
        public function loadResult(): ?int {
            $this->events[] = 'check:' . $this->id;
            return ($this->rows[$this->id]['playground_id'] ?? null) === $this->owner ? $this->id : null;
        }
        /** Add a new fixture history row. */
        public function insertObject(string $table, object $record): bool {
            $this->events[] = 'insert';
            if ($this->fail === 'insert') {
                return false;
            }
            $this->rows[4] = (array) $record;
            return true;
        }
        /** Update an existing fixture history row without changing its owner. */
        public function updateObject(string $table, object $record, string $key, bool $nulls): bool {
            $this->events[] = 'update:' . $record->id;
            if ($this->fail === 'update') {
                return false;
            }
            if (isset($record->playground_id)) {
                throw new \LogicException('Owner must not be rewritten');
            }
            $this->rows[$record->id] = array_replace($this->rows[$record->id], (array) $record);
            return true;
        }
    }

    $model = (new \ReflectionClass(PlaygroundModel::class))->newInstanceWithoutConstructor();
    $prepare = new \ReflectionMethod($model, 'prepareDetailRecords');
    $store = new \ReflectionMethod($model, 'storePlaygroundDetails');
    $post = [
        'date_von' => ['01-01-2024'], 'date_bis' => ['2024-12-31'],
        'name_visitors' => ['VISITORS'], 'notes' => ['New'], 'max_visitors' => ['000100'],
        'change_id' => ['1', '2'], 'change_date_von' => ['01-01-2020', '01-01-2021'],
        'change_notes' => ['First row', 'Second row'],
    ];
    $data = ['modified' => '2026-12-06 12:00:00', 'modified_by' => 7];

    $records = $prepare->invoke($model, $post);
    historyAssert('2024-01-01', $records[0]->date_von, 'Display date conversion');
    historyAssert(100, $records[0]->max_visitors, 'Visitor count normalization');
    historyAssert('First row', $records[1]->notes, 'Positional field ID collision');
    historyAssert('Second row', $records[2]->notes, 'Second positional field');
    historyAssert([], $prepare->invoke($model, []), 'Absent history fields');
    $keyed = $prepare->invoke($model, ['change_id' => [14], 'change_notes' => [14 => 'Keyed']]);
    historyAssert('Keyed', $keyed[0]->notes, 'Legacy ID-keyed field');
    historyAssert('0000-00-00', $keyed[0]->date_von, 'Legacy empty date');

    foreach ([
        ['change_id' => [true]], ['change_id' => ['1junk']], ['change_id' => [1, '01']],
        ['change_id' => [2147483648]], ['change_id' => '1'], ['date_von' => [['bad']]],
        ['date_von' => ['31-02-2024']], ['date_von' => ['2023-02-29']],
        ['date_von' => ['2024-01-01'], 'name_visitors' => ['OTHER']],
        ['date_von' => ['2024-01-01'], 'max_visitors' => ['1junk']],
        ['date_von' => ['2024-01-01'], 'max_visitors' => [-1]],
        ['date_von' => ['2024-01-01'], 'notes' => [str_repeat('ä', 256)]],
        ['date_von' => ['2024-01-01'], 'notes' => [['bad']]],
    ] as $invalid) {
        try {
            $prepare->invoke($model, $invalid);
            throw new \LogicException('Malformed history accepted');
        } catch (\InvalidArgumentException) {
            // Expected: all rows are validated before persistence.
        }
    }

    foreach (['insert', 'update', 'commit', 'foreign'] as $failure) {
        $model->fixtureDatabase = $db = new HistoryDatabase();
        $before = $db->rows;
        $db->fail = $failure;
        $request = $post;
        if ($failure === 'foreign') {
            $request['change_id'] = [1, 3];
        }
        try {
            $store->invoke($model, $request, 14, $data);
            throw new \LogicException('Failed history batch reported success');
        } catch (\RuntimeException) {
            historyAssert($before, $db->rows, 'Partial history changes remained');
            historyAssert('rollback', end($db->events), 'History rollback missing');
            if ($failure === 'foreign') {
                historyAssert(['start', 'check:1', 'check:3', 'rollback'], $db->events,
                    'Foreign detail reached a write');
            }
        }
    }

    $model->fixtureDatabase = $db = new HistoryDatabase();
    $store->invoke($model, $post, 14, $data);
    historyAssert(['start', 'check:1', 'check:2', 'insert', 'update:1', 'update:2', 'commit'],
        $db->events, 'History transaction order');
    historyAssert('First row', $db->rows[1]['notes'], 'Existing detail update');
    historyAssert('Foreign', $db->rows[3]['notes'], 'Foreign detail unchanged');
    historyAssert(14, $db->rows[4]['playground_id'], 'New history owner');
    echo "Native playground history validation, ownership and rollback checks passed.\n";
}
