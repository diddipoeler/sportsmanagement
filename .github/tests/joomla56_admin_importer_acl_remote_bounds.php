<?php
/**
 * Joomla 5/6 administrator importer permission and remote payload regression.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {
        /** Identify the active client. */
        public function isClient(string $name): bool;
        /** Boot the component. */
        public function bootComponent(string $component): object;
    }
}
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {
        /** Return the component model factory. */
        public function getMVCFactory(): object;
    }
}
namespace Joomla\CMS\MVC\Model { class BaseDatabaseModel {} }
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        public const NOTICE = 200;
        public const WARNING = 300;
        public static function add(string $message, int $severity, string $category): void {}
    }
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {
        protected object $app;
        protected object $input;
        public bool $validToken = true;
        public ?array $redirect = null;
        public function __construct($config = [], $factory = null, $app = null, $input = null) {}
        public function setTestApp(object $app): void {
            $this->app = $app;
            $this->input = $app->getInput();
        }
        protected function registerTask(string $task, string $handler): void {}
        public string $task = 'select';
        protected function getTask(): string { return $this->task; }
        protected function checkToken(): void {
            if (!$this->validToken) { throw new \RuntimeException('Invalid CSRF token', 403); }
        }
        protected function setRedirect(string $url, string $message = '', string $type = 'message'): void {
            $this->redirect = ['url' => $url, 'message' => $message, 'type' => $type];
        }
        public function display($cacheable = false, $urlparams = []) { return true; }
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper {
        public static string $reportFiles = '0';

        /**
         * Supply component configuration without booting the real Joomla application.
         * @param string $component Component option.
         * @return object Registry-like configuration fixture.
         */
        public static function getParams(string $component): object {
            return new class {
                /**
                 * Resolve the optional XML report storage setting.
                 * @param string $name Parameter name.
                 * @param mixed $default Default parameter value.
                 * @return mixed Configured value or default.
                 */
                public function get(string $name, mixed $default = null): mixed {
                    return $name === 'backend_xmlimport_report_files' ? ComponentHelper::$reportFiles : $default;
                }
            };
        }
    }
}
namespace Joomla\Registry {
    class Registry {
        public function __construct(array $values = []) {}
    }
}
namespace Joomla\Http {
    class HttpFactory {
        public static string $body = 'sample';
        public static int $code = 200;
        public static function getHttp(object $options, array $transports): object {
            return new class {
                public function get(string $url): object {
                    return (object) ['code' => HttpFactory::$code, 'body' => HttpFactory::$body];
                }
            };
        }
    }
}
namespace Joomla\Archive { class Archive {} }
namespace Joomla\Filesystem {
    class File {
        public static int $writes = 0;
        public static function exists(string $path): bool { return false; }
        public static function write(string $path, string $contents): bool {
            ++self::$writes;
            return file_put_contents($path, $contents) !== false;
        }
        public static function makeSafe(string $value): string { return $value; }
    }
    class Folder {}
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class ImportModelStub extends \Joomla\CMS\MVC\Model\BaseDatabaseModel {
        public int $loads = 0;
        public function getData(...$args): void { ++$this->loads; }
    }
    class JlextdbbimportModel extends ImportModelStub {}
    class JlextlmoimportsModel extends ImportModelStub {}
    class JlextdfbnetplayerimportModel extends ImportModelStub {}
    class JlextprofleagimportModel extends ImportModelStub {}
    class JlextsisimportModel extends ImportModelStub {}
    class JlxmlimportModel extends ImportModelStub {
        public int $updates = 0;
        public int $imports = 0;
        /** Simulate a project or standalone import and retain its invocation count. */
        public function importData(array $post): array { ++$this->imports; return ['Import report' => 'imported']; }
        /** Simulate the score update and return a report for the view. */
        public function getDataUpdate(): array { ++$this->updates; return ['Update match data:' => 'updated']; }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_SITE', sys_get_temp_dir() . '/jsm-import-fixture-' . bin2hex(random_bytes(8)));
    mkdir(JPATH_SITE . '/tmp', 0700, true);
    register_shutdown_function(static function (): void {
        foreach (glob(JPATH_SITE . '/tmp/*') ?: [] as $file) { @unlink($file); }
        @rmdir(JPATH_SITE . '/tmp');
        @rmdir(JPATH_SITE);
    });
    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/src/Service/AdministratorModelFactory.php';
    require_once $root . '/admin/src/Service/XmlImportStagingFile.php';
    require_once $root . '/admin/src/Service/XmlImportReportFile.php';
    require_once $root . '/admin/src/Service/XmlImportReportState.php';
    foreach ([
        'JlextdbbimportController',
        'JlextlmoimportsController',
        'JlextdfbnetplayerimportController',
        'JlextprofleagimportController',
        'JlextsisimportController',
        'JlxmlimportController',
    ] as $file) {
        require_once $root . '/admin/src/Controller/' . $file . '.php';
    }

