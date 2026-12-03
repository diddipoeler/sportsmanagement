<?php
/**
 * Regression coverage for scoped XML result updates.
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
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectResultUpdateService;
    use Joomla\Database\DatabaseInterface;
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectResultUpdateService.php';

    final class ResultQuery
    {
        public array $bindings = [];
        public array $conditions = [];
        public array $joins = [];
        public string $table = '';
        /** Record the selected field. */
        public function select(string $field): self { return $this; }
        /** Record the source table. */
        public function from(string $table): self { $this->table = $table; return $this; }
        /** Record the join for project scoping. */
        public function join(string $type, string $condition): self { $this->joins[] = $condition; return $this; }
        /** Record a filter condition. */
        public function where(string $condition): self { $this->conditions[] = $condition; return $this; }
        /** Record a bound identifier. */
        public function bind(string $name, int $value, string $type): self { $this->bindings[$name] = $value; return $this; }
    }

    final class ResultDatabase implements DatabaseInterface
    {
        public array $queries = [];
        public array $writes = [];
        public mixed $mapping = '42';
        public array $matches = [101];
        public bool $success = true;
        /** Create a fresh fixture query. */
        public function createQuery(): ResultQuery { return new ResultQuery(); }
        /** Preserve SQL identifiers and aliases for assertions. */
        public function quoteName(string $name, ?string $alias = null): string { return $alias === null ? $name : $name . ' AS ' . $alias; }
        /** Capture bound queries and requested limits. */
        public function setQuery(ResultQuery $query, int $offset, int $limit): void { $this->queries[] = [$query, $limit]; }
        /** Return the selected project's import ID. */
        public function loadResult(): mixed { return $this->mapping; }
        /** Return matching fixture identifiers. */
        public function loadColumn(): array { return $this->matches; }
        /** Capture only the attempted score update. */
        public function updateObject(string $table, object $row, string $key): bool { $this->writes[] = [$table, clone $row, $key]; return $this->success; }
    }

    /** Assert a result update invariant with a descriptive failure. */
    function verifyResultUpdate(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $project = simplexml_load_string('<record><id>0042</id></record>');
    $match = simplexml_load_string('<record><id>0007</id><team1_result>2.75</team1_result><team2_result>0</team2_result></record>');
    $data = ['project' => $project, 'match' => [$match]];
    $db = new ResultDatabase();
    $service = new XmlProjectResultUpdateService($db);
    $report = $service->update(10, $data);
    verifyResultUpdate(count($db->writes) === 1 && get_object_vars($db->writes[0][1]) === ['id' => 101, 'team1_result' => '2.75', 'team2_result' => '0'], 'Decimal XML score pair was changed');
    verifyResultUpdate(count($db->queries) === 2 && $db->queries[1][0]->bindings === [':projectId' => 10, ':sourceId' => 7]
        && $db->queries[1][1] === 2 && in_array('r.project_id = :projectId', $db->queries[1][0]->conditions, true)
        && str_contains(implode(' ', $db->queries[1][0]->joins), 'r.id = m.round_id'), 'Match lookup lost project scope or ambiguity check');
    verifyResultUpdate(str_contains(implode('', $report), '2.75 - 0'), 'Result report lost scores');

    foreach ([0, 43] as $mapping) {
        $db = new ResultDatabase();
        $db->mapping = $mapping;
        (new XmlProjectResultUpdateService($db))->update(10, $data);
        verifyResultUpdate(count($db->queries) === 1 && $db->writes === [], 'Foreign project reached match update');
    }
    foreach ([[], [101, 102], ['101bad']] as $matches) {
        $db = new ResultDatabase();
        $db->matches = $matches;
        (new XmlProjectResultUpdateService($db))->update(10, $data);
        verifyResultUpdate($db->writes === [], 'Ambiguous or invalid destination reached update');
    }
    foreach (['<team2_result/>', '<team2_result>3bad</team2_result>', '<team2_result>1e999</team2_result>',
        '<team2_result><nested>3</nested></team2_result>', '<team2_result>1</team2_result><team2_result>2</team2_result>', ''] as $bad) {
        $db = new ResultDatabase();
        $record = simplexml_load_string('<record><id>7</id><team1_result>1</team1_result>' . $bad . '</record>');
        (new XmlProjectResultUpdateService($db))->update(10, ['project' => $project, 'match' => [$record]]);
        verifyResultUpdate(count($db->queries) === 1 && $db->writes === [], 'Invalid or missing score reached match lookup');
    }
    $db = new ResultDatabase();
    (new XmlProjectResultUpdateService($db))->update(10, ['project' => $project, 'match' => [$match, $match]]);
    verifyResultUpdate(count($db->queries) === 1 && $db->writes === [], 'Duplicate source match reached update');
    $db = new ResultDatabase();
    (new XmlProjectResultUpdateService($db))->update(0, $data);
    verifyResultUpdate($db->queries === [] && $db->writes === [], 'Unselected project reached SQL');
    $db = new ResultDatabase();
    $db->success = false;
    $report = (new XmlProjectResultUpdateService($db))->update(10, $data);
    verifyResultUpdate(str_contains(implode('', $report), 'failed') && !str_contains(implode('', $report), 'Updated match'), 'Failed write reported success');

    echo "XML result update regression: OK\n";
}
