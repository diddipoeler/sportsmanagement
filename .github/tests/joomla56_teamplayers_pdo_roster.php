<?php
/**
 * Exercise native roster, assignment and fixture list/count SQL with real MySQL PDO.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    final class ParameterType { public const INTEGER = 1, STRING = 2; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class ProjectRelationService {
        public function __construct(object $database) {}
        public function getProject(int $id): ?object { return $id > 0 ? (object) ['id' => $id] : null; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    /** Isolate the Joomla list model transport while exercising its real query builder. */
    class SportsManagementListModel {
        public array $state = [];
        public object $database;
        public object $app;
        protected function administratorApplication(): object { return $this->app; }
        public function getState($key = null, $default = null) { return $this->state[$key] ?? $default; }
        public function getDatabase(): object { return $this->database; }
        protected function getStoreId($id = '') { return hash('sha256', $id); }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamplayersModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\PlayersModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectteamsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\MatchesModel;

    define('_JEXEC', 1);
    foreach (['TeamplayersModel', 'PlayersModel', 'TeamsModel', 'ProjectteamsModel', 'MatchesModel'] as $name) {
        require dirname(__DIR__, 2) . '/admin/src/Model/' . $name . '.php';
    }

    /** Fluent query fixture preserving Joomla's SQL list/count transformations. */
    final class RosterQueryFixture {
        private array $columns = [], $joins = [], $where = [], $order = [];
        private string $table = '';
        public array $params = [];
        public function __construct(private bool $allowBindings = false) {}
        public function select(array|string $columns): self { array_push($this->columns, ...(array) $columns); return $this; }
        public function from(string $table): self { $this->table = $table; return $this; }
        public function join(string $type, string $join): self { $this->joins[] = $type . ' JOIN ' . $join; return $this; }
        public function where(string $clause): self { $this->where[] = $clause; return $this; }
        public function order(string $order): self { $this->order[] = $order; return $this; }
        public function bind(string $key, mixed $value, int $type): self {
            if (!$this->allowBindings) {
                throw new \RuntimeException('Unexpected binding in paginated roster query.');
            }
            $this->params[$key] = $value;
            return $this;
        }
        public function clear(string $part): self {
            if ($part === 'select') { $this->columns = []; }
            elseif ($part === 'order') { $this->order = []; }
            return $this;
        }
        public function __toString(): string {
            return 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->table
                . ' ' . implode(' ', $this->joins) . ($this->where ? ' WHERE ' . implode(' AND ', $this->where) : '')
                . ($this->order ? ' ORDER BY ' . implode(', ', $this->order) : '');
        }
    }

    /** Use PDO itself for quoting and executing all generated SQL. */
    final class RosterDatabaseFixture {
        public function __construct(private \PDO $pdo, private string $prefix, private bool $allowBindings = false) {}
        public function createQuery(): RosterQueryFixture { return new RosterQueryFixture($this->allowBindings); }
        public function quoteName(string $name, ?string $alias = null): string {
            $name = str_replace('#__', $this->prefix, $name);
            $result = implode('.', array_map(static fn ($part) => "\x60" . str_replace("\x60", "\x60\x60", $part) . "\x60", explode('.', $name)));
            return $result . ($alias === null ? '' : ' AS ' . $this->quoteName($alias));
        }
        public function quote(string $value): string { return $this->pdo->quote($value); }
        public function execute(RosterQueryFixture $query, string $suffix = ''): \PDOStatement {
            $stmt = $this->pdo->prepare((string) $query . $suffix);
            foreach ($query->params as $key => $value) {
                $stmt->bindValue($key, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
            }
            $stmt->execute();
            return $stmt;
        }
    }

    /** Report a failed regression independently of PHP assertion configuration. */
    function expectRoster(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $pdo = new \PDO(
        getenv('ROSTER_TEST_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=roster;charset=utf8mb4',
        getenv('ROSTER_TEST_USER') ?: 'roster',
        getenv('ROSTER_TEST_PASSWORD') ?: 'roster-test',
        [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_EMULATE_PREPARES => false]
    );
    // Random table names avoid collisions, including MySQL's limitation on
    // opening the same temporary table twice in one SELECT. Clean up on exit.
    $prefix = 'jsm_roster_' . bin2hex(random_bytes(5)) . '_';
    $tables = ['sportsmanagement_season_team_person_id', 'sportsmanagement_person',
        'sportsmanagement_person_project_position', 'users', 'sportsmanagement_agegroup',
        'sportsmanagement_sports_type', 'sportsmanagement_club', 'sportsmanagement_team',
        'sportsmanagement_season_person_id', 'sportsmanagement_project_referee',
        'sportsmanagement_season_team_id', 'sportsmanagement_match', 'sportsmanagement_round',
        'sportsmanagement_project_team', 'sportsmanagement_division'];
    register_shutdown_function(static function () use ($pdo, $prefix, $tables): void {
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $prefix . $table);
        }
    });
    $sql = static fn (string $statement): string => str_replace('#__', $prefix, $statement);
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_season_team_person_id (
        id INT, person_id INT, team_id INT, season_id INT, persontype INT,
        project_position_id INT, jerseynumber INT, market_value INT, market_text VARCHAR(100),
        tt_startpoints INT, picture VARCHAR(100), published INT, checked_out INT, checked_out_time VARCHAR(30)
    )'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_person (
        id INT, firstname VARCHAR(100), lastname VARCHAR(100), nickname VARCHAR(100),
        picture VARCHAR(100), country VARCHAR(10), injury INT, suspension INT, away INT,
        position_id INT, published INT, agegroup_id INT, checked_out INT,
        info VARCHAR(100), knvbnr VARCHAR(100), sports_type_id INT
    )'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_person_project_position (
        person_id INT, project_id INT, persontype INT, project_position_id INT, published INT
    )'));
    $pdo->exec($sql('CREATE TABLE #__users (id INT, name VARCHAR(100))'));

    $insert = $pdo->prepare($sql('INSERT INTO #__sportsmanagement_person (id, firstname, lastname, nickname, published)
        VALUES (?, ?, ?, ?, ?)'));
    foreach ([
        [1, 'Anna', "O'Neil", 'A%_!', 1],
        [2, 'Ben', 'Other', ':searchLastname', 1],
        [3, 'Coach', 'Trainer', '', 1],
        [4, 'Foreign', 'Elsewhere', '', 1],
        [5, 'Hidden', 'Inactive', '', 0],
    ] as $person) {
        $insert->execute($person);
    }
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_season_team_person_id
        (id, person_id, team_id, season_id, persontype, published, checked_out) VALUES
        (11,1,20,30,1,1,0), (12,2,20,30,1,0,0), (13,3,20,30,2,1,0),
        (14,4,99,30,1,1,0), (15,4,20,99,1,1,0), (16,5,20,30,1,1,0)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_person_project_position VALUES
        (1,7,1,5,1), (1,7,1,8,0), (1,8,1,99,1), (1,7,2,77,1)'));

    $model = (new \ReflectionClass(TeamplayersModel::class))->newInstanceWithoutConstructor();
    $model->database = new RosterDatabaseFixture($pdo, $prefix);
    $model->state = [
        'filter.pid' => 7, 'filter.project_team_id' => 10, 'filter.team_id' => 20,
        'filter.season_id' => 30, 'filter.persontype' => 1,
        'filter.search' => '', 'filter.state' => '',
        'list.ordering' => 'tp.id', 'list.direction' => 'ASC',
    ];
    $getQuery = new \ReflectionMethod($model, 'getListQuery');
    $getStore = new \ReflectionMethod($model, 'getStoreId');

    // Count the cloned query exactly as the Joomla list model does, with native PDO.
    $check = static function (array $expected, string $message) use ($model, $getQuery): array {
        $query = $getQuery->invoke($model);
        $rows = $model->database->execute($query)->fetchAll(\PDO::FETCH_ASSOC);
        $countQuery = clone $query;
        $countQuery->clear('select')->clear('order')->clear('limit')->clear('offset')->select('COUNT(*)');
        $count = (int) $model->database->execute($countQuery)->fetchColumn();
        expectRoster(array_map('intval', array_column($rows, 'id')) === $expected && $count === count($expected), $message);
        return $rows;
    };

    $rows = $check([11, 12], 'Wrong roster scope or total count.');
    expectRoster((int) $rows[0]['project_position_id'] === 5 && (int) $rows[0]['project_published'] === 1
        && (int) $rows[1]['project_published'] === 1, 'Project-position selection or default publication changed.');
    $query = $getQuery->invoke($model);
    expectRoster((int) $model->database->execute($query, ' LIMIT 1 OFFSET 1')->fetchColumn() === 12, 'Pagination changed.');
    $initialStore = $getStore->invoke($model);
    foreach (["O'Neil", 'A%_!', ':searchLastname', "x' OR 1=1 -- "] as $i => $search) {
        $model->state['filter.search'] = $search;
        $check([ [11], [11], [12], [] ][$i], 'Search quoting, wildcards or PDO count failed: ' . $i);
        expectRoster($getStore->invoke($model) !== $initialStore, 'Search-specific cache key was not changed.');
    }
    $model->state['filter.search'] = '';
    $model->state['filter.state'] = '0';
    $check([12], 'Unpublished filter changed.');
    $model->state['filter.state'] = '';
    $model->state['filter.persontype'] = 2;
    $check([13], 'Staff list must be separate from players.');
    $model->state['filter.persontype'] = 1;
    $model->state['filter.pid'] = 8;
    $rows = $check([11, 12], 'Alternate project roster failed.');
    expectRoster((int) $rows[0]['project_position_id'] === 99 && $getStore->invoke($model) !== $initialStore, 'Project metadata or cache leaked across projects.');
    $model->state['filter.pid'] = 0;
    $check([], 'An absent project must not return roster rows.');
    echo "Teamplayers native MySQL PDO roster, filters, pagination and totals passed.\n";

    // Person/club/season selectors use the same MariaDB connection and native PDO.
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_agegroup (id INT, name VARCHAR(100))'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_sports_type (id INT, name VARCHAR(100))'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_club (id INT, name VARCHAR(100), country VARCHAR(10))'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_team (id INT, name VARCHAR(100), club_id INT,
        sports_type_id INT, agegroup_id INT, checked_out INT, published INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_season_person_id
        (id INT, person_id INT, season_id INT, club_id INT, persontype INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_project_referee (person_id INT, project_id INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_season_team_id (team_id INT, season_id INT)'));
    $pdo->exec($sql("INSERT INTO #__sportsmanagement_club VALUES (1,'Club one','DE'),(2,'Club two','DE')"));
    $pdo->exec($sql("INSERT INTO #__sportsmanagement_team (id,name,club_id) VALUES (20,'A',1),(21,'B',1),(99,'C',2)"));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_season_person_id VALUES
        (1,1,30,1,1),(2,2,30,1,1),(3,3,30,1,2),(4,3,30,1,2),
        (5,4,30,1,1),(6,4,30,2,3),(7,NULL,30,1,1)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_project_referee VALUES (6,7)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_season_team_person_id (id,person_id,team_id,season_id,persontype) VALUES (17,NULL,20,30,1)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_season_team_id VALUES (20,30),(NULL,30)'));

    $app = new class {
        public array $input = ['whichview' => 'teamplayers', 'layout' => 'assignpersons',
            'team_id' => 20, 'season_id' => 30, 'persontype' => 1, 'pid' => 7];
        public function getInput(): object { return $this; }
        public function getCmd(string $key, string $default = ''): string { return (string) ($this->input[$key] ?? $default); }
        public function getBool(string $key): bool { return (bool) ($this->input[$key] ?? false); }
        public function getInt(string $key, int $default = 0): int { return (int) ($this->input[$key] ?? $default); }
        public function getUserState(string $key, mixed $default): mixed { return $default; }
    };
    $database = new RosterDatabaseFixture($pdo, $prefix, true);

    /** Execute each list and its rewritten COUNT query, requiring unique result IDs. */
    function checkAssignmentList(object $model, array $expected): void {
        $query = (new \ReflectionMethod($model, 'getListQuery'))->invoke($model);
        $rows = $model->database->execute($query)->fetchAll(\PDO::FETCH_ASSOC);
        $ids = array_map('intval', array_column($rows, 'id'));
        sort($ids);
        $count = clone $query;
        $count->clear('select')->clear('order')->clear('limit')->clear('offset')->select('COUNT(*)');
        expectRoster($ids === $expected && (int) $model->database->execute($count)->fetchColumn() === count($expected),
            'Assignment scope, unique rows or count failed: ' . get_class($model));
    }

    $players = (new \ReflectionClass(PlayersModel::class))->newInstanceWithoutConstructor();
    $players->app = $app;
    $players->database = $database;
    $players->state = ['filter.state' => '1', 'list.ordering' => 'pl.id'];
    $store = new \ReflectionMethod($players, 'getStoreId');
    $firstKey = $store->invoke($players);
    checkAssignmentList($players, [3, 4]);
    $app->input['layout'] = 'assignpersonsclub_4';
    checkAssignmentList($players, [3, 4]);
    expectRoster($store->invoke($players) !== $firstKey, 'Club assignment reused the season list cache.');
    $app->input['persontype'] = 3;
    checkAssignmentList($players, [1, 2, 3]);
    $app->input['pid'] = 8;
    checkAssignmentList($players, [1, 2, 3, 4]);
    $players->state['filter.search'] = "O'Neil";
    checkAssignmentList($players, [1]);
    expectRoster($store->invoke($players) !== $firstKey, 'Person search/project change reused the old cache.');

    $teams = (new \ReflectionClass(TeamsModel::class))->newInstanceWithoutConstructor();
    $teams->database = $database;
    $teams->state = ['layout' => 'assignteams', 'season.id' => 30];
    checkAssignmentList($teams, [21, 99]);
    $teams->state['filter.club_id'] = 1;
    checkAssignmentList($teams, [21]);

    $projectteams = (new \ReflectionClass(ProjectteamsModel::class))->newInstanceWithoutConstructor();
    $projectteams->database = $database;
    $projectteams->state = ['filter.pid' => 7];
    $projectStore = new \ReflectionMethod($projectteams, 'getStoreId');
    $firstProjectKey = $projectStore->invoke($projectteams);
    expectRoster($projectteams->getProjectContext()->id === 7, 'Initial project context missing.');
    $projectteams->state['filter.pid'] = 8;
    expectRoster($projectteams->getProjectContext()->id === 8 && $projectStore->invoke($projectteams) !== $firstProjectKey,
        'Project team context or list cache was reused across projects.');
    $newProjectKey = $projectStore->invoke($projectteams);
    $projectteams->state['filter.search_division'] = 5;
    expectRoster($projectStore->invoke($projectteams) !== $newProjectKey, 'Division filter reused old project team totals.');
    echo "Native PDO person and team assignments, uniqueness, NULL safety, counts and project caches passed.\n";

    // Two projects, two rounds in the selected project, and all presence combinations.
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_round (id INT, project_id INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_division (id INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_project_team (id INT, division_id INT)'));
    $pdo->exec($sql('CREATE TABLE #__sportsmanagement_match
        (id INT, round_id INT, match_number VARCHAR(50), match_date DATETIME NULL,
         projectteam1_id INT, projectteam2_id INT, checked_out INT, published INT,
         notes VARCHAR(100), matchcode VARCHAR(100), ordering INT)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_round VALUES (101,7),(102,7),(201,8)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_division VALUES (1),(2)'));
    $pdo->exec($sql('INSERT INTO #__sportsmanagement_project_team VALUES (51,1),(52,1),(53,2),(54,2),(81,2),(82,2)'));
    // Insert a historical zero date in a permissive session, then query with strict date checks.
    $oldSqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES'");
    $pdo->exec($sql("INSERT INTO #__sportsmanagement_match
        (id,round_id,match_number,match_date,projectteam1_id,projectteam2_id,published) VALUES
        (1,101,'A','2026-01-01 10:00:00',51,52,1),
        (2,101,'',NULL,51,52,1),
        (3,102,'0','2026-01-08 10:00:00',51,53,1),
        (4,102,'  ','0000-00-00 00:00:00',53,54,1),
        (5,102,NULL,'2026-01-08 10:00:00',53,54,0),
        (6,102,'B',NULL,53,54,1),
        (7,201,'A','2026-01-01 10:00:00',81,82,1),
        (8,201,'',NULL,81,82,1)"));
    $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");

    $matches = (new \ReflectionClass(MatchesModel::class))->newInstanceWithoutConstructor();
    $matches->database = $database;
    $matches->state = ['context.project_id' => 7, 'context.round_id' => 101,
        'list.ordering' => 'mc.id', 'list.direction' => 'ASC'];
    $fixtureQuery = new \ReflectionMethod($matches, 'getListQuery');
    $fixtureStore = new \ReflectionMethod($matches, 'getStoreId');
    $baseKey = $fixtureStore->invoke($matches);

    checkAssignmentList($matches, [1, 2]);
    $matches->state['filter.match_date_presence'] = 'filled';
    checkAssignmentList($matches, [1, 3, 5]);
    expectRoster($fixtureStore->invoke($matches) !== $baseKey, 'Filled-date filter reused round-only cache.');
    $filledKey = $fixtureStore->invoke($matches);
    $query = $fixtureQuery->invoke($matches);
    expectRoster(!array_key_exists(':roundId', $query->params), 'Project-wide date filter retained the round binding.');
    expectRoster((int) $database->execute($query, ' LIMIT 1 OFFSET 1')->fetchColumn() === 3,
        'Project-wide date pagination omitted another round.');
    $matches->state['filter.match_date_presence'] = 'empty';
    checkAssignmentList($matches, [2, 4, 6]);
    expectRoster($fixtureStore->invoke($matches) !== $filledKey, 'Empty-date filter reused filled-date results.');
    $matches->state['filter.match_number_presence'] = 'filled';
    checkAssignmentList($matches, [6]);
    $matches->state['filter.match_date_presence'] = 'filled';
    $matches->state['filter.match_number_presence'] = 'empty';
    checkAssignmentList($matches, [5]);
    $matches->state['filter.match_number_presence'] = '';
    $matches->state['context.project_team_id'] = 51;
    checkAssignmentList($matches, [1, 3]);
    $matches->state['context.project_team_id'] = 0;
    $matches->state['filter.division'] = 1;
    checkAssignmentList($matches, [1, 3]);
    $matches->state['filter.division'] = 0;
    $matches->state['filter.state'] = '1';
    checkAssignmentList($matches, [1, 3]);
    $matches->state['filter.state'] = '';
    $unsearchedKey = $fixtureStore->invoke($matches);
    $matches->state['filter.search'] = '3';
    checkAssignmentList($matches, [3]);
    expectRoster($fixtureStore->invoke($matches) !== $unsearchedKey, 'Match search reused unfiltered totals.');
    $matches->state['filter.search'] = '';

    // Equal dates are sorted deterministically and the chosen ordering remains intact.
    $matches->state['list.ordering'] = 'mc.match_date';
    $matches->state['list.direction'] = 'DESC';
    $rows = $database->execute($fixtureQuery->invoke($matches))->fetchAll(\PDO::FETCH_ASSOC);
    expectRoster(array_map('intval', array_column($rows, 'id')) === [5, 3, 1],
        'Date sorting or tie-breaking across rounds changed.');
    $matches->state['list.ordering'] = 'mc.id';
    $matches->state['list.direction'] = 'ASC';
    $matches->state['filter.match_date_presence'] = '';
    $matches->state['filter.match_number_presence'] = 'filled';
    checkAssignmentList($matches, [1, 3, 6]);
    $matches->state['filter.match_number_presence'] = 'empty';
    checkAssignmentList($matches, [2, 4, 5]);
    $matches->state['filter.match_number_presence'] = '';
    checkAssignmentList($matches, [1, 2]);
    $matches->state['context.round_id'] = 201;
    checkAssignmentList($matches, []);
    $matches->state['filter.match_date_presence'] = 'filled';
    checkAssignmentList($matches, [1, 3, 5]);
    $matches->state['context.project_id'] = 0;
    checkAssignmentList($matches, []);
    $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($oldSqlMode));
    echo "Native PDO matches: project-wide presence filters, scope, combined filters, sorting, counts and pagination passed.\n";
}
