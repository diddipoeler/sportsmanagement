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
        public array $post = [];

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
            return new class($this->post) {
                /** Store the submitted form fields. */
                public function __construct(private array $post) {}

                /** Expose the submitted POST data through the Joomla input fixture. */
                public function getInput(): object {
                    return (object) ['post' => new class($this->post) {
                        /** Store the submitted POST array. */
                        public function __construct(private array $values) {}

                        /** Return the raw submitted fields. */
                        public function getArray(): array { return $this->values; }
                    }];
                }

                /** Return a fixed administrator identity. */
                public function getIdentity(): object {
                    return new class {
                        public int $id = 7;

                        /** Permit the fixture administrator to edit team training. */
                        public function authorise(string $action, string $asset): bool {
                            return $action === 'core.edit' && $asset === 'com_sportsmanagement';
                        }
                    };
                }

                /** Accept the training-change notification state. */
                public function setUserState(string $key, mixed $value): void {}

                /** Capture success notices without a real application. */
                public function enqueueMessage(string $message, string $type): void {}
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

    // Validate submitted fields for the entire training batch before SQL.
    foreach ([
        ['time_start' => '09:00'], ['time_start' => [1 => '25:00']],
        ['time_end' => [2 => ['invalid']]], ['dayofweek' => [1 => 8]],
        ['dayofweek' => [1 => true]], ['dayofweek' => [1 => '2junk']],
        ['place' => [1 => str_repeat('ä', 256)]], ['notes' => [1 => chr(0)]],
        ['notes' => [1 => str_repeat('x', 65536)]],
    ] as $invalid) {
        $model = new TeamModel();
        teamSeasonAssert(false, $model->UpdateTrainigData(['tdids' => [1, 2]] + $invalid, 14),
            'Malformed training row was accepted');
        teamSeasonAssert(0, $model->databaseCalls, 'Malformed training row reached SQL');
    }

    /** In-memory training table with rollback and owner-scoped lookups. */
    final class TeamTrainingFixtureDatabase
    {
        public array $rows = [
            1 => ['team_id' => 14, 'time_start' => 3600, 'time_end' => 7200, 'place' => 'Old', 'notes' => 'Keep', 'dayofweek' => 1],
            2 => ['team_id' => 14, 'time_start' => 3600, 'time_end' => 7200, 'place' => 'Old 2', 'notes' => 'Keep 2', 'dayofweek' => 2],
            3 => ['team_id' => 15, 'time_start' => 3600, 'time_end' => 7200, 'place' => 'Foreign', 'notes' => '', 'dayofweek' => 3],
        ];
        public string $fail = '';
        public array $events = [];
        private array $snapshot = [];
        private int $id = 0;
        private int $owner = 0;
        private int $affected = 0;

        /** Begin an isolated fixture transaction. */
        public function transactionStart(bool $savepoint): void {
            $this->snapshot = $this->rows;
            $this->events[] = 'start';
        }
        /** Commit or simulate a failed commit. */
        public function transactionCommit(bool $savepoint): void {
            if ($this->fail === 'commit') {
                throw new \RuntimeException('private commit details');
            }
            $this->events[] = 'commit';
        }
        /** Restore the previous rows. */
        public function transactionRollback(bool $savepoint): void {
            $this->rows = $this->snapshot;
            $this->events[] = 'rollback';
        }
        /** Provide a fluent fixture query. */
        public function createQuery(): self { return $this; }
        /** Preserve trusted column names. */
        public function quoteName(string $name): string { return $name; }
        /** Accept selected columns. */
        public function select(array $fields): self { return $this; }
        /** Accept the fixed source table. */
        public function from(string $name): self { return $this; }
        /** Accept the bound query predicate. */
        public function where(string $value): self { return $this; }
        /** Capture record and owner query bindings. */
        public function bind(string $key, mixed $value, mixed $type): self {
            if ($key === ':trainingUpdateId' || $key === ':trainingId') {
                $this->id = $value;
            }
            if ($key === ':trainingOwner') {
                $this->owner = $value;
            }
            return $this;
        }
        /** Accept the completed fixture query. */
        public function setQuery(object $query): self { return $this; }
        /** Return the row only if it belongs to the selected team. */
        public function loadObject(): ?object {
            $row = $this->rows[$this->id] ?? null;
            return $row !== null && $row['team_id'] === $this->owner ? (object) $row : null;
        }
        /** Accept the trusted training table for a deletion. */
        public function delete(string $table): self { return $this; }
        /** Remove only a row owned by the selected team. */
        public function execute(): bool {
            $this->events[] = 'delete:' . $this->id;
            $this->affected = 0;
            if ($this->fail === 'delete') {
                return false;
            }
            if (($this->rows[$this->id]['team_id'] ?? null) === $this->owner) {
                unset($this->rows[$this->id]);
                $this->affected = 1;
            }
            return true;
        }
        /** Return the number of rows removed by the preceding query. */
        public function getAffectedRows(): int { return $this->affected; }
        /** Create a training row or simulate an insertion failure. */
        public function insertObject(string $table, object $row): bool {
            $this->events[] = 'insert';
            if ($this->fail === 'insert') {
                return false;
            }
            $this->rows[4] = (array) $row + ['time_start' => 0, 'time_end' => 0, 'place' => '', 'dayofweek' => 0];
            return true;
        }
        /** Apply the update or fail on the second selected row. */
        public function updateObject(string $table, object $row, string $key, bool $nulls): bool {
            $this->events[] = 'update:' . $row->id;
            if ($row->id === 2 && $this->fail === 'second') {
                return false;
            }
            $values = (array) $row;
            unset($values['id']);
            $this->rows[$row->id] = array_replace($this->rows[$row->id], $values);
            return true;
        }
    }

    $training = ['tdids' => [1, 2, 3], 'time_start' => [1 => '09:30', 2 => ''],
        'dayofweek' => [1 => '7'], 'place' => [2 => 'New place', 3 => 'Do not write']];
    foreach (['second', 'commit'] as $failure) {
        $model = new TeamModel();
        $model->database = $db = new TeamTrainingFixtureDatabase();
        $before = $db->rows;
        $db->fail = $failure;
        TeamModel::$change_training_date = false;
        teamSeasonAssert(false, $model->UpdateTrainigData($training, 14), 'Failed training batch reported success');
        teamSeasonAssert($before, $db->rows, 'Partial training batch survived rollback');
        teamSeasonAssert('rollback', end($db->events), 'Training rollback missing');
        teamSeasonAssert(false, TeamModel::$change_training_date, 'Failed batch marked training as changed');
    }
    $model = new TeamModel();
    $model->database = $db = new TeamTrainingFixtureDatabase();
    TeamModel::$change_training_date = false;
    teamSeasonAssert(true, $model->UpdateTrainigData($training, 14), 'Valid training update failed');
    teamSeasonAssert(['start', 'update:1', 'update:2', 'commit'], $db->events, 'Wrong training batch lifecycle');
    teamSeasonAssert(34200, $db->rows[1]['time_start'], 'Training start time not converted');
    teamSeasonAssert(7, $db->rows[1]['dayofweek'], 'Training weekday not converted');
    teamSeasonAssert('Keep', $db->rows[1]['notes'], 'Unsubmitted notes overwritten');
    teamSeasonAssert(0, $db->rows[2]['time_start'], 'Empty time did not preserve legacy midnight');
    teamSeasonAssert('New place', $db->rows[2]['place'], 'Training place not updated');
    teamSeasonAssert('Foreign', $db->rows[3]['place'], 'Foreign team training record was changed');
    teamSeasonAssert(true, TeamModel::$change_training_date, 'Committed change not recorded');

    // Validate the combined request before any primary or related write.
    $plan = new \ReflectionMethod(TeamModel::class, 'trainingRequest');
    teamSeasonAssert(['delete' => null, 'updates' => [], 'add' => false],
        $plan->invoke(null, ['notes' => 'Unrelated form value']), 'Unrelated field blocked ordinary save');
    teamSeasonAssert(['delete' => 1, 'updates' => [1, 2], 'add' => true],
        $plan->invoke(null, ['delete' => ['0001'], 'tdids' => [1, '0002', 2], 'add_trainingData' => '1']),
        'Valid training operation plan changed');

    foreach ([
        ['delete' => '1'], ['delete' => [1, 2]], ['delete' => [['1']]],
        ['tdids' => '2'], ['tdids' => [2], 'time_start' => [2 => '29:00']],
        ['add_trainingData' => ['1']], ['add_trainingData' => 'yes'],
        ['delete' => [1], 'tdids' => [2], 'dayofweek' => [2 => 9]],
    ] as $invalid) {
        $model = new TeamModel();
        $model->post = $invalid;
        foreach (['prepareSportsManagementData', 'afterSportsManagementSave'] as $phase) {
            try {
                $method = new \ReflectionMethod($model, $phase);
                $phase === 'prepareSportsManagementData'
                    ? $method->invoke($model, ['id' => 14])
                    : $method->invoke($model, ['id' => 14], 14, false);
                throw new \LogicException('Invalid training request passed ' . $phase);
            } catch (\InvalidArgumentException) {
                teamSeasonAssert(0, $model->databaseCalls, 'Invalid combined request reached SQL');
            }
        }
    }

    // No-op submissions, including numeric strings returned by SQL drivers,
    // must not write unchanged values or trigger a training change notice.
    $model = new TeamModel();
    $model->database = $db = new TeamTrainingFixtureDatabase();
    $db->rows[1]['time_start'] = '3600';
    $db->rows[1]['dayofweek'] = '1';
    $before = $db->rows;
    TeamModel::$change_training_date = false;
    teamSeasonAssert(true, $model->UpdateTrainigData([
        'tdids' => [1, 2], 'time_start' => [1 => '01:00'], 'dayofweek' => [1 => '1'],
    ], 14), 'Unchanged training request failed');
    teamSeasonAssert(['start', 'commit'], $db->events, 'Unchanged training rows were written');
    teamSeasonAssert($before, $db->rows, 'Unchanged values were overwritten');
    teamSeasonAssert(false, TeamModel::$change_training_date, 'Unchanged training flagged as changed');

    // Exercise the common transaction used by all three public operations
    // and by a combined training request in the team editor.
    $batch = new \ReflectionMethod(TeamModel::class, 'persistTrainingBatch');
    $values = [1 => ['place' => 'Deleted row'], 2 => ['place' => 'Updated'], 3 => ['place' => 'Foreign']];
    foreach (['delete', 'second', 'insert', 'commit'] as $failure) {
        $model = new TeamModel();
        $model->database = $db = new TeamTrainingFixtureDatabase();
        $before = $db->rows;
        $db->fail = $failure;
        TeamModel::$change_training_date = false;
        teamSeasonAssert(false, $batch->invoke($model, 14, $values, 1, true), 'Combined training batch falsely succeeded');
        teamSeasonAssert($before, $db->rows, 'Earlier training operations survived failed combined transaction');
        teamSeasonAssert('rollback', end($db->events), 'Combined training transaction did not roll back');
        teamSeasonAssert(false, TeamModel::$change_training_date, 'Failed combined batch announced a change');
    }

    $model = new TeamModel();
    $model->database = $db = new TeamTrainingFixtureDatabase();
    TeamModel::$change_training_date = false;
    teamSeasonAssert(true, $batch->invoke($model, 14, $values, 1, true), 'Valid combined training batch failed');
    teamSeasonAssert(['start', 'delete:1', 'update:2', 'insert', 'commit'], $db->events, 'Combined batch was not a single transaction');
    teamSeasonAssert([2, 3, 4], array_keys($db->rows), 'Combined batch changed the wrong rows');
    teamSeasonAssert('Updated', $db->rows[2]['place'], 'Combined batch lost update');
    teamSeasonAssert('Foreign', $db->rows[3]['place'], 'Combined batch changed a foreign training row');
    teamSeasonAssert(14, $db->rows[4]['team_id'], 'Combined batch inserted wrong team ID');
    teamSeasonAssert(true, TeamModel::$change_training_date, 'Committed combined batch did not record change');

    // Keep the established public methods and their owner-scoped behaviour.
    $model = new TeamModel();
    $model->database = $db = new TeamTrainingFixtureDatabase();
    TeamModel::$change_training_date = false;
    $before = $db->rows;
    teamSeasonAssert(true, $model->DeleteTrainigData(3, 14), 'Foreign row no-op failed');
    teamSeasonAssert($before, $db->rows, 'Foreign row was deleted');
    teamSeasonAssert(false, TeamModel::$change_training_date, 'No-op delete flagged a change');
    teamSeasonAssert(true, $model->DeleteTrainigData(1, 14), 'Own row deletion failed');
    teamSeasonAssert(false, isset($db->rows[1]), 'Own training row was not deleted');
    teamSeasonAssert(true, $model->addNewTrainigData(14), 'Public training creation failed');
    teamSeasonAssert(14, $db->rows[4]['team_id'], 'Public training creation lost owner');

    echo "Joomla 5/6 team season and combined training transaction checks: OK\n";
}
