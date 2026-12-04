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
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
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
        public ?array $targetRows = null;
        public bool $success = true;
        /** Create a fresh fixture query. */
        public function createQuery(): ResultQuery { return new ResultQuery(); }
        /** Preserve SQL identifiers and aliases for assertions. */
        public function quoteName(string $name, ?string $alias = null): string { return $alias === null ? $name : $name . ' AS ' . $alias; }
        /** Capture bound queries and requested limits. */
        public function setQuery(ResultQuery $query, int $offset = 0, int $limit = 0): void { $this->queries[] = [$query, $limit]; }
        /** Return the selected project's import ID. */
        public function loadResult(): mixed { return $this->mapping; }
        /** Return matching rows for the current batch of source IDs. */
        public function loadAssocList(): array {
            $query = $this->queries[count($this->queries) - 1][0];
            $condition = end($query->conditions);
            preg_match('/ IN \(([^)]+)\)$/', $condition, $match);
            $ids = array_map('intval', explode(',', $match[1]));
            $rows = $this->targetRows ?? array_map(
                static fn ($id): array => ['import_match_id' => 7, 'id' => $id],
                $this->matches
            );
            return array_values(array_filter($rows, static fn (array $row): bool => in_array((int) $row['import_match_id'], $ids, true)));
        }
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
    verifyResultUpdate(count($db->queries) === 2 && $db->queries[1][0]->bindings === [':projectId' => 10]
        && in_array('m.import_match_id IN (7)', $db->queries[1][0]->conditions, true) && in_array('r.project_id = :projectId', $db->queries[1][0]->conditions, true)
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
    try {
        (new XmlProjectResultUpdateService($db))->update(10, $data);
        throw new LogicException('Failed write did not abort');
    } catch (RuntimeException $error) {
        verifyResultUpdate($error->getCode() === 500, 'Failed write did not propagate');
    }

    // Equal decimal values must not trigger writes; missing or changed scores must.
    foreach ([
        ['2.7500', '00', false],
        ['+02.75', '-0.00', false],
        ['2.7500000000000001', '0', true],
        ['2.75', null, true],
        ['2.75', '', true],
        ['2.75', '1', true],
        ['2.74', '0', true],
    ] as [$home, $away, $expectWrite]) {
        $db = new ResultDatabase();
        $db->targetRows = [['import_match_id' => 7, 'id' => 101,
            'team1_result' => $home, 'team2_result' => $away]];
        $report = (new XmlProjectResultUpdateService($db))->update(10, $data);
        verifyResultUpdate(count($db->queries) === 2, 'Score comparison added a lookup');
        verifyResultUpdate(count($db->writes) === (int) $expectWrite, 'Incorrect unchanged-score detection');
        verifyResultUpdate(str_contains(implode('', $report), $expectWrite ? 'Updated match' : 'Unchanged match'), 'Incorrect score status');
    }

    // Exercise two full lookup batches and a final partial batch.
    $db = new ResultDatabase();
    $records = [];
    $db->targetRows = [];
    for ($i = 1; $i <= 1001; ++$i) {
        $records[] = (object) ['id' => $i, 'team1_result' => 2, 'team2_result' => 1];
        $db->targetRows[] = ['import_match_id' => $i, 'id' => $i + 10000];
    }
    // A duplicate destination in the second batch must not be updated.
    $db->targetRows[] = ['import_match_id' => 501, 'id' => 99999];
    (new XmlProjectResultUpdateService($db))->update(10, ['project' => $project, 'match' => $records]);
    verifyResultUpdate(count($db->queries) === 4 && count($db->writes) === 1000, 'Lookup batching or ambiguity protection failed');
    verifyResultUpdate(!in_array(10501, array_map(static fn (array $write): int => $write[1]->id, $db->writes), true), 'Ambiguous second-batch match was updated');

    // Report limits must not reduce successful score updates or suppress warnings.
    $db = new ResultDatabase();
    $service = new XmlProjectResultUpdateService($db);
    $records = [];
    $db->targetRows = [];
    for ($id = 1; $id <= 1003; ++$id) {
        $records[] = (object) ['id' => $id, 'team1_result' => '2.75', 'team2_result' => '0'];
        $db->targetRows[] = ['import_match_id' => $id, 'id' => 10000 + $id,
            'team1_result' => $id === 1003 ? '2.750' : '1', 'team2_result' => '0'];
    }
    $records[] = (object) ['id' => 1004, 'team1_result' => 'bad', 'team2_result' => 0];
    $records[] = (object) ['id' => 1005, 'team1_result' => 2, 'team2_result' => 1];
    $report = $service->update(10, ['project' => $project, 'match' => $records]);
    $message = $report['Update match data:'];
    verifyResultUpdate(count($db->writes) === 1002 && count($db->queries) === 4, 'Result report limit affected writes or lookup batches');
    verifyResultUpdate(substr_count($message, 'Updated match ') === 1000 && str_contains($message, 'Additional updated match: </span><strong>2</strong>'), 'Result report summary incorrect');
    verifyResultUpdate(str_contains($message, 'Unchanged match 11003<br />'), 'Unchanged score notice lost');
    verifyResultUpdate(str_contains($message, 'Missing or invalid result for match ID: 1004') && str_contains($message, 'Missing or ambiguous target match for source ID: 1005'), 'Result warnings lost');
    foreach ($db->writes as $index => [$table, $row, $key]) {
        verifyResultUpdate($table === '#__sportsmanagement_match' && $key === 'id' && get_object_vars($row) === ['id' => 10001 + $index, 'team1_result' => '2.75', 'team2_result' => '0'], 'Result report limit changed score data');
    }
    $report = $service->update(10, ['project' => $project, 'match' => [$records[0]]]);
    verifyResultUpdate(substr_count($report['Update match data:'], 'Updated match ') === 1 && !str_contains($report['Update match data:'], 'Additional updated'), 'Result report state leaked');

    echo "XML result update regression: OK\n";
}
