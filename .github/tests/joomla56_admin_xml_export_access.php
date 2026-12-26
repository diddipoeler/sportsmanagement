<?php
/**
 * Joomla 5/6 administrator XML export ACL and strict project target regression.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryInterface {}
    interface MVCFactoryServiceInterface { public function getMVCFactory(): object; }
}
namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {
        public function isClient($name): bool;
        public function bootComponent(string $component): object;
    }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; }
}
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {
        public function __construct($config = [], ?\Joomla\CMS\MVC\Factory\MVCFactoryInterface $factory = null) {}
        private ?\Joomla\Database\DatabaseInterface $database = null;
        /** Retain the selected connection as Joomla's model does. */
        public function setDatabase(\Joomla\Database\DatabaseInterface $database): void { $this->database = $database; }
        /** Provide a distinct local Joomla connection before JSM selection. */
        public function getDatabase(): \Joomla\Database\DatabaseInterface { return $this->database ??= new \ExportDb(); }
    }
}
namespace Joomla\CMS\Filter {
    class OutputFilter {
        public static function stringURLSafe(string $name): string {
            return preg_replace('/[^a-z0-9-]+/', '-', strtolower($name));
        }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $message): string { return $message; }
    }
}
namespace Joomla\CMS\Router {
    class Route {
        public static function _(string $url, bool $enabled = true): string { return $url; }
    }
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {
        protected object $app;
        public ?array $redirect = null;
        public function setTestApp(object $app): void { $this->app = $app; }
        protected function setRedirect(string $url, string $message = '', string $type = 'message'): void {
            $this->redirect = ['url' => $url, 'message' => $message, 'type' => $type];
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static object $app;
        public static function resolve(): object { return self::$app; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class SportsManagementDatabaseResolver {
        public static ?\ExportDb $db = null;
        public function resolve(mixed $selector = null, ?\Joomla\Database\DatabaseInterface $fallback = null): \Joomla\Database\DatabaseInterface {
            if ($selector !== null || !$fallback instanceof \ExportDb) { throw new \RuntimeException('Expected component selection with injected metadata database.'); }
            return self::$db ??= new \ExportDb();
        }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_ADMINISTRATOR', sys_get_temp_dir());
    class ExportDb implements \Joomla\Database\DatabaseInterface {
        public function createQuery(): object { return new \stdClass(); }
    }
    class ExportApp implements \Joomla\CMS\Application\CMSApplicationInterface {
        public object $identity;
        public object $input;
        public int $modelLoads = 0;
        public ?object $model = null;
        public function __construct() {
            $this->identity = new class {
                public bool $manage = false;
                public function authorise(string $action, string $asset): bool {
                    return $this->manage && $action === 'core.manage'
                        && $asset === 'com_sportsmanagement';
                }
            };
            $this->input = new class {
                public mixed $pid = 7;
                public function get(string $key, mixed $fallback = null, string $filter = ''): mixed {
                    return $key === 'pid' ? $this->pid : $fallback;
                }
                public function getInt(string $key, int $fallback = 0): int {
                    return $key === 'pid' ? (int) $this->pid : $fallback;
                }
                public function getCmd(string $key, string $fallback = ''): string { return $fallback; }
            };
        }
        public function getIdentity(): object { return $this->identity; }
        public function getInput(): object { return $this->input; }
        public function isClient($name): bool { return $name === 'administrator'; }
        public function bootComponent(string $component): object {
            if ($component !== 'com_sportsmanagement') { throw new \RuntimeException('Unexpected component.'); }
            return new class($this) implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
                public function __construct(private ExportApp $app) {}
                public function getMVCFactory(): object {
                    return new class($this->app) {
                        public function __construct(private ExportApp $app) {}
                        public function createModel(string $name, string $section, array $options): object {
                            if ([$name, $section, $options] !== ['Jlxmlexports', 'Administrator', ['ignore_request' => true]]) {
                                throw new \RuntimeException('XML export model creation options changed.');
                            }
                            ++$this->app->modelLoads;
                            return $this->app->model;
                        }
                    };
                }
            };
        }
    }

    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/src/Model/XmlExportModelTrait.php';
    require_once $root . '/admin/src/Model/JlxmlexportsModel.php';
    require_once $root . '/admin/src/Legacy/LegacyModelAliases.php';
    \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyModelAliases::loadSpecialBridge('JlxmlexportsModel', 'sportsmanagementModelJLXMLExports');
    if (!is_a('sportsmanagementModelJLXMLExports', \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlexportsModel::class, true)) {
        throw new \RuntimeException('Legacy export model is not a native alias.');
    }

    /** Test the real native model ACL before entering the export operation. */
    class ExportAccessModel extends \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlexportsModel {
        public int $exports = 0;
        /** Count authorized export calls without streaming a response. */
        protected function exportSelectedProject() {
            ++$this->exports;
            return true;
        }
    }
    require_once $root . '/admin/src/Service/AdministratorModelFactory.php';
    require_once $root . '/admin/src/Controller/JlxmlexportsController.php';

    $app = new ExportApp();
    \Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver::$app = $app;
    $app->model = new ExportAccessModel();
    $legacy = new \sportsmanagementModelJLXMLExports();
    $metadata = (new \ReflectionProperty(\Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlexportsModel::class, 'exportMetadataDatabase'))->getValue($app->model);
    if (!$metadata instanceof ExportDb || $metadata === $app->model->getDatabase() || $app->model->getDatabase() !== \Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver::$db) {
        throw new \RuntimeException('Native model did not preserve the separate local metadata connection.');
    }
    $controller = new \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlxmlexportsController();
    $controller->setTestApp($app);

    foreach ([
        static fn() => $controller->export(),
        static fn() => $app->model->exportData(),
        static fn() => $legacy->exportData(),
    ] as $action) {
        try {
            $action();
            throw new \RuntimeException('XML export was allowed without component management rights.');
        } catch (\RuntimeException $error) {
            if ($error->getCode() !== 403) { throw $error; }
        }
    }

    if ($app->modelLoads !== 0 || $app->model->exports !== 0
        || $controller->redirect !== null) {
        throw new \RuntimeException('Unauthorized XML export accessed project data.');
    }

    $app->identity->manage = true;
    foreach ([
        0, -1, '7junk', '07', '999999999999999999999', [7], true, '',
    ] as $bad) {
        $app->input->pid = $bad;
        try {
            $controller->export();
            throw new \RuntimeException('Malformed export project identifier was accepted.');
        } catch (\UnexpectedValueException $error) {
            if ($error->getCode() !== 400) { throw $error; }
        }
        if ($app->modelLoads !== 0 || $app->model->exports !== 0) {
            throw new \RuntimeException('Malformed export target loaded project data.');
        }
    }

    $app->input->pid = '7';
    $validModel = $app->model;
    $app->model = new \Joomla\CMS\MVC\Model\BaseDatabaseModel();
    try {
        $controller->export();
        throw new \LogicException('Unrelated export model was accepted.');
    } catch (\RuntimeException $error) {
        if ($error->getCode() !== 500) { throw $error; }
    }
    if ($controller->redirect !== null || $validModel->exports !== 0) {
        throw new \RuntimeException('Wrong model caused an export or redirect.');
    }
    $app->model = $validModel;
    $app->modelLoads = 0;
    if ($controller->export() !== true || $app->modelLoads !== 1
        || $app->model->exports !== 1
        || !str_contains((string) $controller->redirect['url'], 'pid=7')) {
        throw new \RuntimeException('Authorized administrator XML export no longer works.');
    }

    echo "Joomla 5/6 administrator XML export ACL and IDs OK\n";
}
