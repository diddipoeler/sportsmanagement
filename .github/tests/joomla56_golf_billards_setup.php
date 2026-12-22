<?php
/**
 * Joomla 5/6 regression for explicit, project-scoped Golf/Billard setup.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\CMS\MVC\Factory { interface MVCFactoryServiceInterface {} }
namespace Joomla\CMS\MVC\Controller {
    class FormController {
        public object $input;
        public object $app;
        public bool $token = true;
        public array $redirect = [];
        public function checkToken($method = 'post', $redirect = true): bool {
            if ($method !== 'post' || $redirect !== false) { throw new \LogicException('Unsafe token check'); }
            return $this->token;
        }
        public function setRedirect($target, $message = null, $type = 'message'): void {
            $this->redirect = [$target, $message, $type];
        }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _($message) { return $message; }
        public static function sprintf($key, ...$args) { return $key . ':' . implode(',', $args); }
    }
}
namespace Joomla\CMS\Date {
    class Date {
        public function __construct(...$args) {}
        public function toSql() { return '2026-12-22 12:00:00'; }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        public const ERROR = 'error';
        public static array $entries = [];
        public static function add($message, ...$rest) { self::$entries[] = $message; }
    }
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
namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType { public const INTEGER = 'integer'; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class IndividualMatchWriteService {
        public static array $calls = [];
        public function __construct(private \Joomla\Database\DatabaseInterface $db) {}
        public function saveShort(array $post, array $ids, int $userId, string $date): bool {
            self::$calls[] = [$this->db, $post, $ids, $userId, $date];
            return true;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementModel {
        public int $selector = -1;
        public function setDatabaseSelector(int $selector): void { $this->selector = $selector; }
    }
    class ResultsAccessModel extends SportsManagementModel {
        public bool $allow = true;
        public int $project = 0;
        public array $matches = [];
        public function __construct(public \Joomla\Database\DatabaseInterface $db) {}
        public function setProjectId(int $project): void { $this->project = $project; }
        public function canEditMatches(array $matches): bool { $this->matches = $matches; return $this->allow; }
        public function getSportsManagementDatabase(): \Joomla\Database\DatabaseInterface { return $this->db; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchGolfSetupService;
    use Diddipoeler\Component\SportsManagement\Site\Controller\EditmatchController;
    use Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/src/Service/IndividualMatchGolfSetupService.php';
    require_once $root . '/site/src/Service/SiteModelFactory.php';
    require_once $root . '/site/src/Controller/EditmatchController.php';

    function check($condition, $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    class QueryFixture {
        public string $table = '';
        public array $binds = [];
        public array $joins = [];
        public array $conditions = [];
        public function select($fields) { return $this; }
        public function from($table) { $this->table = $table; return $this; }
        public function join($type, $join) { $this->joins[] = $join; return $this; }
        public function where($sql) { $this->conditions[] = $sql; return $this; }
        public function bind($key, $value, $type) { $this->binds[$key] = $value; return $this; }
    }

    class DatabaseFixture implements DatabaseInterface {
        public int $queries = 0;
        public int $starts = 0;
        public int $commits = 0;
        public int $rollbacks = 0;
        public int $writes = 0;
        public bool $locked = false;
        public bool $foreign = false;
        public bool $failWrite = false;
        public string $sport = 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD';
        public array $rows = [];
        public array $snapshot = [];
        public mixed $query = null;
        public function createQuery() { return new QueryFixture(); }
        public function quoteName($name, $alias = null) { return $name . ($alias === null ? '' : ' AS ' . $alias); }
        public function setQuery($query, ...$args) { $this->query = $query; ++$this->queries; return $this; }
        public function loadObject() {
            check($this->query->binds === [':matchId' => 41, ':projectId' => 7], 'Unscoped fixture query');
            check(str_contains(implode(' ', $this->query->joins), 'pt2.project_id = p.id'), 'Away team project missing');
            return $this->foreign ? null : (object) [
                'id' => 41, 'round_id' => 6, 'projectteam1_id' => 10, 'projectteam2_id' => 20, 'sport_name' => $this->sport
            ];
        }
        public function loadResult() {
            check(is_string($this->query) && str_contains($this->query, 'FOR UPDATE')
                && str_contains($this->query, 'id = 41'), 'Parent match not locked');
            $this->locked = true;
            return 41;
        }
        public function loadObjectList() {
            check($this->locked, 'Read before locking the parent fixture');
            if (str_contains($this->query->table, 'match_single')) {
                return $this->rows;
            }
            check($this->query->binds[':matchId'] === 41, 'Roster not scoped to match');
            check(in_array('mp.came_in = 0', $this->query->conditions, true), 'Substitute filter missing');
            $team = $this->query->binds[':projectTeamId'];
            check(in_array($team, [10, 20], true), 'Foreign team supplied');
            $data = $team === 10
                ? [[1, 101], [2, 102], [3, 103], [3, 104], [4, 105], [5, 106]]
                : [[1, 201], [2, 202], [3, 203], [4, 204]];
            return array_map(static fn ($row) => (object) ['trikot_number' => $row[0], 'teamplayer_id' => $row[1]], $data);
        }
        public function transactionStart() { ++$this->starts; $this->snapshot = $this->rows; $this->locked = false; }
        public function transactionCommit() { ++$this->commits; $this->locked = false; }
        public function transactionRollback() { ++$this->rollbacks; $this->rows = $this->snapshot; $this->locked = false; }
        public function insertObject($table, $row) {
            check($this->locked && $table === '#__sportsmanagement_match_single', 'Unexpected write outside fixture lock');
            ++$this->writes;
            if ($this->failWrite && (int) $row->match_number === 4) {
                throw new \RuntimeException('PRIVATE TEST DATABASE');
            }
            $this->rows[] = $row;
            return true;
        }
    }
    class InputFixture {
        public string $method = 'POST';
        public object $post;
        public function __construct() {
            $this->post = new class {
                public array $data = ['project_id' => '07', 'match_id' => '041', 'cfg_which_database' => '0001',
                    'projectteam1_id' => 666, 'teamplayer1_id' => 999];
                public function getArray() { return $this->data; }
                public function get($key, $default, $filter) { return $this->data[$key] ?? $default; }
            };
        }
        public function getMethod() { return $this->method; }
    }
    class AppFixture implements CMSApplicationInterface, MVCFactoryServiceInterface {
        public int $creates = 0;
        public function __construct(public ResultsAccessModel $access) {}
        public function isClient($name) { return $name === 'site'; }
        public function bootComponent($option) { return $this; }
        public function getMVCFactory() { return $this; }
        public function createModel($name, $prefix, $config) { ++$this->creates; return $this->access; }
        public function getIdentity() { return (object) ['id' => 77]; }
    }

    $primary = new DatabaseFixture();
    $external = new DatabaseFixture();
    $external->rows = [(object) ['match_number' => '01', 'team1_result' => 9]];
    Factory::$primary = $primary;
    $access = new ResultsAccessModel($external);
    $app = new AppFixture($access);
    $ctl = new EditmatchController();
    $ctl->app = $app;
    $ctl->input = $input = new InputFixture();

    foreach (['GET', 'POST'] as $method) {
        $input->method = $method;
        $ctl->token = false;
        try {
            $ctl->preparegolfbillardmatches();
            throw new \LogicException('GET or invalid token accepted');
        } catch (\RuntimeException $error) {
            check($error->getCode() === 403, 'Wrong token failure status');
        }
    }
    check($app->creates === 0 && $external->queries === 0, 'Token failure reached database');
    $ctl->token = true;
    $input->method = 'POST';
    $access->allow = false;
    try {
        $ctl->preparegolfbillardmatches();
        throw new \LogicException('Unauthorised setup accepted');
    } catch (\RuntimeException $error) {
        check($error->getCode() === 403 && $external->queries === 0, 'Denied setup accessed game records');
    }

    $access->allow = true;
    $ctl->preparegolfbillardmatches();
    check($access->selector === 1 && $access->project === 7 && $access->matches === [41], 'Wrong ACL context');
    check($external->writes === 2 && $primary->queries === 0 && $external->commits === 1, 'Writes did not use authorised database');
    check($external->rows[0]->team1_result === 9, 'Existing game changed');
    check($external->rows[1]->match_number === '2' && $external->rows[1]->teamplayer1_id === 102
        && $external->rows[1]->teamplayer2_id === 202 && $external->rows[1]->round_id === 6
        && $external->rows[1]->modified_by === 77 && $external->rows[2]->match_number === '4', 'Wrong or ambiguous participants inserted');
    check(str_contains($ctl->redirect[0], 'cfg_which_database=1') && str_ends_with($ctl->redirect[1], ':2'), 'Redirect lost database or count');
    $ctl->preparegolfbillardmatches();
    check($external->writes === 2 && str_ends_with($ctl->redirect[1], ':0'), 'Repeated setup duplicated games');

    $service = new IndividualMatchGolfSetupService($external);
    $external->foreign = true;
    try {
        $service->ensureProjectSingles(7, 41, 77, '2026-12-22 12:00:00');
        throw new \LogicException('Foreign fixture accepted');
    } catch (\RuntimeException $expected) {}
    $external->foreign = false;
    $external->sport = 'OTHER_SPORT';
    try {
        $service->ensureProjectSingles(7, 41, 77, '2026-12-22 12:00:00');
        throw new \LogicException('Foreign sport accepted');
    } catch (\RuntimeException $expected) {}
    check($external->writes === 2, 'Invalid fixture or sport wrote data');

    $external->sport = 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD';
    $external->rows = [(object) ['match_number' => '1']];
    $external->failWrite = true;
    $ctl->preparegolfbillardmatches();
    check(count($external->rows) === 1 && $external->rollbacks === 1 && $ctl->redirect[2] === 'error', 'Partial setup was not rolled back');
    check(!str_contains(end(\Joomla\CMS\Log\Log::$entries), 'PRIVATE TEST DATABASE'), 'Private error leaked');
    $external->failWrite = false;
    check($service->ensureSingles(41, 6, 10, 20, 77, '2026-12-22 12:00:00') && count($external->rows) === 1,
        'Historical administrator initial-only contract changed');
    // The short-form result actions use the same explicit frontend POST and
    // selected database contract; only the writer is a stub in this route test.
    $input->post->data['cid'] = ['12', '14'];
    $input->method = 'GET';
    try {
        $ctl->applyshortsinglematch();
        throw new \LogicException('GET result save accepted');
    } catch (\RuntimeException $error) { check($error->getCode() === 403, 'Wrong result GET failure'); }
    $input->method = 'POST';
    $ctl->token = false;
    try {
        $ctl->saveshortsinglematch();
        throw new \LogicException('Invalid result token accepted');
    } catch (\RuntimeException $error) { check($error->getCode() === 403, 'Wrong result token failure'); }
    $ctl->token = true;
    $access->allow = false;
    try {
        $ctl->saveshortsinglematch();
        throw new \LogicException('Denied fixture result write accepted');
    } catch (\RuntimeException $error) { check($error->getCode() === 403, 'Wrong result permission failure'); }
    $access->allow = true;
    $input->post->data['cid'] = '12';
    try {
        $ctl->saveshortsinglematch();
        throw new \LogicException('Scalar game selection accepted');
    } catch (\InvalidArgumentException $expected) { check($expected->getCode() === 400, 'Wrong selection failure'); }
    $input->post->data['cid'] = ['12', '14'];
    $ctl->saveshortsinglematch();
    $calls = \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService::$calls;
    check(count($calls) === 1 && $calls[0][0] === $external && $calls[0][1]['project_id'] === 7
        && $calls[0][1]['match_id'] === 41 && $calls[0][1]['cfg_which_database'] === 1
        && $calls[0][2] === ['12', '14'] && $calls[0][3] === 77, 'Frontend result save lost verified context');
    check(str_contains($ctl->redirect[0], 'p=7&matchid=41&cfg_which_database=1'), 'Result redirect lost fixture/database context');
    echo "Native Golf/Billard setup and short result actions: access, repeat and rollback OK.\n";
}
