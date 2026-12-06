<?php
/**
 * Verify native club team assignments and seasonal logo transaction handling.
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

namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Provide a deterministic alias for fixture names. */
        public static function stringURLSafe(string $value): string {
            return strtolower(str_replace(' ', '-', $value));
        }
    }
}

namespace Joomla\CMS\Helper {
    final class MediaHelper {
        /** Remove simulated Joomla media metadata. */
        public static function getCleanMediaFieldValue(string $value): string {
            return explode('#', $value, 2)[0];
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $fixtureDatabase;

        /** Return the isolated relation database. */
        protected function getDatabase(): object { return $this->fixtureDatabase; }

        /** Provide a fixed administrator identity for audit fields. */
        protected function administratorApplication(): object {
            return new class {
                /** Return the fixture administrator. */
                public function getIdentity(): object { return (object) ['id' => 7]; }
            };
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ClubModel;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Helper/SeasonReferenceHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/ClubModel.php';

    /** Compare expected and actual fixture results. */
    function clubRelationAssert(mixed $expected, mixed $actual, string $context): void {
        if ($expected !== $actual) {
            throw new \RuntimeException($context . ': ' . var_export($actual, true));
        }
    }

    /** In-memory club relation tables with owner lookups and rollback. */
    final class ClubRelationDatabase implements \Joomla\Database\DatabaseInterface {
        public array $teams = [1 => ['club_id' => 14, 'name' => 'Original'],
            2 => ['club_id' => 14, 'name' => 'Second'],
            3 => ['club_id' => 15, 'name' => 'Foreign']];
        public array $logos = [10 => ['club_id' => 14, 'season_id' => 1, 'logo_big' => 'old.png']];
        public array $events = [];
        public string $fail = '';
        public array $existingSeasons = [1, 2];
        private array $requestedSeasons = [];
        private array $snapshot = [];
        private string $table = '';
        private array $bindings = [];

        /** Snapshot both relation tables. */
        public function transactionStart(bool $savepoint): void {
            $this->snapshot = [$this->teams, $this->logos];
            $this->events[] = 'start';
        }
        /** Complete the transaction or simulate a commit failure. */
        public function transactionCommit(bool $savepoint): void {
            if ($this->fail === 'commit') {
                throw new \RuntimeException('Fixture commit failure');
            }
            $this->events[] = 'commit';
        }
        /** Restore both relation tables. */
        public function transactionRollback(bool $savepoint): void {
            [$this->teams, $this->logos] = $this->snapshot;
            $this->events[] = 'rollback';
        }
        /** Start a clean fixture query. */
        public function createQuery(): self {
            $this->bindings = [];
            return $this;
        }
        /** Accept a fixed SQL identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Accept the selected column. */
        public function select(string $column): self { return $this; }
        /** Record the selected table. */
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
        /** Capture bound parameters. */
        public function bind(string $key, mixed $value, mixed $type): self {
            $this->bindings[$key] = $value;
            return $this;
        }
        /** Accept a completed query. */
        public function setQuery(object $query, int $offset = 0, int $limit = 0): self { return $this; }
        /** Resolve owner-scoped teams, transfer destinations and logo rows. */
        public function loadResult(): ?int {
            if ($this->table === '#__sportsmanagement_team') {
                $id = $this->bindings[':relationTeamId'];
                $this->events[] = 'team-check:' . $id;
                return ($this->teams[$id]['club_id'] ?? null) === $this->bindings[':relationClubId'] ? $id : null;
            }
            if ($this->table === '#__sportsmanagement_club') {
                $id = $this->bindings[':destinationClubId'];
                $this->events[] = 'destination:' . $id;
                return in_array($id, [14, 15, 16], true) ? $id : null;
            }
            $this->events[] = 'logo-check:' . $this->bindings[':historySeasonId'];
            foreach ($this->logos as $id => $row) {
                if ($row['club_id'] === $this->bindings[':historyClubId']
                    && $row['season_id'] === $this->bindings[':historySeasonId']) {
                    return $id;
                }
            }
            return null;
        }
        /** Apply a team or logo update, or simulate failure. */
        public function updateObject(string $table, object $record, string $key, bool $nulls): bool {
            $team = $table === '#__sportsmanagement_team';
            $phase = $team ? 'team-update' : 'logo-update';
            $this->events[] = $phase . ':' . $record->id;
            if ($this->fail === $phase) {
                return false;
            }
            if ($team) {
                $this->teams[$record->id] = array_replace($this->teams[$record->id], (array) $record);
            } else {
                $this->logos[$record->id] = array_replace($this->logos[$record->id], (array) $record);
            }
            return true;
        }
        /** Insert a seasonal logo or simulate a failed insert. */
        public function insertObject(string $table, object $record): bool {
            $this->events[] = 'logo-insert';
            if ($this->fail === 'logo-insert') {
                return false;
            }
            $this->logos[20] = (array) $record;
            return true;
        }
    }

    $model = (new \ReflectionClass(ClubModel::class))->newInstanceWithoutConstructor();
    $teams = new \ReflectionMethod($model, 'prepareTeamAssignments');
    $logos = new \ReflectionMethod($model, 'prepareClubLogoHistory');
    $store = new \ReflectionMethod($model, 'storeClubRelations');
    $post = ['team_id' => ['0001', '2'], 'team_value_id' => ['New Name', 'Second'],
        'team_short_name' => ['New', 'Second'], 'club_value_id' => ['15', '0'],
        'season_history' => ['0001', 1, 2], 'logo_big_history' => 'images/new.png#metadata'];

    $prepared = $teams->invoke(null, $post);
    clubRelationAssert([1, 2], array_keys($prepared), 'Team identifiers');
    clubRelationAssert('new-name', $prepared[1]->alias, 'Team alias');
    clubRelationAssert(0, $prepared[2]->club_id, 'Explicit unassignment');
    clubRelationAssert(['seasons' => [1, 2], 'logo' => 'images/new.png'], $logos->invoke(null, $post),
        'Logo validation and media metadata');
    foreach ([
        ['team_id' => [true, 2]], ['team_id' => [1, '01']], ['team_id' => ['1junk', 2]],
        ['team_id' => [2147483648, 2]], ['club_value_id' => [-1, 0]],
        ['team_value_id' => ['New']], ['team_short_name' => [str_repeat('a', 16), 'Second']],
        ['team_value_id' => [['bad'], 'Second']],
    ] as $invalid) {
        try {
            $teams->invoke(null, array_replace($post, $invalid));
            throw new \LogicException('Invalid team assignment accepted');
        } catch (\InvalidArgumentException) {
            // Expected validation failure before database access.
        }
    }
    foreach ([
        ['season_history' => '1'], ['season_history' => [[1]]], ['season_history' => ['1junk']],
        ['season_history' => [1], 'logo_big_history' => null],
        ['season_history' => [1], 'logo_big_history' => str_repeat('x', 256)],
        ['season_history' => [1], 'logo_big_history' => 'bad' . chr(0)],
    ] as $invalid) {
        try {
            $logos->invoke(null, $invalid);
            throw new \LogicException('Invalid seasonal logo accepted');
        } catch (\InvalidArgumentException) {
            // Expected validation failure.
        }
    }

    foreach (['team-update', 'logo-update', 'logo-insert', 'commit', 'foreign', 'destination'] as $failure) {
        $model->fixtureDatabase = $db = new ClubRelationDatabase();
        $before = [$db->teams, $db->logos];
        $db->fail = $failure;
        $request = $post;
        if ($failure === 'foreign') {
            $request['team_id'] = [1, 3];
        } elseif ($failure === 'destination') {
            $request['club_value_id'] = [99, 0];
        }
        try {
            $store->invoke($model, $request, 14, false);
            throw new \LogicException('Failed club relation batch reported success');
        } catch (\RuntimeException) {
            clubRelationAssert($before, [$db->teams, $db->logos], 'Club relation rollback');
            clubRelationAssert('rollback', end($db->events), 'Club rollback missing');
            if ($failure === 'foreign' || $failure === 'destination') {
                clubRelationAssert([], array_values(array_filter($db->events,
                    static fn(string $event): bool => str_contains($event, 'update') || str_contains($event, 'insert'))),
                    'Invalid owner or destination reached writes');
            }
        }
    }
    $model->fixtureDatabase = $db = new ClubRelationDatabase();
    $store->invoke($model, $post, 14, false);
    clubRelationAssert(['start', 'season-check', 'team-check:1', 'team-check:2', 'destination:15',
        'team-update:1', 'team-update:2', 'logo-check:1', 'logo-update:10',
        'logo-check:2', 'logo-insert', 'commit'], $db->events, 'Combined transaction order');
    clubRelationAssert(15, $db->teams[1]['club_id'], 'Valid club transfer');
    clubRelationAssert(0, $db->teams[2]['club_id'], 'Valid unassignment');
    clubRelationAssert('Foreign', $db->teams[3]['name'], 'Foreign team unchanged');
    clubRelationAssert('images/new.png', $db->logos[10]['logo_big'], 'Existing logo updated');

    $model->fixtureDatabase = $db = new ClubRelationDatabase();
    $before = $db->teams;
    $store->invoke($model, $post, 16, true);
    clubRelationAssert($before, $db->teams, 'Save as copy changed source teams');
    clubRelationAssert(16, $db->logos[20]['club_id'], 'New club logo assigned to wrong owner');
    // An absent season or failed lookup must prevent every related write.
    foreach (['missing-season', 'season-query'] as $failure) {
        $model->fixtureDatabase = $db = new ClubRelationDatabase();
        $before = [$db->teams, $db->logos];
        $request = $post;
        if ($failure === 'missing-season') {
            $request['season_history'] = [1, 99];
        } else {
            $db->fail = $failure;
        }

        try {
            $store->invoke($model, $request, 14, false);
            throw new \LogicException('Invalid season reference accepted');
        } catch (\InvalidArgumentException | \RuntimeException) {
            clubRelationAssert($before, [$db->teams, $db->logos], 'Invalid season changed related records');
            clubRelationAssert(['start', 'season-check', 'rollback'], $db->events, 'Season check did not stop all writes');
        }
    }

    echo "Native club team and seasonal logo relation checks passed.\n";
}
