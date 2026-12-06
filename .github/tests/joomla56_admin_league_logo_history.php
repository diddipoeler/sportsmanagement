<?php
/**
 * Verify native league logo history input boundaries and atomic writes.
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

namespace Joomla\CMS\Helper {
    final class MediaHelper {
        /** Remove the fixture's Joomla media metadata. */
        public static function getCleanMediaFieldValue(string $value): string {
            return explode('#', $value, 2)[0];
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $fixtureDatabase;

        /** Return the isolated history database. */
        protected function getDatabase(): object { return $this->fixtureDatabase; }

        /** Provide the current administrator for audit metadata. */
        protected function administratorApplication(): object {
            return new class {
                /** Return the fixture administrator. */
                public function getIdentity(): object { return (object) ['id' => 7]; }
            };
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\LeagueModel;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Helper/SeasonReferenceHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/LeagueModel.php';

    /** Compare expected and actual results independently of assert settings. */
    function leagueHistoryAssert(mixed $expected, mixed $actual, string $context): void {
        if ($expected !== $actual) {
            throw new \RuntimeException($context . ': ' . var_export($actual, true));
        }
    }

    /** In-memory league logo history with bound ownership and rollback. */
    final class LeagueHistoryDatabase implements \Joomla\Database\DatabaseInterface {
        public array $rows = [10 => ['league_id' => 14, 'season_id' => 1, 'logo_big' => 'old.png'],
            20 => ['league_id' => 15, 'season_id' => 2, 'logo_big' => 'foreign.png']];
        public array $events = [];
        public string $fail = '';
        public array $existingSeasons = [1, 2];
        private array $requestedSeasons = [];
        private array $snapshot = [];
        private int $owner = 0;
        private int $season = 0;

        /** Begin a fixture transaction. */
        public function transactionStart(bool $savepoint): void {
            $this->snapshot = $this->rows;
            $this->events[] = 'start';
        }
        /** Complete the transaction or simulate a failed commit. */
        public function transactionCommit(bool $savepoint): void {
            if ($this->fail === 'commit') {
                throw new \RuntimeException('Fixture commit failure');
            }
            $this->events[] = 'commit';
        }
        /** Restore the original history rows. */
        public function transactionRollback(bool $savepoint): void {
            $this->rows = $this->snapshot;
            $this->events[] = 'rollback';
        }
        /** Return the fluent query fixture. */
        public function createQuery(): self { return $this; }
        /** Accept fixed SQL identifiers. */
        public function quoteName(string $name): string { return $name; }
        /** Accept the selected column. */
        public function select(string $column): self { return $this; }
        /** Accept the fixed source table. */
        public function from(string $table): self { return $this; }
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
        /** Capture bound league and season IDs. */
        public function bind(string $key, mixed $value, mixed $type): self {
            if ($key === ':historyLeagueId') {
                $this->owner = $value;
            } elseif ($key === ':historySeasonId') {
                $this->season = $value;
            }
            return $this;
        }
        /** Accept a completed history lookup. */
        public function setQuery(object $query, int $offset = 0, int $limit = 0): self { return $this; }
        /** Resolve only the requested league-season pair. */
        public function loadResult(): ?int {
            $this->events[] = 'check:' . $this->season;
            foreach ($this->rows as $id => $row) {
                if ($row['league_id'] === $this->owner && $row['season_id'] === $this->season) {
                    return $id;
                }
            }
            return null;
        }
        /** Update an existing logo without changing its owner or season. */
        public function updateObject(string $table, object $record, string $key, bool $nulls): bool {
            $this->events[] = 'update:' . $record->id;
            if ($this->fail === 'update') {
                return false;
            }
            if (isset($record->league_id) || isset($record->season_id)) {
                throw new \LogicException('Existing logo ownership must remain unchanged');
            }
            $this->rows[$record->id] = array_replace($this->rows[$record->id], (array) $record);
            return true;
        }
        /** Insert a logo or simulate a failed insert. */
        public function insertObject(string $table, object $record): bool {
            $this->events[] = 'insert';
            if ($this->fail === 'insert') {
                return false;
            }
            $this->rows[30] = (array) $record;
            return true;
        }
    }

    $model = (new \ReflectionClass(LeagueModel::class))->newInstanceWithoutConstructor();
    $prepare = new \ReflectionMethod($model, 'prepareLogoHistory');
    $store = new \ReflectionMethod($model, 'storeLogoHistory');
    $post = ['season_history' => ['', '0001:season-one', 1, '2'], 'league_logo_history' => 'images/new.png#metadata'];
    leagueHistoryAssert(['seasons' => [1, 2], 'logo' => 'images/new.png'],
        $prepare->invoke(null, $post), 'Legacy season selection and media normalization');
    leagueHistoryAssert(['seasons' => [], 'logo' => ''], $prepare->invoke(null, []), 'Absent history fields');
    leagueHistoryAssert(['seasons' => [1], 'logo' => ''], $prepare->invoke(null, [
        'season_history' => [1], 'league_logo_history' => '',
    ]), 'Explicit image removal');

    foreach ([
        ['season_history' => '1'], ['season_history' => [[1]]], ['season_history' => [true]],
        ['season_history' => [1, '2junk']], ['season_history' => [-1]], ['season_history' => ['1:']],
        ['season_history' => [2147483648]], ['season_history' => array_fill(0, 501, 1)],
        ['season_history' => [1], 'league_logo_history' => null],
        ['season_history' => [1], 'league_logo_history' => []],
        ['season_history' => [1], 'league_logo_history' => str_repeat('ä', 256)],
        ['season_history' => [1], 'league_logo_history' => 'bad' . chr(0)],
    ] as $invalid) {
        try {
            $prepare->invoke(null, array_replace($post, $invalid));
            throw new \LogicException('Malformed history request accepted');
        } catch (\InvalidArgumentException) {
            // Expected validation failure before database access.
        }
    }

    foreach (['update', 'insert', 'commit'] as $failure) {
        $model->fixtureDatabase = $db = new LeagueHistoryDatabase();
        $before = $db->rows;
        $db->fail = $failure;
        try {
            $store->invoke($model, $post, 14);
            throw new \LogicException('Failed logo transaction reported success');
        } catch (\RuntimeException) {
            leagueHistoryAssert($before, $db->rows, 'Partial logo changes survived rollback');
            leagueHistoryAssert('rollback', end($db->events), 'Logo transaction rollback missing');
        }
    }

    $model->fixtureDatabase = $db = new LeagueHistoryDatabase();
    $store->invoke($model, $post, 14);
    leagueHistoryAssert(['start', 'season-check', 'check:1', 'update:10', 'check:2', 'insert', 'commit'],
        $db->events, 'Single logo transaction');
    leagueHistoryAssert('images/new.png', $db->rows[10]['logo_big'], 'Existing logo not updated');
    leagueHistoryAssert('foreign.png', $db->rows[20]['logo_big'], 'Foreign logo overwritten');
    leagueHistoryAssert(14, $db->rows[30]['league_id'], 'New logo owner');
    leagueHistoryAssert(2, $db->rows[30]['season_id'], 'New logo season');
    leagueHistoryAssert(7, $db->rows[30]['modified_by'], 'Audit metadata');
    // An absent season or failed lookup must prevent every related write.
    foreach (['missing-season', 'season-query'] as $failure) {
        $model->fixtureDatabase = $db = new LeagueHistoryDatabase();
        $before = $db->rows;
        $request = $post;
        if ($failure === 'missing-season') {
            $request['season_history'] = [1, 99];
        } else {
            $db->fail = $failure;
        }

        try {
            $store->invoke($model, $request, 14);
            throw new \LogicException('Invalid season reference accepted');
        } catch (\InvalidArgumentException | \RuntimeException) {
            leagueHistoryAssert($before, $db->rows, 'Invalid season changed related records');
            leagueHistoryAssert(['start', 'season-check', 'rollback'], $db->events, 'Season check did not stop all writes');
        }
    }

    echo "Native league logo history validation and rollback checks passed.\n";
}
