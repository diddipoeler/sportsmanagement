<?php
/**
 * Verify the native Joomla 5/6 division list and deletion boundary.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {
        public string $layout = 'default';
        public function getLayout(): string { return $this->layout; }
    }
}
namespace Joomla\CMS\Toolbar {
    class ToolbarHelper {
        public static function __callStatic(string $name, array $arguments): void {}
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper {
        public static function getParams(string $option): object {
            return new class {
                public function get(string $name, mixed $default): mixed { return $default; }
            };
        }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\Database {
    class ParameterType { public const INTEGER = 1; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static \Joomla\CMS\Application\CMSApplicationInterface $app;
        public static function resolve(): \Joomla\CMS\Application\CMSApplicationInterface { return self::$app; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller {
    class SportsManagementAdminController {
        public object $app;
        public int $deletes = 0;
        protected function assertWritePermission(string $action = 'core.edit'): void {
            if (!$this->app->token || !$this->app->getIdentity()->authorise($action, 'com_sportsmanagement')) {
                throw new \RuntimeException('Forbidden', 403);
            }
        }
        public function delete() { ++$this->deletes; }
        protected function getRedirectToListAppend() { return '&keep=1'; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public object $app;
        public object $db;
        public array $deleted = [];
        public string $error = '';
        public function delete(&$pks) { $this->deleted = $pks; return true; }
        protected function administratorApplication(): object { return $this->app; }
        public function getDatabase(): object { return $this->db; }
        public function setError(string $message): void { $this->error = $message; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Controller\DivisionsController;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\DivisionModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
    use Diddipoeler\Component\SportsManagement\Administrator\View\Divisions\HtmlView;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Controller/DivisionsController.php';
    require $root . '/admin/src/Model/DivisionModel.php';
    require $root . '/admin/src/View/Divisions/HtmlView.php';

    /** Fail explicitly even when PHP assertions are disabled. */
    function expectDivision(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $toolbar = new class {
        public array $deletes = [];
        public array $messages = [];
        public array $unassigns = [];
        public function confirmButton(string $name, string $label): self { $this->unassigns[] = [$name, $label]; return $this; }
        public array $listChecks = [];
        public function delete(string $task, string $label): self { $this->deletes[] = [$task, $label]; return $this; }
        public function message(string $message): self { $this->messages[] = $message; return $this; }
        public function listCheck(bool $checked): self { $this->listChecks[] = $checked; return $this; }
        public function __call(string $method, array $arguments): self { return $this; }
    };
    $app = new class($toolbar) implements \Joomla\CMS\Application\CMSApplicationInterface {
        public int $pid = 7;
        public int $storedPid = 8;
        public bool $token = true;
        public object $user;
        public function __construct(private object $toolbar) {
            $this->user = new class {
                public bool $allowed = true;
                public bool $editAllowed = false;
                public string $username = 'editor';
                public function authorise(string $action, string $asset): bool {
                    return $asset === 'com_sportsmanagement' && (($this->allowed && $action === 'core.delete')
                        || ($this->editAllowed && $action === 'core.edit'));
                }
            };
        }
        public function getIdentity(): object { return $this->user; }
        public function getInput(): object { return $this; }
        public function getInt(string $key, int $default = 0): int { return $key === 'pid' ? $this->pid : $default; }
        public function getCmd(string $key, string $default): string { return $default; }
        public function getUserState(string $key, int $default): int { return $this->storedPid; }
        public function getDocument(): object { return $this; }
        public function getToolbar(string $name): object { return $this->toolbar; }
    };
    SportsManagementAdministratorApplicationResolver::$app = $app;

    $view = new HtmlView();
    $view->projectId = 7;
    $addToolbar = new \ReflectionMethod($view, 'addToolbar');
    $addToolbar->invoke($view);
    expectDivision($toolbar->deletes === [['divisions.delete', 'JTOOLBAR_DELETE']]
        && $toolbar->messages === ['JGLOBAL_CONFIRM_DELETE'] && $toolbar->listChecks === [true], 'Delete toolbar action must require confirmation and selection.');
    $app->user->allowed = false;
    $addToolbar->invoke($view);
    $app->user->allowed = true;
    $view->layout = 'massadd';
    $addToolbar->invoke($view);
    $view->layout = 'default';
    $view->projectId = 0;
    $addToolbar->invoke($view);
    expectDivision(count($toolbar->deletes) === 1, 'Delete action exposed without permission, list layout or project.');

    $app->user->editAllowed = true;
    $view->projectId = 7;
    $addToolbar->invoke($view);
    expectDivision($toolbar->unassigns === [['unassign', 'COM_SPORTSMANAGEMENT_DIVISION_UNASSIGN']]
        && in_array('COM_SPORTSMANAGEMENT_DIVISION_UNASSIGN_CONFIRM', $toolbar->messages, true), 'Unassign button missing confirmation.');
    $app->user->editAllowed = false;

    $controller = new DivisionsController();
    $controller->app = $app;
    foreach (['token', 'permission'] as $deny) {
        $app->token = $deny !== 'token';
        $app->user->allowed = $deny !== 'permission';
        try {
            $controller->delete();
            throw new \LogicException('Unpermitted deletion reached the parent.');
        } catch (\RuntimeException $exception) {
            expectDivision($exception->getCode() === 403, 'Wrong deletion denial.');
        }
    }
    $app->token = $app->user->allowed = true;
    $controller->delete();
    expectDivision($controller->deletes === 1, 'Native deletion not delegated.');
    $redirect = new \ReflectionMethod($controller, 'getRedirectToListAppend');
    expectDivision($redirect->invoke($controller) === '&keep=1&pid=7', 'Selected project lost from redirect.');
    $app->pid = 0;
    expectDivision($redirect->invoke($controller) === '&keep=1&pid=8', 'Stored project fallback lost.');
    $app->pid = 7;

    $db = new class {
        public array $results = [], $queries = [];
        public int $commits = 0, $rollbacks = 0, $writes = 0;
        public function transactionStart(): void {}
        public function transactionCommit(): void { ++$this->commits; }
        public function transactionRollback(): void { ++$this->rollbacks; }
        public function execute(): bool { ++$this->writes; return true; }
        public function createQuery(): object {
            return new class {
                public string $table = '', $filter = '';
                public array $ids = [], $params = [];
                public string $set = '';
                public array $conditions = [];
                public function update(string $table): self { $this->table = $table; return $this; }
                public function set(string $expression): self { $this->set = $expression; return $this; }
                public function __toString(): string { return 'SELECT id FROM ' . $this->table . ' WHERE ' . implode(' AND ', $this->conditions); }
                public function select(string $column): self { return $this; }
                public function from(string $table): self { $this->table = $table; return $this; }
                public function where(string $expression): self { $this->conditions[] = $expression; return $this; }
                public function bind(string $key, int $value, int $type): self { $this->params[$key] = $value; return $this; }
                public function whereIn(string $field, array $ids, int $type): self { $this->filter = $field; $this->ids = $ids; return $this; }
            };
        }
        public function quoteName(string $name): string { return $name; }
        public function setQuery(object $query, int $offset = 0, int $limit = 0): self { $this->queries[] = $query; return $this; }
        private function take(): mixed {
            if (!$this->results) { throw new \LogicException('Unexpected division query.'); }
            return array_shift($this->results);
        }
        public function loadColumn(): array { return $this->take(); }
        public function loadResult(): mixed { return $this->take(); }
    };
    $model = new DivisionModel();
    $model->app = $app;
    $model->db = $db;
    $ids = [1, '2', '02'];
    $db->results = [[1, 2], null, null, null, null, null];
    expectDivision($model->delete($ids) && $model->deleted === [1, 2], 'Valid division selection was not deleted through Joomla.');
    expectDivision($db->queries[0]->params === [':deleteDivisionProjectId' => 7] && $db->queries[0]->ids === [1, 2], 'Deletion not project-bound.');
    expectDivision(array_map(static fn ($q) => $q->table . ':' . $q->filter, array_slice($db->queries, 1)) === [
        '#__sportsmanagement_division:parent_id',
        '#__sportsmanagement_match:division_id',
        '#__sportsmanagement_project_team:division_id',
        '#__sportsmanagement_project_team_division:division_id',
        '#__sportsmanagement_treeto:division_id',
    ], 'Dependent division relationships not all checked.');
    $model->deleted = [];
    $ids = [1, 9];
    $db->results = [[1]];
    expectDivision(!$model->delete($ids) && !$model->deleted, 'Foreign project ID caused partial deletion.');
    for ($i = 0; $i < 5; ++$i) {
        $ids = [1];
        $db->results = array_merge([[1]], array_fill(0, $i, null), [1]);
        expectDivision(!$model->delete($ids) && !$model->deleted && $model->error === 'COM_SPORTSMANAGEMENT_DIVISION_IN_USE', 'Linked division was not refused.');
    }
    foreach ([[0], [['1']], ['1junk'], []] as $ids) {
        expectDivision(!$model->delete($ids) && !$model->deleted, 'Malformed division selection was accepted.');
    }
    $ids = [1];
    $app->user->allowed = false;
    expectDivision(!$model->delete($ids) && !$model->deleted, 'Model deletion bypassed ACL.');
    expectDivision(!$db->results, 'Unconsumed database fixtures.');
    // Unassign preserves records, scopes every update to the selected project,
    // and rejects invalid IDs or references from another project.
    $app->user->editAllowed = true;
    $db->queries = [];
    $db->results = [[1, 2], null, null, null, null, null];
    expectDivision($model->unassign([1, '02'], 7) && $db->commits === 1 && $db->writes === 5,
        'Valid unassignment failed.');
    $updates = array_slice($db->queries, 1, 5);
    expectDivision(array_map(static fn ($q) => $q->set, $updates) === [
        'parent_id = NULL', 'division_id = 0', 'division_id = 0', 'division_id = NULL', 'division_id = 0'
    ], 'Unassign must retain records and group-specific points.');
    foreach ($updates as $query) {
        expectDivision($query->params === [':projectId' => 7] && $query->ids === [1, 2], 'Unscoped unassignment update.');
    }
    expectDivision(str_contains(implode(' ', $updates[1]->conditions), '#__sportsmanagement_round'), 'Match project scope missing.');
    $db->results = [[1]];
    expectDivision(!$model->unassign([1, 2], 7) && $db->writes === 5 && $db->rollbacks === 1,
        'Foreign group selection must be refused before writes.');
    $db->results = [[1], 1];
    expectDivision(!$model->unassign([1], 7) && $db->rollbacks === 2, 'Remaining foreign reference must roll back.');
    $app->user->editAllowed = false;
    expectDivision(!$model->unassign([1], 7) && !$db->results, 'Unassignment bypassed ACL.');
    $panel = file_get_contents($root . '/admin/tmpl/project/panel.php');
    expectDivision(str_contains($panel, "[true, 'index.php?option=com_sportsmanagement&view=divisions&pid='"), 'Groups shortcut must always be visible.');
    echo "Native division delete toolbar, ACL, project scope and dependency checks passed.\n";
}
