<?php
/**
 * Joomla 5/6 regression for the administrator individual-game setup action.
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
namespace Joomla\CMS\MVC\Controller {
    class AdminController {
        public object $app;
        public array $redirect = [];
        public function setRedirect($url, $message = null, $type = 'message'): void {
            $this->redirect = [$url, $message, $type];
        }
    }
}
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = true;
        public static function checkToken($method): bool { return $method === 'post' && self::$valid; }
    }
}
namespace Joomla\CMS\Language {
    class Text { public static function _($message) { return $message; } }
}
namespace Joomla\CMS\Log {
    class Log { public const ERROR = 1; public static function add(...$args) {} }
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
        public static object $db;
        public static function selector(): int { return self::$mode; }
        public static function resolve(): \Joomla\Database\DatabaseInterface { return self::$db; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextindividualsportesController;
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper as Bridge;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchSetupService;
    use Joomla\CMS\Factory;
    use Joomla\CMS\Session\Session;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['Service/IndividualMatchViewService.php', 'Service/IndividualMatchSetupService.php',
        'Service/IndividualMatchAdminRequestService.php', 'Service/IndividualMatchAdminService.php',
        'Controller/SportsManagementAdminController.php', 'Controller/JlextindividualsportesController.php'] as $file) {
        require_once $root . '/admin/src/' . $file;
    }

    function verify(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    class QueryFixture {
        public string $table = '';
        public array $joins = [];
        public array $conditions = [];
        public array $bindings = [];
        public function select($fields) { return $this; }
        public function from($table) { $this->table = $table; return $this; }
        public function join($type, $join) { $this->joins[] = $join; return $this; }
        public function where($sql) { $this->conditions[] = $sql; return $this; }
        public function bind($key, $value, $type) { $this->bindings[$key] = $value; return $this; }
    }

    class DatabaseFixture implements DatabaseInterface {
        public string $sport = 'COM_SPORTSMANAGEMENT_ST_TENNIS';
        public int $queries = 0;
        public int $writes = 0;
        public int $commits = 0;
        public int $rollbacks = 0;
        public bool $active = false;
        public bool $locked = false;
        public bool $failWrite = false;
        public mixed $query = null;
        public array $rows = [];
        public array $snapshot = [];
        public function createQuery() { return new QueryFixture(); }
        public function quoteName($name, $alias = null) { return $name . ($alias === null ? '' : ' AS ' . $alias); }
        public function quote($value) { return "'" . $value . "'"; }
        public function setQuery($query, ...$args) { $this->query = $query; ++$this->queries; return $this; }
        public function loadObject() {
            $q = $this->query;
            if (str_starts_with($q->table, '#__sportsmanagement_match AS')) {
                verify(in_array('m.id = :matchId', $q->conditions, true)
                    && in_array('r.project_id = :projectId', $q->conditions, true)
                    && str_contains(implode(' ', $q->joins), 'pt1.project_id = r.project_id')
                    && str_contains(implode(' ', $q->joins), 'pt2.project_id = r.project_id'), 'Fixture ownership not scoped');
                if ($q->bindings !== [':matchId' => 41, ':projectId' => 7]) { return null; }
                return (object) ['id' => 41, 'round_id' => 6, 'projectteam1_id' => 10, 'projectteam2_id' => 20];
            }
            if ($q->bindings !== [':projectId' => 7]) { return null; }
            return (object) ['sports_type_name' => $this->sport, 'tennis_single_matches' => 2,
                'tennis_double_matches' => 1, 'single_matches' => 3];
        }
        public function loadResult() {
            if (is_string($this->query)) {
                verify($this->active && $this->query === 'SELECT id FROM #__sportsmanagement_match WHERE id = 41 AND round_id = 6 AND projectteam1_id = 10 AND projectteam2_id = 20 FOR UPDATE', 'Incorrect parent lock');
                $this->locked = true;
                return 41;
            }
            verify($this->locked && in_array('match_id = 41', $this->query->conditions, true), 'Unscoped count or missing lock');
            $type = in_array("match_type = 'DOUBLE'", $this->query->conditions, true) ? 'DOUBLE' : 'SINGLE';
            return count(array_filter($this->rows, static fn ($row) => $row->match_type === $type));
        }
        public function transactionStart() { $this->active = true; $this->snapshot = $this->rows; }
        public function transactionCommit() { ++$this->commits; $this->active = $this->locked = false; }
        public function transactionRollback() { ++$this->rollbacks; $this->rows = $this->snapshot; $this->active = $this->locked = false; }
        public function insertObject($table, $row) {
            verify($this->locked && $this->active && $table === '#__sportsmanagement_match_single', 'Unexpected write outside fixture transaction');
            verify($row->match_id === 41 && $row->round_id === 6 && $row->projectteam1_id === 10
                && $row->projectteam2_id === 20 && $row->teamplayer1_id === 0, 'Untrusted participant or fixture data used');
            ++$this->writes;
            if ($this->failWrite && $row->match_type === 'DOUBLE') { return false; }
            $this->rows[] = $row;
            return true;
        }
    }
    class RequestFixture {
        public string $method = 'POST';
        public object $post;
        public function __construct() {
            $this->post = new class {
                public array $data = ['project_id' => '07', 'match_id' => '041', 'cfg_which_database' => '1',
                    'round_id' => 999, 'projectteam1_id' => 999, 'teamplayer1_id' => 999, 'tennis_single_matches' => 999];
                public function getArray() { return $this->data; }
            };
        }
        public function getMethod() { return $this->method; }
    }
    class AppFixture {
        public bool $allowed = true;
        public int $id = 77;
        public function __construct(public RequestFixture $input) {}
        public function getInput() { return $this->input; }
        public function getIdentity() { return $this; }
        public function authorise($action, $component) { return $this->allowed && $action === 'core.create' && $component === 'com_sportsmanagement'; }
    }
    function rejected(JlextindividualsportesController $controller, int $code): void
    {
        try {
            $controller->prepareindividualmatches();
        } catch (\RuntimeException|\InvalidArgumentException $error) {
            verify($error->getCode() === $code, 'Unexpected rejection status');
            return;
        }
        throw new \LogicException('Unsafe setup request accepted');
    }

    $primary = Factory::$primary = new DatabaseFixture();
    $external = Bridge::$db = new DatabaseFixture();
    $controller = new JlextindividualsportesController();
    $controller->app = $app = new AppFixture($input = new RequestFixture());
    $input->method = 'GET';
    rejected($controller, 403);
    $input->method = 'POST';
    Session::$valid = false;
    rejected($controller, 403);
    Session::$valid = true;
    $app->allowed = false;
    rejected($controller, 403);
    $app->allowed = true;
    $input->post->data['cfg_which_database'] = '1oops';
    rejected($controller, 400);
    $input->post->data['cfg_which_database'] = '1';
    Bridge::$db = $primary;
    rejected($controller, 403);
    verify($primary->queries === 0 && $external->queries === 0, 'Denied setup accessed database');
    Bridge::$db = $external;
    $input->post->data['project_id'] = '8';
    rejected($controller, 404);
    verify($external->writes === 0, 'Foreign project wrote rows');
    $input->post->data['project_id'] = '7';

    $external->rows = [(object) ['match_type' => 'SINGLE', 'team1_result' => 9]];
    $controller->prepareindividualmatches();
    verify($external->writes === 2 && count($external->rows) === 3 && $external->commits === 1
        && $external->rows[0]->team1_result === 9 && $primary->queries === 0, 'Tennis setup changed results or wrong database');
    verify(str_contains($controller->redirect[0], 'pid=7&id=41&cfg_which_database=1'), 'Lost editor context');
    $controller->prepareindividualmatches();
    verify($external->writes === 2 && $external->commits === 2, 'Repeat duplicated games');

    $external->rows = [];
    $external->failWrite = true;
    $controller->prepareindividualmatches();
    verify($external->rollbacks === 1 && $external->rows === [] && $controller->redirect[2] === 'error', 'Partial insert was not rolled back');
    $external->failWrite = false;
    $external->sport = 'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION';
    $controller->prepareindividualmatches();
    verify(count($external->rows) === 3 && $external->rows[2]->match_type === 'SINGLE', 'Rifle slot setup failed');
    $external->sport = 'UNSUPPORTED';
    verify(!(new IndividualMatchSetupService($external))->ensureProjectSlots(7, 41), 'Unsupported sport accepted');

    $view = file_get_contents($root . '/admin/src/View/Jlextindividualsportes/HtmlView.php');
    verify(!str_contains($view, '->checkGames(') && !str_contains($view, '->ensureGolfBillardSingles(')
        && str_contains($view, '->getFixture(') && str_contains($view, '->setFixtureId('), 'View may write or read without fixture verification');
    $dispatcher = file_get_contents($root . '/admin/src/Dispatcher/Dispatcher.php');
    $template = file_get_contents($root . '/admin/tmpl/jlextindividualsportes/default_matches.php');
    verify(str_contains($dispatcher, "'jlextindividualsportes.prepareindividualmatches'")
        && str_contains($template, 'method="post"')
        && str_contains($template, 'jlextindividualsportes.prepareindividualmatches')
        && str_contains($template, "HTMLHelper::_('form.token')"), 'Native form or route missing');
    echo "Administrator individual-game preparation: scope, ACL, database, repeat and rollback OK.\n";
}
