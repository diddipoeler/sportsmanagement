<?php
/**
 * Test the native match-list save with an isolated SQLite database.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS {
    final class Factory {
        /** Provide a deterministic Joomla date result for timestamp conversion. */
        public static function getDate($timestamp): \DateTimeImmutable {
            return new \DateTimeImmutable('@' . $timestamp);
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\MatchShortSaveService;
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach ([
        'admin/src/Helper/SportsManagementDateHelper.php',
        'admin/src/Service/MatchShortForm.php',
        'admin/src/Service/MatchWriteService.php',
        'admin/src/Service/IndividualMatchSetupService.php',
        'admin/src/Service/MatchShortSaveService.php',
    ] as $file) {
        require $root . '/' . $file;
    }

    /** Minimal Joomla query-builder surface backed by executable SQL. */
    final class ShortQuery {
        private string $head = '';
        private array $joins = [], $where = [], $sets = [];
        private string $from = '', $order = '', $group = '';

        /** Set the selected fields. */
        public function select($fields): self {
            $this->head = 'SELECT ' . (is_array($fields) ? implode(', ', $fields) : $fields);
            return $this;
        }
        /** Specify the source table and its alias. */
        public function from($table): self { $this->from = ' FROM ' . $table; return $this; }
        /** Add a join with a supplied comparison expression. */
        public function join($type, $condition): self { $this->joins[] = ' ' . $type . ' JOIN ' . $condition; return $this; }
        /** Append a filter combined with preceding filters. */
        public function where($condition): self { $this->where[] = $condition; return $this; }
        /** Set the result ordering for deterministic lookups. */
        public function order($order): self { $this->order = ' ORDER BY ' . $order; return $this; }
        /** Apply grouping to a selected projection. */
        public function group($group): self { $this->group = ' GROUP BY ' . $group; return $this; }
        /** Start an update statement for the supplied table. */
        public function update($table): self { $this->head = 'UPDATE ' . $table; return $this; }
        /** Start a deletion statement for the supplied table. */
        public function delete($table): self { $this->head = 'DELETE FROM ' . $table; return $this; }
        /** Append one update assignment expression. */
        public function set($assignment): self { $this->sets[] = $assignment; return $this; }
        /** Render Joomla-style SQL with the fixture connection. */
        public function __toString(): string {
            return $this->head . $this->from . implode('', $this->joins)
                . ($this->sets ? ' SET ' . implode(', ', $this->sets) : '')
                . ($this->where ? ' WHERE ' . implode(' AND ', $this->where) : '')
                . $this->group . $this->order;
        }
    }

    /** Execute all production queries against real relational test tables. */
    final class ShortDb implements \Joomla\Database\DatabaseInterface {
        public \PDO $pdo;
        private string $sql = '';
        /** Initialise the isolated database connection. */
        public function __construct() {
            $this->pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        }
        /** Create the query builder used by native services. */
        public function createQuery(): ShortQuery { return new ShortQuery(); }
        /** Quote trusted identifiers and substitute the Joomla table prefix. */
        public function quoteName($name, $alias = null): string {
            $name = str_replace('#__', '', $name);
            return implode('.', array_map(static fn ($n) => '"' . $n . '"', explode('.', $name)))
                . ($alias !== null ? ' AS "' . $alias . '"' : '');
        }
        /** Quote a database string value for a test query. */
        public function quote($value): string { return $this->pdo->quote($value); }
        /** Store the query and optional row limit for execution. */
        public function setQuery($query, $offset = 0, $limit = 0): self {
            $this->sql = (string) $query . ($limit ? ' LIMIT ' . $limit . ' OFFSET ' . $offset : '');
            return $this;
        }
        /** Read the first field of the first matching row. */
        public function loadResult(): mixed { return $this->pdo->query($this->sql)->fetchColumn(); }
        /** Read the first matching database record. */
        public function loadObject(): mixed { return $this->pdo->query($this->sql)->fetch(\PDO::FETCH_OBJ); }
        /** Read all matching records indexed by an optional property. */
        public function loadObjectList($key = ''): array {
            $rows = $this->pdo->query($this->sql)->fetchAll(\PDO::FETCH_OBJ);
            if ($key === '') { return $rows; }
            $result = [];
            foreach ($rows as $row) { $result[$row->$key] = $row; }
            return $result;
        }
        /** Read the first column of every matching row. */
        public function loadColumn(): array { return $this->pdo->query($this->sql)->fetchAll(\PDO::FETCH_COLUMN); }
        /** Execute the active mutating SQL statement. */
        public function execute(): bool { $this->pdo->exec($this->sql); return true; }
        /** Store a new record with bound field values. */
        public function insertObject($table, $row): bool {
            $values = get_object_vars($row);
            $sql = 'INSERT INTO ' . $this->quoteName($table) . ' (' . implode(',', array_keys($values)) . ') VALUES ('
                . implode(',', array_fill(0, count($values), '?')) . ')';
            return $this->pdo->prepare($sql)->execute(array_values($values));
        }
        /** Update an existing record with bound field values and its primary key. */
        public function updateObject($table, &$row, $key, $nulls = false): bool {
            $values = get_object_vars($row);
            $id = $values[$key];
            unset($values[$key]);
            $fields = array_map(static fn ($field) => $field . ' = ?', array_keys($values));
            return $this->pdo->prepare('UPDATE ' . $this->quoteName($table) . ' SET '
                . implode(', ', $fields) . ' WHERE ' . $key . ' = ?')->execute([...array_values($values), $id]);
        }
        /** Start the one outer match-list transaction. */
        public function transactionStart(): void { $this->pdo->beginTransaction(); }
        /** Commit all successfully saved fixture operations. */
        public function transactionCommit(): void { $this->pdo->commit(); }
        /** Roll back the complete operation after an exception. */
        public function transactionRollback(): void { $this->pdo->rollBack(); }
    }

    /** Throw an informative assertion failure irrespective of PHP assert settings. */
    function shortCheck(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $db = new ShortDb();
    $db->pdo->exec(<<<'SQL'
CREATE TABLE sportsmanagement_sports_type (id INTEGER PRIMARY KEY, name TEXT);
INSERT INTO sportsmanagement_sports_type VALUES (1,'Football'),(2,'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION');
CREATE TABLE sportsmanagement_project (id INTEGER PRIMARY KEY, sports_type_id INT, season_id INT, use_legs INT,
  teams_as_referees INT, fav_team INT, fav_team_send_mail INT, single_matches INT);
INSERT INTO sportsmanagement_project VALUES (1,1,1,0,1,10,1,0),(2,2,1,0,0,0,0,2);
CREATE TABLE sportsmanagement_round (id INTEGER PRIMARY KEY, project_id INT, roundcode INT, tournement INT);
INSERT INTO sportsmanagement_round VALUES (1,1,1,1),(2,1,2,1),(3,2,1,0);
CREATE TABLE sportsmanagement_season_team_id (id INTEGER PRIMARY KEY, team_id INT, season_id INT);
INSERT INTO sportsmanagement_season_team_id VALUES (1,10,1),(2,20,1),(3,30,1);
CREATE TABLE sportsmanagement_project_team (id INTEGER PRIMARY KEY, team_id INT, project_id INT);
INSERT INTO sportsmanagement_project_team VALUES (1,1,1),(2,2,1),(3,3,2);
CREATE TABLE sportsmanagement_match (id INTEGER PRIMARY KEY, round_id INT, projectteam1_id INT, projectteam2_id INT,
  match_date TEXT, match_timestamp INT, match_number TEXT, team1_result REAL, team2_result REAL,
  team1_result_ot REAL, team2_result_ot REAL, team1_result_so REAL, team2_result_so REAL,
  team1_result_split TEXT, team2_result_split TEXT, team_won INT DEFAULT 0, team_lost INT DEFAULT 0, next_match_id INT DEFAULT 0);
INSERT INTO sportsmanagement_match (id,round_id,projectteam1_id,projectteam2_id,match_date,match_number)
 VALUES (11,1,1,2,'2026-12-01 10:00:00','A'),(12,2,1,2,'2026-12-02 10:00:00','B'),
 (13,3,3,0,'2026-12-03 10:00:00','C');
CREATE TABLE sportsmanagement_position (id INTEGER PRIMARY KEY, persontype INT, name TEXT, ordering INT);
INSERT INTO sportsmanagement_position VALUES (1,3,'Referee',1);
CREATE TABLE sportsmanagement_project_position (id INTEGER PRIMARY KEY, project_id INT, position_id INT);
INSERT INTO sportsmanagement_project_position VALUES (7,1,1);
CREATE TABLE sportsmanagement_match_referee (id INTEGER PRIMARY KEY AUTOINCREMENT, match_id INT,
 project_referee_id INT, project_position_id INT, ordering INT);
CREATE TABLE sportsmanagement_person (id INTEGER PRIMARY KEY, published INT);
INSERT INTO sportsmanagement_person VALUES (31,1),(32,1),(33,1);
CREATE TABLE sportsmanagement_season_team_person_id (id INTEGER PRIMARY KEY, person_id INT, team_id INT, season_id INT, persontype INT);
INSERT INTO sportsmanagement_season_team_person_id VALUES (81,31,30,1,1),(82,32,30,1,1),(83,33,30,1,1);
CREATE TABLE sportsmanagement_person_project_position (person_id INT, persontype INT, project_id INT, project_position_id INT);
INSERT INTO sportsmanagement_person_project_position VALUES (31,1,2,8),(32,1,2,8),(33,1,2,8);
CREATE TABLE sportsmanagement_match_player (id INTEGER PRIMARY KEY AUTOINCREMENT, match_id INT, teamplayer_id INT, project_position_id INT);
CREATE TABLE sportsmanagement_match_single (id INTEGER PRIMARY KEY AUTOINCREMENT, round_id INT, projectteam1_id INT,
 projectteam2_id INT, match_id INT, match_type TEXT, published INT, teamplayer1_id INT, teamplayer2_id INT,
 summary TEXT, preview TEXT);
SQL);
    $service = new MatchShortSaveService($db);
    $post = ['cid' => ['12'], 'project_id' => '1', 'match_date12' => '21-12-2026', 'match_time12' => '12:30',
        'team1_result12' => '0', 'team2_result12' => '2', 'referee_id12' => '1'];
    $work = $service->save($post);
    $row = $db->pdo->query('SELECT * FROM sportsmanagement_match WHERE id=12')->fetch(\PDO::FETCH_OBJ);
    shortCheck($row->match_date === '2026-12-21 12:30:00' && (int) $row->team1_result === 0
        && (int) $row->team_won === 2 && (int) $row->team_lost === 1 && $row->match_number === 'B',
        'Fixture date, zero score, tournament winner or omitted values not preserved.');
    shortCheck((int) $db->pdo->query('SELECT next_match_id FROM sportsmanagement_match WHERE id=11')->fetchColumn() === 12,
        'Previous tournament fixture was not linked.');
    shortCheck(count($work['dates']) === 1 && !$work['referees'],
        'Date notification missing or team referee misidentified as a person.');
    shortCheck((int) $db->pdo->query('SELECT project_referee_id FROM sportsmanagement_match_referee WHERE match_id=12')->fetchColumn() === 1,
        'Team referee assignment not persisted.');

    foreach ([['cid' => [12, 13]], ['projectteam2_id12' => '3'], ['round_id12' => '3'],
        ['match_date12' => '31-02-2026'], ['team1_result12' => ['bad']], ['cid' => ['12junk']]] as $bad) {
        try {
            $service->save(array_replace($post, $bad, ['match_number12' => 'Invalid write']));
            throw new \LogicException('Invalid cross-project or malformed input accepted.');
        } catch (\InvalidArgumentException $expected) {
        }
        shortCheck($db->pdo->query('SELECT match_number FROM sportsmanagement_match WHERE id=12')->fetchColumn() === 'B',
            'Rejected input changed persisted match data.');
    }
    $db->pdo->exec("CREATE TRIGGER stop_match_update BEFORE UPDATE ON sportsmanagement_match WHEN NEW.id=12
        BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
    try {
        $service->save(['cid' => [11,12], 'project_id' => 1, 'match_number11' => 'changed', 'match_number12' => 'fail']);
        throw new \LogicException('Database failure was not propagated.');
    } catch (\PDOException $expected) {
    }
    shortCheck($db->pdo->query('SELECT match_number FROM sportsmanagement_match WHERE id=11')->fetchColumn() === 'A',
        'Failure in second fixture did not roll back first fixture.');
    $db->pdo->exec('DROP TRIGGER stop_match_update');

    $rifle = ['cid' => [13], 'project_id' => 2];
    $service->save($rifle);
    $service->save($rifle);
    shortCheck((int) $db->pdo->query('SELECT COUNT(*) FROM sportsmanagement_match_player WHERE match_id=13')->fetchColumn() === 3,
        'Rifle roster duplicate or missing player.');
    shortCheck($db->pdo->query('SELECT teamplayer1_id FROM sportsmanagement_match_single WHERE match_id=13 ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN) === [81,82],
        'Rifle setup overwrote an assigned shooter or exceeded available slots.');

    echo "Native short match updates, project scope, tournament links, referee selection, rollback and rifle setup: OK\n";
}
