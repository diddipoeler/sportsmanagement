<?php
/**
 * Verify the native administrator match-number filter's project and round scope.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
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

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    // Supply only the list state and database contract needed by getListQuery.
    class SportsManagementListModel
    {
        public array $fixtureState = [];

        /** Return the requested fixture state or its supplied default. */
        public function getState($key = null, $default = null)
        {
            return $this->fixtureState[$key] ?? $default;
        }

        /** Expose a recording database for the query construction test. */
        public function getDatabase(): \MatchPresenceTestDatabase
        {
            return new \MatchPresenceTestDatabase();
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\MatchesModel;

    define('_JEXEC', 1);

    final class MatchPresenceTestQuery
    {
        public array $clauses = [];
        public array $bindings = [];
        public array $joins = [];
        public array $selects = [];

        /** Record query-builder calls without contacting a SQL server. */
        public function __call(string $method, array $arguments): self
        {
            if ($method === 'where') {
                $this->clauses[] = $arguments[0];
            } elseif ($method === 'bind') {
                $this->bindings[$arguments[0]] = [$arguments[1], $arguments[2]];
            } elseif ($method === 'join') {
                $this->joins[] = $arguments[1];
            } elseif ($method === 'select') {
                $this->selects = array_merge($this->selects, (array) $arguments[0]);
            }

            return $this;
        }
    }

    final class MatchPresenceTestDatabase
    {
        private MatchPresenceTestQuery $query;

        /** Capture the project lookup with its sport-type metadata. */
        public function setQuery(MatchPresenceTestQuery $query, int $offset = 0, int $limit = 0): void
        {
            $this->query = $query;
        }

        /** Fail when the event-time alias needed by the editor is not selected. */
        public function loadObject(): object
        {
            if (!in_array('`st`.`eventtime` AS `useeventtime`', $this->query->selects, true)
                || ($this->query->bindings[':projectId'] ?? null) !== [37, 'integer']) {
                throw new RuntimeException('Match project lookup must include the sport event-time setting.');
            }
            return (object) ['id' => 37, 'useeventtime' => 1];
        }

        /** Create a fresh query recorder for each model call. */
        public function createQuery(): MatchPresenceTestQuery
        {
            return new MatchPresenceTestQuery();
        }

        /** Quote qualified SQL names and optional aliases. */
        public function quoteName(string $name, ?string $alias = null): string
        {
            $quoted = '`' . str_replace('.', '`.`', $name) . '`';

            return $quoted . ($alias !== null ? ' AS `' . $alias . '`' : '');
        }

        /** Quote the literal empty string used by the presence predicates. */
        public function quote(string $value): string
        {
            return "'" . str_replace("'", "''", $value) . "'";
        }
    }

    require dirname(__DIR__, 2) . '/admin/src/Model/MatchesModel.php';
    $class = new ReflectionClass(MatchesModel::class);
    $model = $class->newInstanceWithoutConstructor();
    $queryMethod = $class->getMethod('getListQuery');

    foreach (['', 'filled', 'empty', 'invalid'] as $presence) {
        $model->fixtureState = [
            'context.project_id' => 37,
            'context.round_id' => 82,
            'context.project_team_id' => 0,
            'filter.match_number_presence' => $presence,
            'filter.match_date_presence' => '',
            'filter.state' => '',
        ];
        $query = $queryMethod->invoke($model);
        $where = implode(' AND ', $query->clauses);
        $crossRound = in_array($presence, ['filled', 'empty'], true);
        if (($query->bindings[':projectId'] ?? null) !== [37, 'integer']
            || !str_contains($where, '`r`.`project_id` = :projectId')
            || !str_contains(implode(' ', $query->joins), '`r`.`id` = `mc`.`round_id`')
            || isset($query->bindings[':roundId']) === $crossRound
            || str_contains($where, 'TRIM(`mc`.`match_number`)') !== $crossRound
            || str_contains($where, 'NOT (`mc`.`match_number` IS NULL') !== ($presence === 'filled')) {
            throw new RuntimeException('Unexpected project/round scope for match number filter: ' . $presence);
        }
    }

    $model->fixtureState['context.project_id'] = 0;
    $model->fixtureState['filter.match_number_presence'] = 'filled';
    if (!in_array('1 = 0', $queryMethod->invoke($model)->clauses, true)) {
        throw new RuntimeException('Match presence filter must not query every project without a selected project.');
    }

    if ($model->getProject(37)->useeventtime !== 1 || $model->getProject(0) !== null) {
        throw new RuntimeException('Event time setting not retained by match project lookup.');
    }

    echo "Match number presence filter project/round contracts verified.\n";
}
