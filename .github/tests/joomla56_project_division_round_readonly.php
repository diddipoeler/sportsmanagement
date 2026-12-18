<?php
/**
 * Verify Joomla 5/6 project division isolation and read-only round resolution.
 *
 * Runs the native base project model against an isolated fake Joomla database
 * and checks bind parameters, foreign roots, malformed favourite IDs and
 * the absence of anonymous project writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    final class ParameterType
    {
        public const INTEGER = 'integer';
        public const STRING = 'string';
    }
}

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryInterface
    {
    }
}

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return $key === 'COM_SPORTSMANAGEMENT_MATCHDAY_NAME' ? "Spieltag 'Test'" : $key;
        }
    }
}

namespace Joomla\CMS\Log {
    final class Log
    {
        public const ERROR = 'error';
        public static array $messages = [];

        public static function add(string $message, mixed $level, string $category): void
        {
            self::$messages[] = [$message, $level, $category];
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    abstract class SportsManagementModel
    {
        public object $database;
        public object $application;

        /**
         * Return the synthetic database used by read-only model tests.
         *
         * @return object Query-tracking database double.
         */
        protected function getDatabase(): object
        {
            return $this->database;
        }

        /** @return object Frontend application double. */
        protected function siteApplication(): object
        {
            return $this->application;
        }
    }

    // Load the base model only after its Joomla framework stub exists.
    \define('_JEXEC', 1);
    require_once \dirname(__DIR__, 2) . '/site/src/Model/SportsManagementProjectModel.php';
    foreach (['ProjectModel', 'ResultsDataModel', 'RankingModel', 'ResultsrankingDataModel'] as $modelFile) {
        require_once \dirname(__DIR__, 2) . '/site/src/Model/' . $modelFile . '.php';
    }

    class ProjectScopeTestModel extends SportsManagementProjectModel
    {
        public object $project;

        /**
         * Return a synthetic project without database reads.
         *
         * Keeps the round selection under test independent from project joins.
         *
         * @return object Project fixture.
         */
        public function getProject(): ?object
        {
            return $this->project;
        }

        /**
         * Make the protected subtree reader callable by isolated tests.
         *
         * @param int $root Root division identifier.
         * @return array Division identifiers including descendants.
         */
        public function descendants(int $root): array
        {
            return $this->getDivisionTreeIds($root);
        }
    }
}

namespace {
    $assert = static function (bool $ok, string $reason): void {
        if (!$ok) {
            throw new \RuntimeException($reason);
        }
    };

    $database = new class {
        public array $queries = [];
        public array $divisions = [];
        public ?object $row = null;
        public array $objectQueue = [];
        public int $writes = 0;
        public bool $fail = false;

        /**
         * Allocate an isolated query with its own bound values.
         *
         * @return object Fluent fake Joomla query.
         */
        public function createQuery(): object
        {
            return new class {
                public array $bindings = [];
                public array $where = [];
                public array $order = [];
                public array $columns = [];

                /** @return self The query after selecting columns. */
                public function select(mixed $columns): self { $this->columns = (array) $columns; return $this; }
                /** @return self The query after choosing the source table. */
                public function from(mixed $table): self { return $this; }
                /** @return self The query after adding an SQL join. */
                public function join(mixed $type, mixed $condition): self { return $this; }

                /**
                 * Remember each bound condition for project ownership assertions.
                 *
                 * @param string $expression SQL condition with a named placeholder.
                 * @return self Fluent query instance.
                 */
                public function where(string $expression): self
                {
                    $this->where[] = $expression;
                    return $this;
                }

                /**
                 * Track each typed named parameter independently.
                 *
                 * @param string $name Placeholder identifier.
                 * @param mixed $value SQL parameter value.
                 * @param string $type Parameter type.
                 * @return self Fluent query instance.
                 */
                public function bind(string $name, &$value, string $type): self
                {
                    $this->bindings[$name] = [$value, $type];
                    return $this;
                }

                /**
                 * Record read-only row ordering requested by the model.
                 *
                 * @param mixed $rule SQL order clause.
                 * @return self Fluent query instance.
                 */
                public function order(mixed $rule): self
                {
                    $this->order[] = $rule;
                    return $this;
                }
            };
        }

        /**
         * Format a column or table name for the query double.
         *
         * @param string $column SQL identifier.
         * @return string Quoted identifier.
         */
        public function quoteName(string $column): string { return '"' . $column . '"'; }

        /**
         * Capture each query submitted by a native project model.
         *
         * @param object $query Fluent query instance.
         * @param int $offset Result offset.
         * @param int $limit Result limit.
         * @return void
         */
        public function setQuery(object $query, int $offset = 0, int $limit = 0): void
        {
            $this->queries[] = $query;
            if ($this->fail) { throw new \RuntimeException('private-sql-password=secret'); }
        }

        /** @return object|null Synthetic division or round. */
        public function loadObject(): ?object { return $this->objectQueue !== [] ? array_shift($this->objectQueue) : $this->row; }
        /** @return null No season-specific logo in the fixture. */
        public function loadResult(): mixed { return null; }
        /** @return array Synthetic project-owned division rows. */
        public function loadObjectList(): array {
            return array_map(static fn ($row) => is_object($row) ? clone $row : $row, $this->divisions);
        }

        /**
         * Fail whenever a public model attempts to write to the database.
         *
         * @param string $table Table being modified.
         * @param object $record Record with changed fields.
         * @param string $key Primary key.
         * @return never This method is forbidden in read-only requests.
         */
        public function updateObject(string $table, object $record, string $key): never
        {
            ++$this->writes;
            throw new \RuntimeException('Read-only frontend query attempted a database write.');
        }
    };

