<?php
/**
 * Joomla 5/6 administrator team-season save and cleanup input regression.
 *
 * Exercises TeamModel::save() before parent persistence and independently
 * verifies that invalid season associations cannot reach SQL cleanup.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    final class ParameterType {
        public const INTEGER = 'integer';
    }
}

namespace Joomla\CMS\Language {
    final class Text
    {
        /**
         * Return an untranslated Joomla language token for model errors.
         *
         * @param string $key Joomla error translation key.
         * @return string Stable error token.
         */
        public static function _(string $key): string { return $key; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel
    {
        public int $saves = 0;
        public int $databaseCalls = 0;
        public array $savedData = [];
        public string $error = '';
        public ?object $database = null;

        /**
         * Simulate successful Joomla persistence for a valid team selection.
         *
         * @param mixed $data Submitted native team form.
         * @return bool Successful parent save in this fixture.
         */
        public function save($data)
        {
            ++$this->saves;
            $this->savedData = $data;

            return true;
        }

        /**
         * Capture the error set before an invalid team save.
         *
         * @param string $message Joomla model error.
         * @return void
         */
        public function setError(string $message): void
        {
            $this->error = $message;
        }

        /**
         * Fail loudly if a malformed list reaches the database connection.
         *
         * @return object Test database; invalid input must never request it.
         */
        protected function getDatabase(): object
        {
            ++$this->databaseCalls;
            if ($this->database === null) {
                throw new \RuntimeException('Malformed team season list reached SQL.');
            }

            return $this->database;
        }

        /** Provide the authenticated administrator for association audit fields. */
        protected function administratorApplication(): object
        {
            return new class {
                /** Return a fixed administrator identity. */
                public function getIdentity(): object { return (object) ['id' => 7]; }
            };
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamModel;

    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/admin/src/Model/TeamModel.php';

    /**
     * Compare model results with strict equality independently of assertions.
     *
     * @param mixed $expected Required result.
     * @param mixed $actual Observed result.
     * @param string $context Error details.
     * @return void
     */
    function teamSeasonAssert(mixed $expected, mixed $actual, string $context): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(
                $context . ': expected ' . var_export($expected, true)
                . ', observed ' . var_export($actual, true)
            );
        }
    }

    $parse = new \ReflectionMethod(TeamModel::class, 'normaliseSeasonIds');
    foreach ([
        [[], []],
        [[''], []],
        [[null, 0, '0', '0000'], []],
        [[1, '0002', '2', 1, 3], [1, 2, 3]],
        [['0007', '0008'], [7, 8]],
    ] as [$raw, $expected]) {
        teamSeasonAssert($expected, $parse->invoke(null, $raw),
            'Valid legacy team season IDs were not preserved');

        $model = new TeamModel();
        teamSeasonAssert(true, $model->save(['id' => 14, 'season_ids' => $raw]),
            'Valid team season selection blocked parent save');
        teamSeasonAssert(1, $model->saves, 'Valid team season selection was not saved once');
        teamSeasonAssert($expected, $model->savedData['season_ids'] ?? null,
            'Team season IDs were not canonicalised before model persistence');
    }

    foreach ([
        '7', 7, false, true, ['7junk'], ['7.1'], [' 7'], ['7 '],
        [['7']], [(object) ['id' => 7]], [-3], ['-3'],
        ['+3'], ['1e2'], ['999999999999999999999999999'],
        array_fill(0, 501, 1),
    ] as $raw) {
        teamSeasonAssert(null, $parse->invoke(null, $raw),
            'Invalid team season selector was coerced into a valid ID');

        $model = new TeamModel();
        teamSeasonAssert(false, $model->save(['id' => 14, 'season_ids' => $raw]),
            'Malformed team season list was persisted');
        teamSeasonAssert(0, $model->saves,
            'Invalid season selection reached Joomla parent save');
        teamSeasonAssert(0, $model->databaseCalls,
            'Invalid season selection requested a SQL connection');
        teamSeasonAssert('JLIB_APPLICATION_ERROR_SAVE_FAILED', $model->error,
            'Invalid season list did not report a save error');

        // Also protect direct post-save hook calls from deleting associations.
        try {
            (new \ReflectionMethod($model, 'syncSeasons'))->invoke(
                $model, ['season_ids' => $raw], 14
            );
            // Non-arrays intentionally return without changing relationships.
            if (is_array($raw)) {
                throw new \RuntimeException('Malformed season list reached cleanup.');
            }
        } catch (\InvalidArgumentException $error) {
            teamSeasonAssert(400, $error->getCode(),
                'Malformed post-save list must fail before SQL');
        }
        teamSeasonAssert(0, $model->databaseCalls,
            'Malformed post-save list attempted a relation cleanup query');
    }

    // Missing checkbox field preserves historical no-op behaviour.
    $model = new TeamModel();
    teamSeasonAssert(true, $model->save(['id' => 14, 'name' => 'Example Team']),
        'Missing season checkbox prevented an ordinary team save');
    teamSeasonAssert(1, $model->saves, 'Missing season selection skipped parent save');

    // Missing owner context must fail before SQL or application resolution.
    $model = new TeamModel();
    teamSeasonAssert(false, $model->DeleteTrainigData(12),
        'Training deletion without owner context must fail');
    teamSeasonAssert(false, $model->UpdateTrainigData(['tdids' => [12]]),
        'Training update without owner context must fail');
    teamSeasonAssert(false, $model->DeleteTrainigData(12, 0),
        'Zero team owner must fail');
    teamSeasonAssert(false, $model->addNewTrainigData('12junk'),
        'Malformed training team ID must fail');
    teamSeasonAssert(0, $model->databaseCalls,
        'Invalid training context reached SQL');

    $clock = new \ReflectionMethod(TeamModel::class, 'timeToSeconds');
    foreach ([
        ['00:00', 0], ['9:30', 34200], ['18:30:45', 66645],
        ['23:59:59', 86399], ['25:00', 0], ['12:75', 0],
        ['12:30:60', 0], ['abc', 0],
    ] as [$raw, $expected]) {
        teamSeasonAssert($expected, $clock->invoke(null, $raw),
            'Training clock conversion failed');
    }

    // Selected names are validated before the parent record is persisted.
    foreach ([
        ['teamvalue' => 'invalid'], ['teamvalue' => [1 => ['invalid']]],
        ['teamvalue' => [1 => str_repeat('ä', 76)]],
        ['season_teamname' => [1 => str_repeat('x', 201)]],
        ['teamvalue' => [1 => "bad" . chr(0)]], ['teamvalue' => [1 => chr(255)]],
    ] as $names) {
        $model = new TeamModel();
        $data = ['id' => 14, 'season_ids' => [1]] + $names;
        teamSeasonAssert(false, $model->save($data), 'Invalid selected name accepted');
        teamSeasonAssert(0, $model->saves, 'Invalid name reached parent save');
        teamSeasonAssert(0, $model->databaseCalls, 'Invalid name reached SQL');
    }

    $model = new TeamModel();
    teamSeasonAssert(true, $model->save([
        'id' => 14, 'season_ids' => [1], 'teamvalue' => [1 => str_repeat('ä', 75), 2 => []],
        'season_teamname' => [1 => ''],
    ]), 'Valid selected name or unused checkbox row rejected');

    /**
     * Simulate the association table and savepoint lifecycle entirely in memory.
     */
    final class TeamSeasonFixtureDatabase
    {
        public array $rows = [1 => ['id' => 10, 'team_id' => 14, 'season_id' => 1, 'teamname' => 'Old'],
            3 => ['id' => 30, 'team_id' => 14, 'season_id' => 3]];
        public array $events = [];
        public string $fail = '';
        private array $snapshot = [];
        private int $season = 0;
        private array $keep = [];

        /** Start the fixture transaction. */
        public function transactionStart(bool $savepoint): void {
            $this->events[] = 'start';
            $this->snapshot = $this->rows;
        }
        /** Commit unless a simulated commit error occurs. */
        public function transactionCommit(bool $savepoint): void {
            if ($this->fail === 'commit') {
                throw new \RuntimeException('fixture commit failed');
            }
            $this->events[] = 'commit';
        }
        /** Restore the original association rows. */
        public function transactionRollback(bool $savepoint): void {
            $this->events[] = 'rollback';
            $this->rows = $this->snapshot;
        }
        /** Return the fluent query fixture. */
        public function createQuery(): self { return $this; }
        /** Return an unchanged trusted identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Capture a select operation. */
        public function select(string $name): self { return $this; }
        /** Accept the trusted source table. */
        public function from(string $name): self { return $this; }
        /** Accept a bound predicate. */
        public function where(string $value): self { return $this; }
        /** Capture the current season lookup parameter. */
        public function bind(string $key, mixed $value, mixed $type): self {
            if ($key === ':seasonId') {
                $this->season = $value;
            }
            return $this;
        }
        /** Accept the completed query. */
        public function setQuery(object $query): self { return $this; }
        /** Return the association ID or null for a new season. */
        public function loadResult(): ?int { return $this->rows[$this->season]['id'] ?? null; }
        /** Add a new fixture association or report a failed insert. */
        public function insertObject(string $table, object $link): bool {
            $this->events[] = 'insert';
            if ($this->fail === 'insert') {
                return false;
            }
            $this->rows[$link->season_id] = (array) $link + ['id' => 20];
            return true;
        }
        /** Update the fixture association or report a failed update. */
        public function updateObject(string $table, object $link, string $key, bool $nulls): bool {
            $this->events[] = 'update';
            if ($this->fail === 'update') {
                return false;
            }
            $this->rows[$this->season] = array_replace($this->rows[$this->season], (array) $link);
            return true;
        }
        /** Prepare cleanup with no retained IDs by default. */
        public function delete(string $table): self {
            $this->keep = [];
            return $this;
        }
        /** Preserve the selected association IDs. */
        public function whereNotIn(string $field, array $values, mixed $type): self {
            $this->keep = $values;
            return $this;
        }
        /** Simulate cleanup or a failed cleanup query. */
        public function execute(): bool {
            $this->events[] = 'cleanup';
            if ($this->fail === 'cleanup') {
                return false;
            }
            $this->rows = array_intersect_key($this->rows, array_flip($this->keep));
            return true;
        }
    }

    $sync = new \ReflectionMethod(TeamModel::class, 'syncSeasons');
    $data = ['season_ids' => [1, 2], 'teamvalue' => [1 => 'Updated', 2 => 'New'],
        'season_teamname' => [2 => 'New seasonal name']];
    foreach (['update', 'insert', 'cleanup', 'commit'] as $failure) {
        $model = new TeamModel();
        $db = new TeamSeasonFixtureDatabase();
        $model->database = $db;
        $before = $db->rows;
        $db->fail = $failure;
        try {
            $sync->invoke($model, $data, 14);
            throw new \LogicException('Failed association transaction reported success');
        } catch (\RuntimeException) {
            teamSeasonAssert($before, $db->rows, 'Partial association changes survived rollback');
            teamSeasonAssert('rollback', end($db->events), 'Association rollback was not attempted');
        }
    }

    $model = new TeamModel();
    $model->database = $db = new TeamSeasonFixtureDatabase();
    $sync->invoke($model, $data, 14);
    teamSeasonAssert(['start', 'update', 'insert', 'cleanup', 'commit'], $db->events, 'Wrong transaction order');
    teamSeasonAssert([1, 2], array_keys($db->rows), 'Selected season links not preserved');
    teamSeasonAssert('Updated', $db->rows[1]['teamname'], 'Existing seasonal name lost');
    teamSeasonAssert('New', $db->rows[2]['teamname'], 'New seasonal name lost');
    teamSeasonAssert('New seasonal name', $db->rows[2]['season_teamname'], 'New second seasonal name lost');
    $sync->invoke($model, ['season_ids' => []], 14);
    teamSeasonAssert([], $db->rows, 'Explicit empty selection did not clear links');

    echo "Joomla 5/6 team season names, transactions and training input boundaries: OK\n";
}
