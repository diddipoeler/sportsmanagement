<?php
/**
 * Verify country deletion authorization and toolbar visibility.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = true;
        /** Accept only an explicitly valid POST token in the fixture. */
        public static function checkToken($method): bool { return $method === 'post' && self::$valid; }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        /** Return the requested language key in the isolated test. */
        public static function _($key): string { return $key; }
    }
}
namespace Joomla\CMS\MVC\Controller {
    class AdminController {
        public $app;
        public int $deletions = 0;
        /** Record delegation to the standard Joomla deletion workflow. */
        public function delete() { ++$this->deletions; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class JlextcountriesModel {
        /** Return empty list data for the toolbar test. */
        public function getItems(): array { return []; }
        /** Return the pagination fixture. */
        public function getPagination(): array { return []; }
        /** Return the state fixture. */
        public function getState(): array { return []; }
        /** Return no model errors. */
        public function getErrors(): array { return []; }
    }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {
        /** Supply harmless empty list data for toolbar rendering. */
        public function getModel() { return new \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextcountriesModel(); }
        /** Suppress actual template rendering in the isolated toolbar test. */
        public function display($tpl = null) {}
    }
}
namespace Joomla\CMS\Toolbar {
    class ToolbarHelper {
        public static array $deletes = [];
        /** Ignore unrelated toolbar actions in this focused fixture. */
        public static function __callStatic($name, $args) {}
        /** Capture the delete task and confirmation configuration. */
        public static function deleteList(...$args) { self::$deletes[] = $args; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static $app;
        /** Return the administrator fixture shared by controller and view. */
        public static function resolve() { return self::$app; }
    }
}
namespace {
    use Joomla\CMS\Session\Session;
    use Joomla\CMS\Toolbar\ToolbarHelper;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver as Resolver;
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Controller/SportsManagementAdminController.php';
    require $root . '/admin/src/Controller/JlextcountriesController.php';
    require $root . '/admin/src/View/Jlextcountries/HtmlView.php';
    $controller = new \Diddipoeler\Component\SportsManagement\Administrator\Controller\JlextcountriesController();
    $view = new \Diddipoeler\Component\SportsManagement\Administrator\View\Jlextcountries\HtmlView();
    $app = new class {
        public bool $allowed = false;
        /** Return the identity fixture for component authorization. */
        public function getIdentity() { return $this; }
        /** Permit only the intended country deletion permission. */
        public function authorise($action, $asset): bool {
            return $this->allowed && $action === 'core.delete' && $asset === 'com_sportsmanagement';
        }
    };
    Resolver::$app = $controller->app = $app;
    foreach ([[false, true], [true, false], [true, true]] as [$allowed, $token]) {
        $app->allowed = $allowed;
        Session::$valid = $token;
        $before = $controller->deletions;
        try {
            $controller->delete();
            if (!$allowed || !$token) {
                throw new LogicException('Unauthorized country deletion succeeded.');
            }
        } catch (RuntimeException $e) {
            if (($allowed && $token) || $e->getCode() !== 403) {
                throw $e;
            }
        }
        if ($controller->deletions !== $before + (int) ($allowed && $token)) {
            throw new LogicException('Country deletion delegation mismatch.');
        }
    }
    foreach ([false, true] as $allowed) {
        $app->allowed = $allowed;
        ToolbarHelper::$deletes = [];
        $view->display();
        $expected = $allowed ? [['JGLOBAL_CONFIRM_DELETE', 'jlextcountries.delete', 'JTOOLBAR_DELETE']] : [];
        if (ToolbarHelper::$deletes !== $expected) {
            throw new LogicException('Country delete toolbar permission mismatch.');
        }
    }
    // The toolbar is the sole entry point for permanent country deletion.
    $layout = file_get_contents($root . '/admin/tmpl/jlextcountries/default.php');
    if (str_contains($layout, 'jsm-country-delete') || str_contains($layout, 'jlextcountries.delete')
        || str_contains($layout, 'JTOOLBAR_DELETE')) {
        throw new LogicException('Duplicate country delete button in list layout.');
    }
    $dispatcher = file_get_contents($root . '/admin/src/Dispatcher/Dispatcher.php');
    if (!str_contains($dispatcher, "'jlextcountries.delete'")) {
        throw new LogicException('Country deletion is not routed to native MVC.');
    }
    echo "Country delete authorization and toolbar passed.\n";
}
