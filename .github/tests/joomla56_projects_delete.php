<?php
/**
 * Test the native project delete toolbar, controller and transactional model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\CMS\MVC\View { class HtmlView {} }
namespace Joomla\CMS\Toolbar {
    class ToolbarHelper {
        public static function __callStatic(string $name, array $args): void {}
    }
}
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = true;
        public static function checkToken(string $method): bool { return $method === 'post' && self::$valid; }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Router {
    class Route {
        public static function _(string $url, bool $xhtml = true): string { return $url; }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        public const WARNING = 1;
        public static array $messages = [];
        public static function add(string $message, int $level, string $category): void { self::$messages[] = $message; }
    }
}
namespace Joomla\Database { class ParameterType { public const INTEGER = 1; } }
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static object $app;
        public static function resolve(): object { return self::$app; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller {
    class SportsManagementAdminController {
        public object $app;
        public array $delegated = [];
        public array $redirect = [];
        public function delete() { $this->delegated = $this->app->getInput()->selected; }
        public function getModel($name = '', $prefix = '', $config = []) {}
        protected function setRedirect(string $url, string $message, string $type): void {
            $this->redirect = [$url, $message, $type];
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class ProjectTable {
        public static array $rows = [3 => 0, 5 => 0];
        public int $checked_out = 0;
        public function __construct(...$args) {}
        public function load(int $id): bool {
            if (!array_key_exists($id, self::$rows)) { return false; }
            $this->checked_out = self::$rows[$id];
            return true;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $db;
        public object $app;
        public bool $allowNative = true;
        public bool $nativeSuccess = true;
        public bool $nativePartial = false;
        public array $deleted = [];
        public string $error = '';
        public function getTable($type = '', $prefix = '', $config = []) {}
        protected function administratorApplication(): object { return $this->app; }
        public function getDatabase(): object { return $this->db; }
        protected function canDelete($record): bool { return $this->allowNative; }
        public function delete(&$ids) {
            $this->db->events[] = 'parent.delete';
            $this->deleted = $ids;
            if ($this->nativePartial) { array_pop($ids); }
            return $this->nativeSuccess;
        }
        public function setError(string $message): void { $this->error = $message; }
    }
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/View/Projects/HtmlView.php';
    require $root . '/admin/src/Controller/ProjectsController.php';
    require $root . '/admin/src/Model/ProjectModel.php';

    use Diddipoeler\Component\SportsManagement\Administrator\View\Projects\HtmlView;
    use Diddipoeler\Component\SportsManagement\Administrator\Controller\ProjectsController;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectTable;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
    use Joomla\CMS\Session\Session;

    function expectProject(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }

    $toolbar = new class {
        public array $actions = [];
        public function delete(string $task, string $label): self { $this->actions[] = [$task, $label]; return $this; }
        public function message(string $message): self { $this->actions[] = $message; return $this; }
        public function listCheck(bool $required): self { $this->actions[] = $required; return $this; }
    };
    $app = new class($toolbar) implements \Joomla\CMS\Application\CMSApplicationInterface {
        public object $identity;
        public object $post;
        public array $selected = [];
        public mixed $raw = [];
        public int $pid = 3;
        public function __construct(private object $toolbar) {
            $this->identity = new class {
                public mixed $id = 7;
                public bool $allowed = true;
                public function authorise(string $action, string $asset): bool {
                    return $this->allowed && $action === 'core.delete' && $asset === 'com_sportsmanagement';
                }
            };
            $this->post = $this;
        }
        public function getIdentity(): object { return $this->identity; }
        public function getDocument(): object { return $this; }
        public function getToolbar(string $name): object { return $this->toolbar; }
        public function getInput(): object { return $this; }
        public function get(string $name, mixed $default, string $filter): mixed { return $this->raw; }
        public function set(string $name, array $value): void { $this->selected = $value; }
        public function getUserState(string $key, int $default): int { return $this->pid; }
        public function setUserState(string $key, int $value): void { $this->pid = $value; }
    };
    SportsManagementAdministratorApplicationResolver::$app = $app;
    $view = new HtmlView();
    $view->user = $app->identity;
    $renderToolbar = new ReflectionMethod($view, 'addToolbar');
    $renderToolbar->invoke($view);
    expectProject($toolbar->actions === [['projects.delete', 'JTOOLBAR_DELETE'], 'JGLOBAL_CONFIRM_DELETE', true],
        'Permanent deletion must have native confirmation and selection.');
    $app->identity->allowed = false;
    $renderToolbar->invoke($view);
    $app->identity->allowed = true;
    $app->identity->id = 0;
    $renderToolbar->invoke($view);
    expectProject(count($toolbar->actions) === 3, 'Unauthorised user received a delete button.');

    $controller = new ProjectsController();
    $controller->app = $app;
    $app->raw = [3, 5];
    foreach ([[0, true, true], [7, false, true], [7, true, false]] as [$id, $allowed, $token]) {
        $app->identity->id = $id;
        $app->identity->allowed = $allowed;
        Session::$valid = $token;
        try {
            $controller->delete();
            throw new RuntimeException('Invalid identity, ACL or token allowed deletion.');
        } catch (RuntimeException $error) {
            expectProject($error->getCode() === 403, 'Wrong controller rejection.');
        }
    }
    $app->identity->id = 7;
    Session::$valid = true;
    foreach ([[], [3, [5]], [3, '5junk'], ['0'], true] as $raw) {
        $app->raw = $raw;
        $controller->delete();
        expectProject($controller->delegated === [], 'Malformed POST selection reached Joomla deletion.');
        expectProject($controller->redirect[2] === 'warning', 'Missing selection warning.');
    }
    $app->raw = ['003', 3, '5'];
    $controller->delete();
    expectProject($controller->delegated === [3, 5], 'Valid POST IDs not passed to native Joomla controller.');

    $db = new class {
        public array $events = [];
        public object $query;
        public bool $fail = false;
        public function transactionStart(): void { $this->events[] = 'start'; }
        public function transactionCommit(): void { $this->events[] = 'commit'; }
        public function transactionRollback(): void { $this->events[] = 'rollback'; }
        public function replacePrefix(string $table): string { return $table; }
        public function getTableList(): array {
            return ['#__sportsmanagement_round', '#__sportsmanagement_match',
                '#__sportsmanagement_match_event', '#__sportsmanagement_project_team'];
        }
        public function quoteName(string $name): string { return $name; }
        public function createQuery(): object {
            return new class {
                public string $table;
                public function select(string $column): self { return $this; }
                public function from(string $table): self { $this->table = $table; return $this; }
                public function delete(string $table): self { $this->table = $table; return $this; }
                public function whereIn(string $field, array $ids, int $type): self { return $this; }
            };
        }
        public function setQuery(object $query): void { $this->query = $query; }
        public function loadColumn(): array {
            return $this->query->table === '#__sportsmanagement_round' ? [18] : [42];
        }
        public function execute(): bool {
            $this->events[] = $this->query->table;
            if ($this->fail) { throw new RuntimeException('private SQL error'); }
            return true;
        }
        public function getAffectedRows(): int { return 1; }
    };
    $model = new ProjectModel();
    $model->db = $db;
    $model->app = $app;
    $ids = [3, 5];
    expectProject($model->delete($ids), 'Valid project deletion failed.');
    expectProject($db->events === ['start', '#__sportsmanagement_match_event', '#__sportsmanagement_match',
        '#__sportsmanagement_project_team', '#__sportsmanagement_round', 'parent.delete', 'commit'],
        'Dependent and native deletions must use one transaction.');
    expectProject($ids === [3, 5] && $app->pid === 0, 'Deleted project context was not cleared.');

    $beforeCount = ProjectModel::$db_num_rows;
    $app->pid = 3;
    foreach (['locked', 'missing', 'permission', 'nativeFailure', 'partial', 'database'] as $case) {
        ProjectTable::$rows = $case === 'missing' ? [3 => 0] : [3 => 0, 5 => $case === 'locked' ? 99 : 0];
        $db->events = [];
        $db->fail = $case === 'database';
        $model->allowNative = $case !== 'permission';
        $model->nativeSuccess = $case !== 'nativeFailure';
        $model->nativePartial = $case === 'partial';
        $ids = [3, 5];
        expectProject(!$model->delete($ids), 'Invalid project deletion reported success: ' . $case);
        expectProject(end($db->events) === 'rollback' && !in_array('commit', $db->events, true),
            'Project failure did not roll back: ' . $case);
        if (in_array($case, ['locked', 'missing', 'permission'], true)) {
            expectProject($db->events === ['start', 'rollback'], 'Dependencies deleted before preflight: ' . $case);
        }
        expectProject($ids === [3, 5] && $app->pid === 3 && ProjectModel::$db_num_rows === $beforeCount
            && $model->error === 'JERROR_AN_ERROR_HAS_OCCURRED', 'Failure changed state or exposed SQL details.');
    }
    $app->identity->allowed = false;
    $db->events = [];
    expectProject(!$model->delete($ids) && $db->events === [], 'Denied model action reached database.');
    echo "Native Projects delete toolbar, POST/ACL and transaction checks passed.\n";
}