    class ImportInput {
        public object $post;
        public object $files;
        public array $sets = [];
        public int $remoteProject = 0;
        public function __construct() {
            $this->post = new class {
                public array $values = [];
                public function getArray(): array { return $this->values; }
            };
            $this->files = new class {
                public function get(string $name, mixed $fallback = []): mixed { return $fallback; }
            };
        }
        public function getCmd(string $name, string $fallback = ''): string {
            return $name === 'option' ? 'com_content' : $fallback;
        }
        public function getInt(string $name, int $default = 0): int { return $name === 'projektfussballineuropa' ? $this->remoteProject : $default; }
        public function getString(string $name, string $default = ''): string { return $default; }
        public function set(string $name, mixed $value): void { $this->sets[$name] = $value; }
    }
    class ImportApp implements \Joomla\CMS\Application\CMSApplicationInterface {
        public ImportInput $input;
        public object $identity;
        public int $stateWrites = 0;
        public array $state = [];
        public int $modelCreates = 0;
        public bool $failModelCreation = false;
        public bool $administratorClient = true;
        public array $models = [];
        public function __construct() {
            $this->input = new ImportInput();
            $this->identity = new class {
                public bool $admin = false;
                public function authorise(string $permission, string $asset): bool {
                    return $this->admin
                        && $permission === 'core.admin'
                        && $asset === 'com_sportsmanagement';
                }
            };
        }
        public function getIdentity(): object { return $this->identity; }
        public function getInput(): ImportInput { return $this->input; }
        public function setUserState(string $key, mixed $value): void { ++$this->stateWrites; $this->state[$key] = $value; }
        /** Read the fixture session state with a default. */
        public function getUserState(string $key, mixed $default = null): mixed { return $this->state[$key] ?? $default; }
        public function enqueueMessage(string $message, string $level): void {}
        /** Report the active Joomla test client. */
        public function isClient(string $name): bool { return $this->administratorClient && $name === 'administrator'; }
        public function bootComponent(string $component): object {
            if ($component !== 'com_sportsmanagement') {
                throw new \RuntimeException('Unexpected import component.');
            }
            return new class($this) implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
                public function __construct(private ImportApp $app) {}
                public function getMVCFactory(): object {
                    return new class($this->app) {
                        public function __construct(private ImportApp $app) {}
                        public function createModel(string $name, string $prefix, array $config): object {
                            if ($prefix !== 'Administrator' || $config !== ['ignore_request' => true]) {
                                throw new \RuntimeException('Import model factory configuration changed.');
                            }
                            ++$this->app->modelCreates;
                            if ($this->app->failModelCreation) {
                                throw new \RuntimeException('Private model failure fixture');
                            }
                            $type = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\' . $name . 'Model';
                            return $this->app->models[$name] ??= new $type();
                        }
                    };
                }
            };
        }
    }

    $controllers = [
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextdbbimportController::class,
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextlmoimportsController::class,
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextdfbnetplayerimportController::class,
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextprofleagimportController::class,
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextsisimportController::class,
        \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlxmlimportController::class,
    ];