    $model = (new \ReflectionClass(
        \Diddipoeler\Component\SportsManagement\Site\Model\ProjectScopeTestModel::class
    ))->newInstanceWithoutConstructor();
    $model->database = $database;
    $model->project = (object) ['current_round' => 1, 'current_round_auto' => 1, 'auto_time' => 7200];
    $model->setProjectId(9);

    $assert($model->getDivision(0) === null && $database->queries === [], 'Invalid division touched the database.');
    $database->row = (object) ['id' => 12, 'project_id' => 9];
    $assert($model->getDivision(12)?->id === 12, 'Project-owned division did not load.');
    $divisionQuery = $database->queries[0];
    $assert(
        $divisionQuery->bindings[':divisionId'] === [12, \Joomla\Database\ParameterType::INTEGER]
        && $divisionQuery->bindings[':divisionProjectId'] === [9, \Joomla\Database\ParameterType::INTEGER]
        && count($divisionQuery->where) === 2,
        'Division query must bind both project and division IDs.'
    );

    $database->divisions = [
        (object) ['id' => 11, 'parent_id' => 10],
        (object) ['id' => 10, 'parent_id' => 0],
        (object) ['id' => 12, 'parent_id' => 11],
        (object) ['id' => 13, 'parent_id' => 13],
        null,
    ];
    $assert($model->descendants(77) === [], 'Unknown or foreign root must not become a fabricated division.');
    $assert($model->descendants(10) === [10, 11, 12], 'Project-owned division descendants changed.');
    $treeQuery = $database->queries[2];
    $assert($treeQuery->bindings[':divisionTreeProjectId'][0] === 9, 'Division tree must be project-bound.');

    $model->project = (object) ['fav_team' => '07,7, 23junk, +3, 0011, 0, 92233720368547758080, -5'];
    $assert($model->getFavTeams() === [7, 11], 'Favourite teams accepted partial, duplicate or overflowing IDs.');

    $model->project = (object) ['current_round' => 1, 'current_round_auto' => 1, 'auto_time' => 7200];
    $database->row = (object) ['id' => 4, 'roundcode' => 8, 'alias' => 'round'];
    $assert($model->getCurrentRound() === 4, 'Automatic round was not resolved.');
    $assert($model->getCurrentRoundNumber() === 8, 'Automatic round code was not resolved.');
    $assert($database->writes === 0, 'Frontend round retrieval modified project state.');

