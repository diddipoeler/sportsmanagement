<?php
/**
 * Regression test for native Joomla 5/6 administrator individual-game writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType { public const INTEGER = 'int'; }
}
namespace Joomla\CMS\Language {
    class Text { public static function _($message) { return $message; } }
}
namespace Joomla\CMS {
    class Factory {
        public static object $primary;
        public static function getContainer() {
            return new class {
                public function get($name) { return Factory::$primary; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class LegacyModelDatabaseHelper {
        public static int $mode = 1;
        public static function selector(): int { return self::$mode; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminService as Writer;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchAdminRequestService as Request;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['IndividualMatchViewService', 'IndividualMatchRosterReadService', 'IndividualMatchAdminService',
        'IndividualMatchAdminRequestService'] as $name) {
        require_once $root . '/admin/src/Service/' . $name . '.php';
    }

    function verify(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    class Query {
        public string $table = '';
        public string $operation = 'select';
        public array $conditions = [];
        public array $joins = [];
        public array $bindings = [];
        public string $setting = '';
        public function select($columns) { return $this; }
        public function from($table) { $this->table = $table; return $this; }
        public function join($type, $join) { $this->joins[] = $join; return $this; }
        public function where($sql) { $this->conditions[] = $sql; return $this; }
        public function bind($key, $value, $type) { $this->bindings[$key] = $value; return $this; }
        public function order($order) { return $this; }
        public function update($table) { $this->table = $table; $this->operation = 'update'; return $this; }
        public function delete($table) { $this->table = $table; $this->operation = 'delete'; return $this; }
        public function set($value) { $this->setting = $value; return $this; }
    }

    class FixtureDatabase implements DatabaseInterface {
        public array $rows = [];
        public array $snapshot = [];
        public mixed $query;
        public int $writes = 0;
        public int $rollbacks = 0;
        public int $commits = 0;
        public int $nextId = 10;
        public bool $active = false;
        public bool $locked = false;
        public bool $failWrite = false;
        public function createQuery() { return new Query(); }
        public function quoteName($name, $alias = null) { return $name . ($alias === null ? '' : ' AS ' . $alias); }
        public function setQuery($query, ...$args) { $this->query = $query; return $this; }
        public function loadObject() {
            $q = $this->query;
            if (str_starts_with($q->table, '#__sportsmanagement_match AS ')) {
                verify(in_array('r.project_id = :projectId', $q->conditions, true)
                    && str_contains(implode(' ', $q->joins), 'pt2.project_id = r.project_id'), 'Missing project fixture scope');
                if ($q->bindings !== [':matchId' => 41, ':projectId' => 7]) { return null; }
                return (object) ['id' => 41, 'round_id' => 6, 'projectteam1_id' => 10,
                    'projectteam2_id' => 20, 'match_date' => '2026-12-22 12:00:00'];
            }
            return $q->bindings === [':projectId' => 7] ? (object) ['season_id' => 5] : null;
        }
        public function loadObjectList() {
            $q = $this->query;
            verify($this->locked && ($q->bindings[':seasonId'] ?? 0) === 5
                && in_array('tp.persontype = 1', $q->conditions, true), 'Roster was unscoped');
            $ids = match ($q->bindings[':projectTeamId']) { 10 => [101, 102], 20 => [201, 202], default => [] };
            return array_map(static fn ($id) => (object) ['season_team_person_id' => $id], $ids);
        }
        public function loadResult() {
            $q = $this->query;
            if (is_string($q)) {
                verify($this->active && $q === 'SELECT id FROM #__sportsmanagement_match WHERE id = 41 AND round_id = 6 AND projectteam1_id = 10 AND projectteam2_id = 20 FOR UPDATE', 'Incorrect parent lock');
                $this->locked = true;
                return 41;
            }
            verify($this->locked, 'Unserialised child query');
            if (isset($q->bindings[':parentMatchId'])) {
                return count($this->selectedRows());
            }
            verify($q->bindings[':matchId'] === 41 && $q->bindings[':roundId'] === 6
                && $q->bindings[':projectTeam1Id'] === 10 && $q->bindings[':projectTeam2Id'] === 20, 'Pair query not scoped');
            foreach ($this->rows as $id => $row) {
                if ($row['match_id'] === 41 && $row['teamplayer1_id'] === $q->bindings[':homePlayerId']
                    && $row['teamplayer2_id'] === $q->bindings[':awayPlayerId']) { return $id; }
            }
            return 0;
        }
        public function selectedRows(): array {
            $q = $this->query;
            verify($q->bindings[':parentMatchId'] === 41
                && in_array('match_id = :parentMatchId', $q->conditions, true), 'Child operation lost scope');
            $ids = [];
            foreach ($q->conditions as $where) {
                if (preg_match('/^id IN \(([0-9,]+)\)$/D', $where, $match)) {
                    $ids = array_map('intval', explode(',', $match[1]));
                }
            }
            return array_filter($this->rows, static fn ($row, $id) => $row['match_id'] === 41
                && in_array($id, $ids, true), ARRAY_FILTER_USE_BOTH);
        }
        public function execute() {
            verify($this->locked && $this->active, 'Mutation outside transaction');
            $q = $this->query;
            foreach (array_keys($this->selectedRows()) as $id) {
                ++$this->writes;
                if ($q->operation === 'delete') { unset($this->rows[$id]); }
                else { $this->rows[$id]['published'] = $q->setting === 'published = 1' ? 1 : 0; }
            }
            return true;
        }
        public function transactionStart() { $this->active = true; $this->snapshot = $this->rows; }
        public function transactionCommit() { ++$this->commits; $this->active = $this->locked = false; }
        public function transactionRollback() { ++$this->rollbacks; $this->rows = $this->snapshot; $this->active = $this->locked = false; }
        public function insertObject($table, $row) {
            verify($this->active && $this->locked && $table === '#__sportsmanagement_match_single', 'Insert outside fixture transaction');
            verify($row->round_id === 6 && $row->match_id === 41 && $row->projectteam1_id === 10
                && $row->projectteam2_id === 20, 'Forged IDs used for insert');
            if ($this->failWrite && $row->teamplayer1_id === 102 && $row->teamplayer2_id === 201) { return false; }
            ++$this->writes;
            $this->rows[$this->nextId++] = (array) $row;
            return true;
        }
    }

    $db = new FixtureDatabase();
    $writer = new Writer($db);
    $db->rows = [
        1 => ['match_id' => 41, 'teamplayer1_id' => 101, 'teamplayer2_id' => 201, 'published' => 1, 'team1_result' => 9],
        2 => ['match_id' => 42, 'teamplayer1_id' => 101, 'teamplayer2_id' => 202, 'published' => 1],
    ];
    $context = ['project_id' => '07', 'match_id' => '041', 'round_id' => 999,
        'projectteam1_id' => 999, 'projectteam2_id' => 999, 'cfg_which_database' => '1'];
    $badContext = array_replace($context, ['project_id' => '8']);
    $pair = $context + ['teamplayer1_id' => 102, 'teamplayer2_id' => 202, 'match_date' => 'FORGED'];
    verify(!$writer->addMatch(array_replace($pair, $badContext))
        && !$writer->addMatch(array_replace($pair, ['teamplayer1_id' => 201]))
        && !$writer->addMatch(array_replace($pair, ['teamplayer1_id' => ['102']]))
        && $db->writes === 0, 'Foreign fixture or player accepted');
    verify($writer->addMatch($pair) && $writer->addMatch($pair) && $db->writes === 1
        && $db->rows[10]['match_date'] === '2026-12-22 12:00:00', 'Matrix creation was not idempotent or used forged date');

    $batch = $context + ['teamplayer1_id' => [101, 102], 'teamplayer2_id' => [202, 201], 'match_type' => ['SINGLE', 'DOUBLE']];
    verify($writer->generateSingles(array_replace($batch, ['teamplayer2_id' => [202, 999]]), 77, 'now') === [0, 2]
        && $db->writes === 1, 'Invalid pairing card partially inserted');
    try {
        $writer->generateSingles(array_replace($batch, ['teamplayer2_id' => [202]]), 77, 'now');
        throw new \LogicException('Unaligned arrays accepted');
    } catch (\InvalidArgumentException $expected) {}
    $db->failWrite = true;
    try {
        $writer->generateSingles($batch, 77, 'now');
        throw new \LogicException('Driver failure was not reported');
    } catch (\RuntimeException $expected) {}
    verify($db->rollbacks === 1 && count($db->rows) === 3, 'Partial card not rolled back');
    $db->failWrite = false;
    verify($writer->generateSingles($batch, 77, 'now') === [2, 0]
        && $writer->generateSingles($batch, 77, 'now') === [0, 0] && count($db->rows) === 5, 'Pair batch not idempotent');

    verify(!$writer->setPublished([1, 2], 0, $context) && !$writer->deleteSingles([1, 2], $context)
        && !$writer->deleteSingles([1], $badContext) && !$writer->deleteSingles([1])
        && $db->rows[1]['published'] === 1 && isset($db->rows[2]), 'Foreign selection mutated records');
    verify($writer->setPublished([1, 10], 0, $context) && $db->rows[1]['published'] === 0
        && $db->rows[2]['published'] === 1 && $db->rows[1]['team1_result'] === 9, 'Publication did not preserve result or scope');
    verify($writer->setPublished([10], 1, $context) && $writer->deleteSingles([10], $context)
        && !isset($db->rows[10]) && isset($db->rows[1], $db->rows[2]), 'Scoped unpublish/publish/delete failed');

    $app = new class($context) {
        public object $post;
        public string $method = 'POST';
        public function __construct($data) {
            $this->post = new class($data) {
                public function __construct(public array $data) {}
                public function getArray() { return $this->data; }
            };
        }
        public function getInput() { return $this; }
        public function getMethod() { return $this->method; }
        public function getUserState($key, $default) { return $default; }
    };
    $normalised = Request::read($app);
    verify($normalised['project_id'] === 7 && $normalised['match_id'] === 41
        && str_ends_with(Request::editorUrl($normalised), 'pid=7&id=41&cfg_which_database=1'), 'Invalid canonical context');
    foreach ([['project_id' => ['7']], ['match_id' => '41oops'], ['cfg_which_database' => '0']] as $bad) {
        $app->post->data = array_replace($context, $bad);
        try {
            Request::read($app);
            throw new \LogicException('Malformed or conflicting context accepted');
        } catch (\InvalidArgumentException $expected) {}
    }
    $app->method = 'GET';
    try {
        Request::read($app);
        throw new \LogicException('GET mutation accepted');
    } catch (\RuntimeException $expected) { verify($expected->getCode() === 403, 'Wrong HTTP status'); }
    Factory::$primary = new FixtureDatabase();
    verify(Request::requireSelectedDatabase($db) === $db, 'Selected connection changed');
    try {
        Request::requireSelectedDatabase(Factory::$primary);
        throw new \LogicException('External request fell back to primary database');
    } catch (\RuntimeException $expected) { verify($expected->getCode() === 403, 'Wrong fallback rejection'); }

    $view = file_get_contents($root . '/admin/tmpl/jlextindividualsportes/default_generate.php');
    verify(str_contains($view, 'registerAndUseScript') && str_contains($view, 'if (!$home || !$away'), 'Generator layout lacks assets or pairing guard');
    echo "Administrator individual-game mutation: fixture, roster, repeat, rollback, bulk scope and request context OK.\n";
}