    foreach ($controllers as $controllerType) {
        $app = new ImportApp();
        $controller = new $controllerType();
        $controller->setTestApp($app);
        try {
            $controller->save();
            throw new \RuntimeException($controllerType . ' accepted a non-admin importer write.');
        } catch (\RuntimeException $e) {
            if ($e->getCode() !== 403) { throw $e; }
        }
        if ($app->stateWrites !== 0 || $app->modelCreates !== 0
            || $controller->redirect !== null) {
            throw new \RuntimeException($controllerType . ' processed import state before ACL.');
        }

        $controller->validToken = false;
        $app->identity->admin = true;
        try {
            $controller->save();
            throw new \RuntimeException($controllerType . ' accepted a missing CSRF token.');
        } catch (\RuntimeException $e) {
            if ($e->getCode() !== 403) { throw $e; }
        }

        $controller->validToken = true;
        $result = $controller->save();
        if (str_contains($controllerType, 'profleagimport')) {
            if ($result !== false || $app->modelCreates !== 0) {
                throw new \RuntimeException('ProfiLeague controller accepted nonexistent import file.');
            }
        } elseif ($result !== true || $controller->redirect === null
            || !str_contains($controller->redirect['url'], 'option=com_sportsmanagement')
            || str_contains($controller->redirect['url'], 'option=com_content')) {
            throw new \RuntimeException($controllerType . ' failed allowed import/redirect routing.');
        }
    }