    // Exercise all four actual public model methods against the shared query.
    $database->divisions = [
        (object) ['id' => 17, 'alias' => 'first', 'name' => 'First', 'round_date_first' => '2026-01-01'],
        (object) ['id' => 18, 'alias' => '', 'name' => '', 'round_date_first' => null],
        (object) ['id' => 19, 'alias' => null, 'name' => 'Imported', 'round_date_first' => null],
    ];
    $application = new class {
        public array $messages = [];
        public function enqueueMessage(string $message, string $type): void
        {
            $this->messages[] = [$message, $type];
        }
    };
    $models = [];
    foreach (['ProjectModel', 'ResultsDataModel', 'RankingModel', 'ResultsrankingDataModel'] as $name) {
        $class = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $name;
        $reader = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $reader->database = $database;
        $reader->application = $application;
        $reader->setProjectId(9);
        $models[$name] = $reader;

        $options = $reader->getRoundOptions('DESC');
        $assert(count($options) === 3 && array_column($options, 'value') === [17, 18, 19],
            $name . ': round values changed');
        $assert(array_column($options, 'slug') === ['17:first', '18', '19'],
            $name . ': aliasless rounds were not normalised');
        $assert(array_column($options, 'text') === ['First (2026-01-01)', "Spieltag 'Test' 18", 'Imported'],
            $name . ': round labels were not built in PHP');
        $assert(property_exists($options[0], 'id') === ($name === 'ResultsDataModel'),
            $name . ': legacy option record shape changed');
        $query = $database->queries[array_key_last($database->queries)];
        $assert($query->bindings[':roundOptionsProjectId'] === [9, \Joomla\Database\ParameterType::INTEGER]
            && $query->where === ['"project_id" = :roundOptionsProjectId']
            && $query->order === ['"roundcode" DESC']
            && !str_contains(implode(' ', $query->columns), 'CONCAT'),
            $name . ': scoped, portable round query contract changed');

        $reader->getRoundOptions('invalid');
        $assert($database->queries[array_key_last($database->queries)]->order === ['"roundcode" ASC'],
            $name . ': unsafe ordering did not fall back to ASC');
        $reader->setProjectId(0);
        $count = count($database->queries);
        $assert($reader->getRoundOptions() === [] && count($database->queries) === $count,
            $name . ': missing project must not execute a database query');
        $reader->setProjectId(9);
    }

    $plain = $models['ProjectModel']->getRoundOptions('ASC', false);
    $assert(!property_exists($plain[0], 'slug') && $plain[0]->value === 17,
        'Project model lost the historical unslugged selector option');

    // Current-round callers now share the result of the automatic/manual
    // resolver rather than performing a fourth database read for the slug.
    $database->objectQueue = [
        (object) ['id' => 9, 'league_id' => 1, 'season_id' => 2,
            'current_round' => 18, 'current_round_auto' => 0, 'auto_time' => 0],
        (object) ['id' => 18, 'roundcode' => 2, 'alias' => ''],
    ];
    $count = count($database->queries);
    $current = $models['ProjectModel']->getCurrentRoundData();
    $assert((array) $current === ['id' => 18, 'roundcode' => 2, 'round_slug' => '18']
        && count($database->queries) === $count + 3,
        'Current-round compatibility object must reuse the native resolver without an extra query.');

    $combined = $models['ResultsrankingDataModel'];
    $database->row = (object) ['id' => 18, 'alias' => ''];
    $assert($combined->getRoundSlug(18) === '18', 'Combined results lost aliasless round reference.');
    $query = $database->queries[array_key_last($database->queries)];
    $assert($query->bindings[':roundSlugId'][0] === 18
        && $query->bindings[':roundSlugProjectId'][0] === 9
        && count($query->where) === 2, 'Combined round reference lost project ownership.');
    $database->row = (object) ['id' => 99, 'alias' => 'foreign'];
    $assert($combined->getRoundSlug(18) === '', 'Unexpected round row was accepted.');

    // The native ranking model used to expose the raw exception to visitors.
    $database->fail = true;
    $assert($models['RankingModel']->getRoundOptions() === []
        && $application->messages === [['JERROR_AN_ERROR_HAS_OCCURRED', 'error']],
        'Ranking failure must return empty choices and a generic message.');
    $logs = \Joomla\CMS\Log\Log::$messages;
    $assert(count($logs) === 1 && str_contains($logs[0][0], 'RuntimeException')
        && !str_contains($logs[0][0], 'private-sql-password')
        && $logs[0][1] === 'error' && $logs[0][2] === 'com_sportsmanagement',
        'Ranking failure exposed private SQL details or lost sanitised diagnostics.');
    $database->fail = false;
    $assert($database->writes === 0, 'Round options must never write project state.');

    $model->setProjectId(0);
    $count = count($database->queries);
    $assert($model->getDivision(12) === null && $model->descendants(10) === [], 'Missing project bypassed read guards.');
    $assert(count($database->queries) === $count, 'Missing project ID executed database queries.');

    echo "Joomla 5/6 project divisions, favourites, shared round options and read-only resolution: OK\n";
}
