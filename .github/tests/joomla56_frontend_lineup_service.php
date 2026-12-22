<?php
/**
 * Joomla 5/6 regression for the shared native frontend lineup write service.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\CMS {
    class Factory {
        public static function getDate() {
            return new class { public function toSql() { return '2026-12-22 12:00:00'; } };
        }
    }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType { public const INTEGER = 'int'; }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\MatchWriteService;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/src/Service/IndividualMatchRosterReadService.php';
    require_once $root . '/admin/src/Service/MatchWriteService.php';

    function verify(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    class Query {
        public string $table = '';
        public array $conditions = [];
        public array $joins = [];
        public array $bindings = [];
        public function select($fields) { return $this; }
        public function from($table) { $this->table = $table; return $this; }
        public function join($type, $sql) { $this->joins[] = $sql; return $this; }
        public function where($sql) { $this->conditions[] = $sql; return $this; }
        public function bind($key, $value, $type) { $this->bindings[$key] = $value; return $this; }
        public function delete($table) { $this->table = $table; return $this; }
    }

    class FixtureDatabase implements DatabaseInterface {
        public array $rows = [];
        public array $snapshot = [];
        public mixed $query;
        public bool $active = false;
        public bool $locked = false;
        public string $sport = 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD';
        public bool $failStaff = false;
        public int $failPlayer = 0;
        public int $commits = 0;
        public int $rollbacks = 0;
        public int $writes = 0;
        public int $nextId = 100;
        public function createQuery() { return new Query(); }
        public function quoteName($name, $alias = null) { return $name . ($alias === null ? '' : ' AS ' . $alias); }
        public function setQuery($query, ...$args) { $this->query = $query; return $this; }
        public function loadObject() {
            $q = $this->query;
            if ($q->bindings) {
                verify(str_contains(implode(' ', $q->joins), 'pt.project_id = r.project_id')
                    && in_array('r.project_id = :projectId', $q->conditions, true)
                    && in_array('pt.id = :teamId', $q->conditions, true), 'Unscoped billiards fixture');
                if ($q->bindings !== [':matchId' => 41, ':projectId' => 7, ':teamId' => 10]) { return null; }
                return (object) ['id' => 41, 'round_id' => 6, 'projectteam1_id' => 10, 'projectteam2_id' => 20,
                    'season_id' => 5, 'sport_name' => $this->sport];
            }
            verify(in_array('m.id = 41', $q->conditions, true)
                && in_array('pt.id = 10', $q->conditions, true), 'Unscoped regular lineup fixture');
            return (object) ['project_id' => 7, 'team_id' => 10];
        }
        public function loadResult() {
            verify($this->active && $this->query === 'SELECT id FROM #__sportsmanagement_match WHERE id = 41 AND round_id = 6 AND projectteam1_id = 10 AND projectteam2_id = 20 FOR UPDATE', 'Incorrect billiards fixture lock');
            $this->locked = true;
            return 41;
        }
        public function loadObjectList($key = '') {
            $q = $this->query;
            if (str_starts_with($q->table, '#__sportsmanagement_season_team_person_id AS')) {
                verify($this->locked && $q->bindings === [':projectId' => 7, ':projectTeamId' => 10, ':seasonId' => 5]
                    && in_array('tp.persontype = 1', $q->conditions, true), 'Unscoped registered players');
                return array_map(static fn ($id) => (object) ['id' => $id], [101, 102, 103, 104, 105]);
            }
            if (str_starts_with($q->table, '#__sportsmanagement_project_position AS')) {
                if ($q->bindings) {
                    verify($this->locked && $q->bindings === [':projectId' => 7], 'Unscoped role definitions');
                    return [
                        (object) ['id' => 31, 'name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_PLAYER'],
                        (object) ['id' => 32, 'name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_CAPTAIN'],
                        (object) ['id' => 33, 'name' => 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_RESERVE'],
                    ];
                }
                return in_array('pos.persontype = 1', $q->conditions, true)
                    ? [71 => (object) ['id' => 71, 'position_id' => 31]]
                    : [72 => (object) ['id' => 72, 'position_id' => 32]];
            }
            verify($this->locked && $q->bindings === [':matchId' => 41, ':teamId' => 10], 'Unscoped occupied lineup lookup');
            return array_values(array_map(static fn ($row) => (object) $row,
                array_filter($this->rows, static fn ($row) => $row['match_id'] === 41
                    && isset($row['teamplayer_id']) && $row['teamplayer_id'] < 200)));
        }
        public function loadColumn() {
            $q = $this->query;
            if (str_starts_with($q->table, '#__sportsmanagement_project_team AS')) {
                return in_array('sp.persontype = 1', $q->conditions, true) ? [101] : [301];
            }
            $player = str_starts_with($q->table, '#__sportsmanagement_match_player AS');
            $field = $player ? 'teamplayer_id' : 'team_staff_id';
            return array_keys(array_filter($this->rows, static fn ($row) => isset($row[$field]) && $row['match_id'] === 41));
        }
        public function execute() {
            verify($this->active, 'Lineup delete outside transaction');
            foreach ($this->query->conditions as $where) {
                if (preg_match('/^id IN \(([0-9,]+)\)$/D', $where, $values)) {
                    foreach (explode(',', $values[1]) as $id) { unset($this->rows[(int) $id]); }
                }
            }
            return true;
        }
        public function insertObject($table, $row) {
            verify($this->active && $row->match_id === 41 && $row->modified_by === 77, 'Wrong transaction, match or active client identity');
            if ($table === '#__sportsmanagement_match_staff' && $this->failStaff
                || ($row->teamplayer_id ?? 0) === $this->failPlayer && $this->failPlayer > 0) {
                return false;
            }
            ++$this->writes;
            $this->rows[$this->nextId++] = (array) $row;
            return true;
        }
        public function transactionStart() { $this->active = true; $this->snapshot = $this->rows; }
        public function transactionCommit() { ++$this->commits; $this->active = $this->locked = false; }
        public function transactionRollback() { ++$this->rollbacks; $this->rows = $this->snapshot; $this->active = $this->locked = false; }
    }

    // No administrator application resolver is defined in this site-only fixture.
    $app = new class implements CMSApplicationInterface {
        public function getIdentity() { return (object) ['id' => 77]; }
    };
    $db = new FixtureDatabase();
    $writer = new MatchWriteService($db, $app);
    $db->rows = [
        1 => ['match_id' => 41, 'teamplayer_id' => 101, 'project_position_id' => 31, 'trikot_number' => 1],
        2 => ['match_id' => 41, 'teamplayer_id' => 201, 'project_position_id' => 31, 'trikot_number' => 1],
    ];
    $context = ['id' => 41, 'project_id' => 7, 'team' => 10];
    $post = $context + ['roster' => [2 => 102], 'rosterc' => [103]];
    foreach ([
        array_replace($post, ['team' => 20]), array_replace($post, ['project_id' => 8]),
        array_replace($post, ['roster' => [6 => 102]]), array_replace($post, ['roster' => [2 => 201]]),
        array_replace($post, ['roster' => [1 => 104]]), array_replace($post, ['rosterc' => [102]]),
    ] as $invalid) {
        verify(!$writer->saveBillardRoster($invalid) && $db->writes === 0, 'Invalid billiards selection accepted.');
    }
    $db->sport = 'OTHER';
    verify(!$writer->saveBillardRoster($post), 'Other sport accepted billiards roster');
    $db->sport = 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD';
    $db->failPlayer = 103;
    $original = $db->rows;
    try {
        $writer->saveBillardRoster($post);
        throw new \LogicException('Failed second lineup insert accepted');
    } catch (\RuntimeException $error) {
        verify($error->getMessage() === 'Billiards lineup insertion failed.', 'Wrong rollback reason');
    }
    verify($db->rows === $original, 'Partial billiards lineup retained');
    $db->failPlayer = 0;
    verify($writer->saveBillardRoster($post) && count($db->rows) === 4, 'Valid lineup not saved');
    $after = $db->rows;
    verify($writer->saveBillardRoster($post) && $db->rows === $after
        && $db->rows[1] === $original[1] && $db->rows[2] === $original[2], 'Repeat changed existing or opposing lineup');

    // The regular frontend player and staff edit must be one transaction.
    $regular = new FixtureDatabase();
    $regular->rows = [
        1 => ['match_id' => 41, 'teamplayer_id' => 101],
        2 => ['match_id' => 41, 'team_staff_id' => 301],
    ];
    $before = $regular->rows;
    $lineup = new MatchWriteService($regular, $app);
    $form = $context + [
        'positions' => [71 => ['posid' => 31]], 'staffpositions' => [72 => ['posid' => 32]],
        'position71' => [101], 'staffposition72' => [301],
    ];
    $regular->failStaff = true;
    try {
        $lineup->saveLineup($form);
        throw new \LogicException('Staff write failure accepted');
    } catch (\RuntimeException $error) {
        verify($error->getMessage() === 'Lineup insert failed.', 'Wrong staff failure reason');
    }
    verify($regular->rollbacks === 1 && $regular->rows === $before, 'Staff failure did not roll back player writes');
    $regular->failStaff = false;
    verify($lineup->saveLineup($form) && $regular->commits === 1 && count($regular->rows) === 2, 'Atomic lineup save failed');
    echo "Native frontend lineup: active client audit, roster scope, idempotency and atomic rollback OK.\n";
}