    // The shared factory may not load an importer for a frontend request or accept a foreign model.
    $factory = \Diddipoeler\Component\SportsManagement\Administrator\Service\AdministratorModelFactory::class;
    $modelClass = \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextdbbimportModel::class;
    $foreignApp = new ImportApp();
    $foreignApp->administratorClient = false;
    try {
        $factory::create($foreignApp, $modelClass);
        throw new \LogicException('Import factory accepted a frontend client.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 500 || $foreignApp->modelCreates !== 0) { throw $error; }
    }
    $foreignApp->administratorClient = true;
    $foreignApp->models['Jlextdbbimport'] = new \stdClass();
    try {
        $factory::create($foreignApp, $modelClass);
        throw new \LogicException('Import factory accepted an unrelated model.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 500) { throw $error; }
    }

    $xmlApp = new ImportApp();
    $xml = new \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlxmlimportController();
    $xml->setTestApp($xmlApp);

    try {
        $xml->select();
        throw new \RuntimeException('Unprivileged XML import selection was accepted.');
    } catch (\RuntimeException $e) {
        if ($e->getCode() !== 403) { throw $e; }
    }
    if ($xmlApp->stateWrites !== 0 || $xmlApp->input->sets !== []) {
        throw new \RuntimeException('Unprivileged XML import selection changed Joomla state.');
    }
    $xmlApp->identity->admin = true;
    if ($xml->select() !== true || $xmlApp->stateWrites !== 2) {
        throw new \RuntimeException('Authorized XML import selection no longer works.');
    }

    // A remote export can be legitimate yet unexpectedly huge.
    // Do not write the payload into the Joomla temp import file.
    \Joomla\Http\HttpFactory::$body = str_repeat('x', 25 * 1024 * 1024 + 1);
    $fetch = new \ReflectionMethod($xml, 'downloadRemoteImport');
    $written = \Joomla\Filesystem\File::$writes;
    if ($fetch->invoke($xml, 3, false) !== false
        || \Joomla\Filesystem\File::$writes !== $written) {
        throw new \RuntimeException('Oversized remote JLG payload was persisted.');
    }

    \Joomla\Http\HttpFactory::$body = 'valid import';
    if ($fetch->invoke($xml, 3, false) !== true
        || \Joomla\Filesystem\File::$writes !== $written + 1) {
        throw new \RuntimeException('Small remote JLG imports stopped working.');
    }
    // A result update requires a fresh source and executes in save only.
    $xmlApp = new ImportApp();
    $xmlApp->identity->admin = true;
    $xmlApp->input->post->values = ['importupdate' => 1];
    $xml->setTestApp($xmlApp);
    $xmlApp->state['com_sportsmanagementuploadArray'] = ['name' => 'stale.xml', 'tmp_name' => '/private/fixture'];
    if ($xml->save() !== false || $xmlApp->modelCreates !== 0 || $xmlApp->state['com_sportsmanagementuploadArray'] !== []) {
        throw new \RuntimeException('Result update reused a stale import source or metadata.');
    }
    $xmlApp->input->remoteProject = 3;
    \Joomla\Http\HttpFactory::$code = 500;
    if ($xml->save() !== false || $xmlApp->modelCreates !== 0) {
        throw new \RuntimeException('Failed download reached result writer.');
    }
    \Joomla\Http\HttpFactory::$code = 200;
    if ($xml->save() !== true || $xmlApp->models['Jlxmlimport']->updates !== 1
        || $xmlApp->state['com_sportsmanagementuploadArray'] !== []
        || $xmlApp->state['com_sportsmanagement.xmlResultUpdateReport'] !== ['Update match data:' => 'updated']
        || !str_contains($xml->redirect['url'], 'jlxmlimport.update')) {
        throw new \RuntimeException('Authorised result update did not store its report before redirect.');
    }
    $xml->display();
    $xml->display();
    if ($xmlApp->models['Jlxmlimport']->updates !== 1) {
        throw new \RuntimeException('Display repeated a result update.');
    }
    // Guard the native view itself against a future regression to write-on-render.
    $view = file_get_contents($root . '/admin/src/View/Jlxmlimports/HtmlView.php');
    if (!str_contains($view, "XmlImportReportState::read(\$app, 'update'")
        || str_contains($view, '->getDataUpdate()')) {
        throw new \RuntimeException('Result view no longer reads only the stored report.');
    }

    // A project/standalone import requires explicit permission, token and staging.
    $xmlApp = new ImportApp();
    $xml->setTestApp($xmlApp);
    try {
        $xml->insert();
        throw new \RuntimeException('Unauthorised XML import was accepted.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 403) { throw $error; }
    }
    $xmlApp->identity->admin = true;
    $xml->validToken = false;
    try {
        $xml->insert();
        throw new \RuntimeException('Tokenless XML import was accepted.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 403) { throw $error; }
    }
    $xml->validToken = true;
    if ($xml->insert() !== false || $xmlApp->modelCreates !== 0) {
        throw new \RuntimeException('Unstaged import reached the model.');
    }
    $xmlApp->input->remoteProject = 3;
    if (!$xml->save() || !$xmlApp->state['com_sportsmanagement.xmlImportReady']) {
        throw new \RuntimeException('Successful staging did not enable the import.');
    }
    $staging = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportStagingFile::class;
    $oldToken = $staging::formToken($xmlApp);
    $oldPath = $staging::readable($xmlApp);
    $xmlApp->input->remoteProject = 4;
    if (!$xml->save()) {
        throw new \RuntimeException('Replacement staging failed.');
    }
    $sourceDisplay = $xmlApp->state['com_sportsmanagementuploadArray'];
    if (array_keys($sourceDisplay) !== ['name'] || !str_contains($sourceDisplay['name'], '&p=4&')) {
        throw new \RuntimeException('Remote staging retained unexpected source metadata.');
    }
    $newToken = $staging::formToken($xmlApp);
    $newPath = $staging::readable($xmlApp);
    if ($oldToken === null || $newToken === null || $oldToken === $newToken
        || $oldPath === $newPath || file_exists($oldPath)) {
        throw new \RuntimeException('New source did not receive a new form identity.');
    }
    foreach ([null, '', [], str_repeat('0', 64), $oldToken] as $invalidToken) {
        $xmlApp->input->post->values = ['importProject' => 1, 'xmlImportToken' => $invalidToken];
        if ($xml->insert() !== false || $xmlApp->modelCreates !== 0
            || !$xmlApp->state['com_sportsmanagement.xmlImportReady']
            || $staging::readable($xmlApp) !== $newPath
            || $xmlApp->state['com_sportsmanagementuploadArray'] !== $sourceDisplay) {
            throw new \RuntimeException('Stale or malformed form consumed a newer source.');
        }
    }
    touch($newPath, time() - 49 * 3600);
    $xmlApp->input->post->values = ['importProject' => 1, 'xmlImportToken' => $newToken];
    if ($xml->insert() !== false || $xmlApp->modelCreates !== 0) {
        throw new \RuntimeException('Expired form reached the database writer.');
    }
    // A new staging request is required after expiry.
    $xmlApp->input->post->values = [];
    if (!$xml->save()) {
        throw new \RuntimeException('Restaging after expiry failed.');
    }
    $xmlApp->input->post->values = ['importProject' => 1, 'secretFixture' => 'not persisted',
        'xmlImportToken' => $staging::formToken($xmlApp)];
    if (!$xml->insert() || $xmlApp->models['Jlxmlimport']->imports !== 1
        || $xmlApp->state['com_sportsmanagement.xmlImportReady'] !== false
        || $xmlApp->state['com_sportsmanagementuploadArray'] !== []
        || $xmlApp->state['com_sportsmanagement.xmlImportReport']['messages'] !== ['Import report' => 'imported']
        || str_contains(serialize($xmlApp->state), 'not persisted')
        || !str_contains($xml->redirect['url'], 'jlxmlimport.info')) {
        throw new \RuntimeException('Import did not consume staging or store a read-only report.');
    }
    $xml->task = 'info';
    $xml->display();
    $xml->display();
    if ($xml->insert() !== false || $xmlApp->models['Jlxmlimport']->imports !== 1
        || $xmlApp->input->sets['layout'] !== 'info') {
        throw new \RuntimeException('Import replay or report display repeated a write.');
    }
    if (!str_contains($view, "XmlImportReportState::read(\$app, 'import'")
        || str_contains($view, '->importData(')) {
        throw new \RuntimeException('Full import view is not read-only.');
    }

    // Model construction and writer failures must consume the staged source.
    foreach ([false, true] as $isUpdate) {
        foreach ([false, true] as $failCreation) {
            $failureApp = new ImportApp();
            $failureApp->identity->admin = true;
            $failureApp->input->remoteProject = 3;
            $xml->setTestApp($failureApp);
            $failureApp->failModelCreation = $failCreation;
            if (!$failCreation) {
                $failureApp->models['Jlxmlimport'] = new class extends \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel {
                    /** Simulate a failure while writing a full import. */
                    public function importData(array $post): array { throw new \RuntimeException('Private writer failure fixture'); }
                    /** Simulate a failure while updating results. */
                    public function getDataUpdate(): array { throw new \RuntimeException('Private writer failure fixture'); }
                };
            }
            $before = glob(JPATH_SITE . '/tmp/jsm-xml-*.jlg') ?: [];
            if ($isUpdate) {
                $failureApp->input->post->values = ['importupdate' => 1];
                $result = $xml->save();
            } else {
                if (!$xml->save()) {
                    throw new \RuntimeException('Failure fixture could not stage source.');
                }
                $failureApp->input->post->values = ['xmlImportToken' => $staging::formToken($failureApp)];
                $result = $xml->insert();
            }
            $after = glob(JPATH_SITE . '/tmp/jsm-xml-*.jlg') ?: [];
            if ($result !== false || $staging::path($failureApp) !== null
                || $failureApp->state['com_sportsmanagement.xmlImportReady'] !== false
                || $failureApp->state['com_sportsmanagementuploadArray'] !== []
                || \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportState::read($failureApp, 'import') !== []
                || \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportState::read($failureApp, 'update') !== []
                || $before !== $after
                || !str_contains($xml->redirect['url'], 'jlxmlimport.display')) {
                throw new \RuntimeException('Failed import retained staging or reported success.');
            }
        }
    }

    // Independent administrator sessions must not overwrite each other's source.
    $staging = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportStagingFile::class;
    $firstApp = new ImportApp();
    $secondApp = new ImportApp();
    $firstApp->identity->admin = $secondApp->identity->admin = true;
    $xml->setTestApp($firstApp);
    \Joomla\Http\HttpFactory::$body = 'first dataset';
    if (!$fetch->invoke($xml, 3, false)) { throw new \RuntimeException('First session staging failed.'); }
    $firstPath = $staging::readable($firstApp);
    $xml->setTestApp($secondApp);
    \Joomla\Http\HttpFactory::$body = 'second dataset';
    if (!$fetch->invoke($xml, 4, false)) { throw new \RuntimeException('Second session staging failed.'); }
    $secondPath = $staging::readable($secondApp);
    if ($firstPath === null || $secondPath === null || $firstPath === $secondPath
        || file_get_contents($firstPath) !== 'first dataset' || file_get_contents($secondPath) !== 'second dataset') {
        throw new \RuntimeException('Concurrent session sources were not isolated.');
    }
    \Joomla\Http\HttpFactory::$body = 'replacement';
    if (!$fetch->invoke($xml, 4, false) || file_exists($secondPath) || !file_exists($firstPath)) {
        throw new \RuntimeException('Replacing one session source affected another session.');
    }
    $replacement = $staging::readable($secondApp);
    $secondApp->state['com_sportsmanagement.xmlImportReady'] = true;
    $secondApp->state['com_sportsmanagementuploadArray'] = ['name' => 'replacement.xml'];
    $secondApp->input->post->values = ['xmlImportToken' => $staging::formToken($secondApp)];
    $xml->validToken = false;
    try {
        $xml->cancel();
        throw new \RuntimeException('Cancel accepted an invalid CSRF token.');
    } catch (\RuntimeException $e) {
        if ($e->getCode() !== 403) {
            throw $e;
        }
    }
    if ($staging::readable($secondApp) !== $replacement || !file_exists($replacement)) {
        throw new \RuntimeException('Invalid cancellation removed the staged source.');
    }
    $xml->validToken = true;
    foreach ([null, [], hash('sha256', basename($secondPath))] as $staleToken) {
        $secondApp->input->post->values = ['xmlImportToken' => $staleToken];
        if ($xml->cancel() !== false || $staging::readable($secondApp) !== $replacement
            || !$secondApp->state['com_sportsmanagement.xmlImportReady']
            || $secondApp->state['com_sportsmanagementuploadArray'] !== ['name' => 'replacement.xml']) {
            throw new \RuntimeException('Stale cancellation consumed the current source.');
        }
    }
    $secondApp->input->post->values = ['xmlImportToken' => $staging::formToken($secondApp)];
    if (!$xml->cancel() || $secondApp->state['com_sportsmanagement.xmlImportReady']
        || $secondApp->state['com_sportsmanagementuploadArray'] !== []) {
        throw new \RuntimeException('Current cancellation did not clear the ready flag.');
    }
    if ($staging::path($secondApp) !== null || file_exists($replacement) || !file_exists($firstPath)) {
        throw new \RuntimeException('Cancel removed a different session source.');
    }
    $secondApp->state['com_sportsmanagement.xmlImportFile'] = '../' . basename($firstPath);
    if ($staging::readable($secondApp) !== null) {
        throw new \RuntimeException('Unsafe session filename was accepted.');
    }
    $staging::discard($secondApp);
    $legacy = JPATH_SITE . '/tmp/sportsmanagement_import.jlg';
    file_put_contents($legacy, 'legacy');
    if ($staging::readable($secondApp) !== null || file_get_contents($legacy) !== 'legacy' || !file_exists($firstPath)) {
        throw new \RuntimeException('Missing source fell back to the shared legacy file.');
    }
    $staging::discard($firstApp);

    // Expiration applies only to dedicated staging files and respects live readers.
    $expiredApp = new ImportApp();
    $expired = $staging::allocate();
    file_put_contents($expired, '<root/>');
    if (!$staging::remember($expiredApp, $expired)) {
        throw new \RuntimeException('Cannot stage expiration fixture.');
    }
    $old = time() - 49 * 3600;
    touch($expired, $old);
    if ($staging::readable($expiredApp) !== null || $staging::loadXml($expiredApp) !== false) {
        throw new \RuntimeException('Expired import could be parsed.');
    }
    $locked = $staging::allocate();
    // allocate() also runs cleanup; create an expired file again for this scan.
    file_put_contents($locked, '<root/>');
    $oldFile = $staging::allocate();
    file_put_contents($oldFile, '<root/>');
    $fresh = $staging::allocate();
    file_put_contents($fresh, '<root/>');
    $link = JPATH_SITE . '/tmp/jsm-xml-' . str_repeat('a', 48) . '.jlg';
    $unrelated = JPATH_SITE . '/tmp/jsm-xml-invalid.jlg';
    file_put_contents($unrelated, 'unrelated');
    touch($legacy, $old);
    touch($unrelated, $old);
    touch($locked, $old);
    touch($oldFile, $old);
    $handle = fopen($locked, 'rb');
    if (!flock($handle, LOCK_EX)) {
        throw new \RuntimeException('Cannot lock expiration fixture.');
    }
    try {
        $linked = function_exists('symlink') && @symlink($legacy, $link);
        if ($staging::purgeExpired() !== 1 || file_exists($oldFile) || !file_exists($locked)
            || !file_exists($fresh) || !file_exists($legacy) || !file_exists($unrelated)
            || ($linked && !is_link($link))) {
            throw new \RuntimeException('Expiration cleanup crossed staging or lock boundaries.');
        }
    } finally {
        fclose($handle);
    }
    if ($staging::purgeExpired() !== 1 || file_exists($locked)) {
        throw new \RuntimeException('Previously locked expired file was not reclaimed.');
    }
    $freshApp = new ImportApp();
    if (!$staging::remember($freshApp, $fresh)) {
        throw new \RuntimeException('Cannot stage renewal fixture.');
    }
    touch($fresh, time() - 47 * 3600);
    if ($staging::loadXml($freshApp) === false) {
        throw new \RuntimeException('Valid XML staging failed to parse.');
    }
    clearstatcache(true, $fresh);
    if (filemtime($fresh) < time() - 10) {
        throw new \RuntimeException('Reading valid XML did not renew its inactivity deadline.');
    }
    $staging::discard($freshApp);
    if (file_exists($expired)) {
        throw new \RuntimeException('Allocation did not reclaim the expired session file.');
    }

    $nativeForm = file_get_contents($root . '/admin/tmpl/jlxmlimports/form.php');
    $legacyForm = file_get_contents($root . '/admin/views/jlxmlimports/tmpl/form.php');
    if (!str_contains($nativeForm, 'name="xmlImportToken"')
        || !str_contains($legacyForm, '/components/com_sportsmanagement/tmpl/jlxmlimports/form.php')) {
        throw new \RuntimeException('Import form omitted its native source identity or forwarding path.');
    }
    $legacyView = file_get_contents($root . '/admin/views/jlxmlimports/view.html.php');
    $nativeView = file_get_contents($root . '/admin/src/View/Jlxmlimports/HtmlView.php');
    if (!str_contains($legacyView, 'LegacyAdministratorViewAliases::load(')
        || str_contains($nativeView, '->getDataUpdate()') || str_contains($nativeView, '->importData(')
        || !str_contains($nativeView, 'XmlImportStagingFile::matchesForm')) {
        throw new \RuntimeException('Import view bypassed the native controller or source identity.');
    }

    // Exercise both configured file-backed report paths through the actual controller.
    $reportState = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportState::class;
    $fileApp = new ImportApp();
    $fileApp->identity->admin = true;
    $fileApp->input->remoteProject = 3;
    $xml->setTestApp($fileApp);
    \Joomla\CMS\Component\ComponentHelper::$reportFiles = '1';
    try {
        $fileApp->input->post->values = ['importupdate' => 1];
        if (!$xml->save()
            || !isset($fileApp->state['com_sportsmanagement.xmlResultUpdateReport']['__jsm_report_file'])
            || $reportState::read($fileApp, 'update') !== ['Update match data:' => 'updated']) {
            throw new \RuntimeException('Configured result report file storage failed.');
        }
        $fileApp->input->post->values = [];
        if (!$xml->save()) {
            throw new \RuntimeException('Configured file report import staging failed.');
        }
        $fileApp->input->post->values = ['importProject' => 1, 'xmlImportToken' => $staging::formToken($fileApp)];
        if (!$xml->insert()
            || !isset($fileApp->state['com_sportsmanagement.xmlImportReport']['__jsm_report_file'])
            || ($reportState::read($fileApp, 'import')['messages'] ?? []) !== ['Import report' => 'imported']
            || $reportState::read($fileApp, 'update') !== []) {
            throw new \RuntimeException('Configured full import report file storage failed.');
        }
    } finally {
        $reportState::clear($fileApp, 'import');
        $reportState::clear($fileApp, 'update');
        $staging::discard($fileApp);
        \Joomla\CMS\Component\ComponentHelper::$reportFiles = '0';
    }

    echo "Joomla 5/6 importer ACL, routing and remote payload guards OK\n";
}
