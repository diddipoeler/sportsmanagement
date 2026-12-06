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
    interface DatabaseInterface {}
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
    require dirname(__DIR__, 2) . '/admin/src/Helper/SeasonReferenceHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Helper/SportsManagementDateHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/PlaygroundModel.php';

    /** Compare expected and actual fixture results independently of assert settings. */
    function historyAssert(mixed $expected, mixed $actual, string $context): void {
        if ($expected !== $actual) {
            throw new \RuntimeException($context . ': ' . var_export($actual, true));
        }
    }

    /** Simulate the detail table and its transaction without any live database. */
    final class HistoryDatabase implements \Joomla\Database\DatabaseInterface {
        public array $rows = [1 => ['playground_id' => 14, 'notes' => 'Original'],
            2 => ['playground_id' => 14, 'notes' => 'Second'],
            3 => ['playground_id' => 15, 'notes' => 'Foreign']];
        public array $logos = [10 => ['playground_id' => 14, 'season_id' => 1, 'logo_big' => 'old.png'],
            20 => ['playground_id' => 15, 'season_id' => 2, 'logo_big' => 'foreign.png']];
        public array $events = [];
        public string $fail = '';
        public array $existingSeasons = [1, 2];
        private array $requestedSeasons = [];
        private array $snapshot = [];
        private array $logoSnapshot = [];
        private string $table = '';
        private int $season = 0;
        private int $id = 0;
        private int $owner = 0;

        /** Snapshot fixture records when the transaction starts. */
        public function transactionStart(bool $savepoint): void {
            $this->snapshot = $this->rows;
            $this->logoSnapshot = $this->logos;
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
            $this->logos = $this->logoSnapshot;
            $this->events[] = 'rollback';
        }
        /** Provide the fluent query fixture. */
        public function createQuery(): self { return $this; }
        /** Accept a fixed SQL identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Accept the selected column. */
        public function select(string $column): self { return $this; }
        /** Accept the fixed source table. */
        public function from(string $table): self { $this->table = $table; return $this; }
        /** Capture the bounded season-reference lookup. */
        public function whereIn(string $field, array $ids, mixed $type): self {
            if ($field !== 'id' || $type !== 'integer' || count($ids) > 250) {
                throw new \LogicException('Unexpected season lookup');
            }
            $this->requestedSeasons = $ids;
            return $this;
        }

        /** Return the existing selected IDs as SQL-style numeric strings. */
        public function loadColumn(): array {
            $this->events[] = 'season-check';
            if ($this->fail === 'season-query') {
                throw new \RuntimeException('Fixture season lookup failed');
            }

            return array_map('strval', array_values(array_intersect($this->requestedSeasons, $this->existingSeasons)));
        }

        /** Accept a bound predicate. */
        public function where(string $predicate): self { return $this; }
        /** Capture bound record and owner identifiers. */
        public function bind(string $key, mixed $value, mixed $type): self {
            if ($key === ':detailId') {
                $this->id = $value;
            } elseif ($key === ':playgroundId') {
                $this->owner = $value;
            } elseif ($key === ':seasonId') {
                $this->season = $value;
            }
            return $this;
        }
        /** Accept a completed ownership query. */
        public function setQuery(object $query, int $offset = 0, int $limit = 0): self { return $this; }
        /** Return a detail ID only for the correct owner. */
        public function loadResult(): ?int {
            if ($this->table === '#__sportsmanagement_playground_logos') {
                $this->events[] = 'logo-check:' . $this->season;
                foreach ($this->logos as $id => $row) {
                    if ($row['playground_id'] === $this->owner && $row['season_id'] === $this->season) {
                        return $id;
                    }
                }
                return null;
            }
            $this->events[] = 'check:' . $this->id;
            return ($this->rows[$this->id]['playground_id'] ?? null) === $this->owner ? $this->id : null;
        }
        /** Add a new fixture history row. */
        public function insertObject(string $table, object $record): bool {
            if ($table === '#__sportsmanagement_playground_logos') {
                $this->events[] = 'logo-insert';
                if ($this->fail === 'logo-insert') {
                    return false;
                }
                $this->logos[30] = (array) $record;
                return true;
            }
            $this->events[] = 'insert';
            if ($this->fail === 'insert') {
                return false;
            }
            $this->rows[4] = (array) $record;
            return true;
        }
        /** Update an existing fixture history row without changing its owner. */
        public function updateObject(string $table, object $record, string $key, bool $nulls): bool {
            if ($table === '#__sportsmanagement_playground_logos') {
                $this->events[] = 'logo-update:' . $record->id;
                if ($this->fail === 'logo-update') {
                    return false;
                }
                if (isset($record->playground_id) || isset($record->season_id)) {
                    throw new \LogicException('Logo owner or season must not be rewritten');
                }
                $this->logos[$record->id] = array_replace($this->logos[$record->id], (array) $record);
                return true;
            }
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
    $store = new \ReflectionMethod($model, 'storePlaygroundHistory');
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
    $logoPrepare = new \ReflectionMethod($model, 'prepareLogoHistory');
    historyAssert(['seasons' => [], 'logo' => ''], $logoPrepare->invoke(null, []), 'Absent logo selection');
    historyAssert(['seasons' => [1, 2], 'logo' => ''], $logoPrepare->invoke(null, [
        'season_history' => ['', '0001', 1, '2', 0], 'playground_logo_history' => '',
    ]), 'Legacy logo selection or explicit clearing');
    foreach ([
        ['season_history' => '1'], ['season_history' => [[1]]], ['season_history' => ['1junk']],
        ['season_history' => [-1]], ['season_history' => [2147483648]],
        ['season_history' => [1]], ['season_history' => [1], 'playground_logo_history' => []],
        ['season_history' => [1], 'playground_logo_history' => 'bad' . chr(0)],
        ['season_history' => [1], 'playground_logo_history' => str_repeat('ä', 256)],
    ] as $invalid) {
        try {
            $logoPrepare->invoke(null, $invalid);
            throw new \LogicException('Malformed logo request accepted');
        } catch (\InvalidArgumentException) {
            // Expected: malformed values cannot reach history persistence.
        }
    }

    $combined = $post + ['season_history' => [1, 2], 'playground_logo_history' => 'images/new.png'];
    foreach (['logo-update', 'logo-insert', 'commit'] as $failure) {
        $model->fixtureDatabase = $db = new HistoryDatabase();
        $before = $db->rows;
        $beforeLogos = $db->logos;
        $db->fail = $failure;
        try {
            $store->invoke($model, $combined, 14, $data);
            throw new \LogicException('Failed combined history batch reported success');
        } catch (\RuntimeException) {
            historyAssert($before, $db->rows, 'Detail changes survived logo failure');
            historyAssert($beforeLogos, $db->logos, 'Logo changes survived rollback');
            historyAssert('rollback', end($db->events), 'Combined history rollback missing');
        }
    }

    $model->fixtureDatabase = $db = new HistoryDatabase();
    $store->invoke($model, $combined, 14, $data);
    historyAssert(['start', 'season-check', 'check:1', 'check:2', 'insert', 'update:1', 'update:2',
        'logo-check:1', 'logo-update:10', 'logo-check:2', 'logo-insert', 'commit'],
        $db->events, 'Combined history transaction order');
    historyAssert('images/new.png', $db->logos[10]['logo_big'], 'Existing logo not updated');
    historyAssert('foreign.png', $db->logos[20]['logo_big'], 'Foreign logo overwritten');
    historyAssert(14, $db->logos[30]['playground_id'], 'New logo owner');
    historyAssert(2, $db->logos[30]['season_id'], 'New logo season');
    historyAssert('First row', $db->rows[1]['notes'], 'Combined history lost details');

    // An absent season or failed lookup must prevent every related write.
    foreach (['missing-season', 'season-query'] as $failure) {
        $model->fixtureDatabase = $db = new HistoryDatabase();
        $before = [$db->rows, $db->logos];
        $request = $combined;
        if ($failure === 'missing-season') {
            $request['season_history'] = [1, 99];
        } else {
            $db->fail = $failure;
        }

        try {
            $store->invoke($model, $request, 14, $data);
            throw new \LogicException('Invalid season reference accepted');
        } catch (\InvalidArgumentException | \RuntimeException) {
            historyAssert($before, [$db->rows, $db->logos], 'Invalid season changed related records');
            historyAssert(['start', 'season-check', 'rollback'], $db->events, 'Season check did not stop all writes');
        }
    }

    echo "Native playground detail and logo history validation and rollback checks passed.\n";
}
