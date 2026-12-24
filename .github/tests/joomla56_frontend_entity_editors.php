<?php
/**
 * Regression coverage for native Joomla 5/6 club, person and team editing.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\Database { interface DatabaseInterface {} }
namespace Joomla\CMS\Language { class Text { public static function _($value) { return $value; } } }
namespace Joomla\CMS\Log {
    class Log { public const ERROR = 1; public static function add(...$args) {} }
}
namespace Joomla\CMS\MVC\Model {
    class AdminModel {
        public $db;
        public function __construct(...$args) {}
        protected function getDatabase() { return $this->db; }
        public function setError($message) {}
    }
}
namespace Joomla\CMS\MVC\Controller {
    class FormController {
        public $app, $input, $model, $redirect;
        public $task = 'apply';
        public bool $token = true;
        public int $modelCalls = 0;
        public function checkToken($method = 'post', $redirect = true) {
            if ($method !== 'post' || $redirect !== false) {
                throw new \LogicException('Expected explicit POST token handling.');
            }
            return $this->token;
        }
        public function getModel($name) { ++$this->modelCalls; return $this->model; }
        public function getTask() { return $this->task; }
        public function setRedirect(...$args) { $this->redirect = $args; }
        public function display() {}
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementSiteApplicationResolver {
        public static $application;
        public static function resolve() { return self::$application; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class TestTable {
        public static int $loads = 0, $stores = 0;
        public static array $record = [];
        public static $database;
        public array $data = [];
        public function __construct($db, $resolved) { self::$database = $db; if (!$resolved) { throw new \LogicException('Unexpected secondary database resolution.'); } }
        public function load($id) {
            ++self::$loads;
            if ($id !== 41) { return false; }
            $this->data = ['id' => 41, 'name' => 'Original', 'untouched' => 'retain', 'merge_teams' => '9'];
            return true;
        }
        public function bind($values) { $this->data = array_replace($this->data, $values); return true; }
        public function check() { return true; }
        public function store() { ++self::$stores; self::$record = $this->data; return true; }
        public function checkout($id) { return true; }
        public function getError() { return 'error'; }
    }
    class ClubTable extends TestTable {}
    class PersonTable extends TestTable {}
    class TeamTable extends TestTable {}
    class ProjectteamTable extends TestTable {
        public int $id = 0, $project_id = 8, $team_id = 51;
        public function load($id) {
            if (!parent::load($id)) { return false; }
            $this->id = $id;
            $this->data += ['project_id' => 8, 'team_id' => 51, 'notes' => 'previous', 'picture' => 'old'];
            return true;
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Table\TestTable;
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
    use Diddipoeler\Component\SportsManagement\Site\Service\FrontendEntityEditContext;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require_once $root . '/site/src/Service/SiteModelFactory.php';
    require_once $root . '/site/src/Service/FrontendEntityEditContext.php';

    function verify(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    function rejected(callable $action, int $code): void
    {
        try {
            $action();
        } catch (\RuntimeException $e) {
            verify($e->getCode() === $code, 'Unexpected editor rejection code: ' . $e->getCode());
            return;
        }
        throw new \LogicException('Invalid editor request accepted.');
    }

    class InputStub {
        public array $fields = [], $query = [];
        public string $method = 'POST';
        public object $post;
        public function __construct() {
            $this->post = new class($this) {
                public function __construct(private InputStub $input) {}
                public function getArray() { return $this->input->fields; }
            };
        }
        public function get($name, $default, $filter) {
            verify($filter === 'raw', 'Lossy request parsing');
            return $this->query[$name] ?? $default;
        }
        public function getMethod() { return $this->method; }
    }
    class Identity {
        public int $id = 17;
        public array $permissions = ['core.edit'];
        public function authorise($action, $asset) { return $asset === 'com_sportsmanagement' && in_array($action, $this->permissions, true); }
    }
    $input = new InputStub();
    $app = new class($input) implements \Joomla\CMS\Application\CMSApplicationInterface {
        public ?Identity $identity;
        public function __construct(public InputStub $input) { $this->identity = new Identity(); }
        public function getIdentity() { return $this->identity; }
        public function getInput() { return $this->input; }
    };
    $database = new class implements \Joomla\Database\DatabaseInterface {
        public bool $active = false, $failPicture = false;
        public int $rollbacks = 0, $commits = 0;
        public array $snapshot = [], $pictures = [];
        public function transactionStart() {
            $this->snapshot = [TestTable::$record, TestTable::$stores, $this->pictures];
            $this->active = true;
        }
        public function updateObject($table, $record, $key) {
            verify($this->active && $table === '#__sportsmanagement_season_team_id' && $key === 'id'
                && $record->id === 51, 'Picture write escaped the verified season team.');
            if ($this->failPicture) { return false; }
            $this->pictures[] = (array) $record;
            return true;
        }
        public function transactionCommit() { $this->active = false; ++$this->commits; }
        public function transactionRollback() {
            [TestTable::$record, TestTable::$stores, $this->pictures] = $this->snapshot;
            $this->active = false;
            ++$this->rollbacks;
        }
    };
    SportsManagementSiteApplicationResolver::$application = $app;

    foreach (['club', 'person', 'team'] as $entity) {
        require_once $root . '/site/src/Model/Edit' . $entity . 'Model.php';
        require_once $root . '/site/src/Controller/Edit' . $entity . 'Controller.php';
        $modelClass = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\Edit' . $entity . 'Model';
        $controllerClass = 'Diddipoeler\\Component\\SportsManagement\\Site\\Controller\\Edit' . $entity . 'Controller';
        $model = (new \ReflectionClass($modelClass))->newInstanceWithoutConstructor();
        $model->db = $database;
        $editor = new $controllerClass();
        $editor->app = $app;
        $editor->input = $input;
        $editor->model = $model;
        $input->query = [];
        $input->fields = ['id' => '0041', 'p' => 8, 'tid' => 41, 'ptid' => 19,
            'jform' => ['id' => 777, 'name' => 'Changed', 'empty' => '', 'zero' => 0]];
        $before = TestTable::$stores;
        $input->method = 'GET';
        rejected(fn () => $editor->save(), 403);
        if ($entity !== 'club') { rejected(fn () => $editor->submit(), 403); }
        $input->method = 'POST';
        $editor->token = false;
        rejected(fn () => $editor->save(), 403);
        $editor->token = true;
        $app->identity = null;
        rejected(fn () => $editor->save(), 403);
        $app->identity = new Identity();
        $app->identity->id = 0;
        rejected(fn () => $editor->save(), 403);
        $app->identity->id = 17;
        $app->identity->permissions = [];
        rejected(fn () => $editor->save(), 403);
        $app->identity->permissions = ['core.edit'];
        $input->query['cfg_which_database'] = 1;
        rejected(fn () => $editor->save(), 403);
        $input->query['cfg_which_database'] = '1garbage';
        rejected(fn () => $editor->save(), 400);
        $input->query = [];
        $input->fields['cfg_which_database'] = 1;
        rejected(fn () => $editor->save(), 403);
        $input->fields['cfg_which_database'] = [];
        rejected(fn () => $editor->save(), 400);
        $input->fields['cfg_which_database'] = '00';
        verify($editor->modelCalls === 0 && TestTable::$stores === $before, 'Rejected request reached persistence.');

        foreach (['41garbage', [], true, 0, '999999999999999999999999'] as $invalid) {
            $input->fields['id'] = $invalid;
            $loads = TestTable::$loads;
            verify(!$editor->save() && TestTable::$loads === $loads, 'Invalid record reached table.');
        }
        $input->fields['id'] = 999;
        verify(!$editor->save() && TestTable::$stores === $before, 'Missing existing record was created.');
        $input->fields['id'] = '0041';
        if ($entity === 'club') {
            $app->identity->permissions = ['club.edit'];
        }
        verify($editor->apply() && TestTable::$stores === $before + 1
            && TestTable::$database === $database && $model->getSportsManagementDatabase() === $database
            && TestTable::$record['id'] === 41 && TestTable::$record['name'] === 'Changed'
            && TestTable::$record['untouched'] === 'retain' && TestTable::$record['merge_teams'] === '9'
            && TestTable::$record['empty'] === '' && TestTable::$record['zero'] === 0
            && str_contains($editor->redirect[0], 'id=41'), 'Existing record or redirect context was not preserved.');
        $app->identity->permissions = ['core.edit'];

        // Direct view requests must share the same authorization boundary.
        $view = file_get_contents($root . '/site/src/View/Edit' . $entity . '/HtmlView.php');
        verify(strpos($view, 'FrontendEntityEditContext::assertAccess(') < strpos($view, '$this->getModel()'),
            'Frontend view must authorize before model loading.');
    }

    require_once $root . '/site/src/Model/EditprojectteamModel.php';
    require_once $root . '/site/src/Controller/EditprojectteamController.php';
    $projectModel = new \Diddipoeler\Component\SportsManagement\Site\Model\EditprojectteamModel();
    $projectModel->db = $database;
    $editor = new \Diddipoeler\Component\SportsManagement\Site\Controller\EditprojectteamController();
    $editor->app = $app;
    $editor->input = $input;
    $editor->model = $projectModel;
    $input->query = [];
    $input->fields = ['id' => 41, 'ptid' => 41, 'p' => 8, 'tid' => 71,
        'jform' => ['project_id' => 99, 'team_id' => 98, 'id' => 777, 'notes' => '', 'picture' => 'new']];
    $context = $input->fields;
    $before = TestTable::$stores;
    $input->method = 'GET';
    rejected(fn () => $editor->save(), 403);
    rejected(fn () => $editor->submit(), 403);
    $input->method = 'POST';
    $editor->token = false;
    rejected(fn () => $editor->save(), 403);
    $editor->token = true;
    $input->fields['cfg_which_database'] = 1;
    rejected(fn () => $editor->save(), 403);
    $input->fields = $context;
    $input->fields['ptid'] = 99;
    verify(!$editor->save() && str_contains($editor->redirect[0], '&ptid=41'), 'Conflicting project-team redirect escaped the record.');
    $input->fields = $context;
    $input->fields['p'] = 9;
    verify(!$editor->save() && TestTable::$stores === $before, 'Wrong project changed a team.');
    $input->fields = $context;
    $database->failPicture = true;
    $recordBefore = TestTable::$record;
    verify(!$editor->save() && $database->rollbacks === 1 && TestTable::$record === $recordBefore
        && TestTable::$stores === $before, 'Picture mirror failure did not roll back the project-team write.');
    $database->failPicture = false;
    verify($editor->apply() && $database->commits === 1 && TestTable::$stores === $before + 1
        && TestTable::$record['id'] === 41 && TestTable::$record['project_id'] === 8
        && TestTable::$record['team_id'] === 51 && TestTable::$record['notes'] === ''
        && TestTable::$record['picture'] === 'new' && $database->pictures === [['id' => 51, 'picture' => 'new']],
        'Native project-team save lost authoritative relation or editable values.');
    $view = file_get_contents($root . '/site/src/View/Editprojectteam/HtmlView.php');
    verify(str_contains($view, 'FrontendEntityEditContext::assertAccess(')
        && str_contains($view, '$item->project_id'), 'Project-team view lost local/project authorization.');

    foreach (['person', 'team', 'projectteam', 'match'] as $entity) {
        $path = '/forms/edit' . $entity . '.xml';
        $native = file_get_contents($root . '/site' . $path);
        verify(is_string($native) && !file_exists($root . '/site/models' . $path)
            && str_contains($native, 'addfieldprefix="Diddipoeler\\Component\\SportsManagement\\Administrator\\Field"')
            && !str_contains($native, 'addfieldpath=') && !str_contains($native, 'addrulepath=')
            && simplexml_load_string($native) !== false, 'Native form is invalid or retired copy still exists.');
        $model = file_get_contents($root . '/site/src/Model/Edit' . $entity . 'Model.php');
        verify(str_contains($model, '/components/com_sportsmanagement/forms')
            && !str_contains($model, '/components/com_sportsmanagement/models/forms'), 'Editor still uses legacy form directory.');
    }

    $sample = file_get_contents($root . '/site/forms/updsportsmanagement.xml');
    $sampleModel = file_get_contents($root . '/site/src/Model/UpdsportsmanagementModel.php');
    verify(is_string($sample) && !file_exists($root . '/site/models/forms/updsportsmanagement.xml')
        && simplexml_load_string($sample) !== false
        && str_contains($sampleModel, "FormHelper::addFormPath(JPATH_SITE . '/components/com_sportsmanagement/forms')")
        && !str_contains($sampleModel, '/components/com_sportsmanagement/models/forms'),
        'Sample update form is not discoverable from the native site location.');

    $manifest = simplexml_load_file($root . '/sportsmanagement.xml');
    $folders = $manifest->xpath('/extension/files/folder');
    verify(in_array('forms', array_map(static fn ($folder) => (string) $folder, $folders), true), 'Native frontend forms not in manifest.');
    echo "Native entity editor access, existing-row persistence, form paths and redirect context OK.\n";
}
