<?php
/**
 * Verify separate round and match deletion actions in the native rounds toolbar.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\View { class HtmlView {} }
namespace Joomla\CMS\Language { class Text { public static function _($key) { return $key; } } }
namespace Joomla\CMS\Router { class Route { public static function _($url, $xhtml = true) { return $url; } } }
namespace Joomla\CMS\Toolbar {
    class ToolbarHelper {
        public static array $deletes = [];
        public static function __callStatic($name, $args) {
            if ($name === 'deleteList') { self::$deletes[] = $args; }
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static bool $allowed = false;
        public static function resolve() {
            return new class {
                public function getIdentity() {
                    return new class {
                        public function authorise($action, $asset) {
                            return $action === 'core.delete' && $asset === 'com_sportsmanagement'
                                && SportsManagementAdministratorApplicationResolver::$allowed;
                        }
                    };
                }
            };
        }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/View/Rounds/HtmlView.php';
    $view = new \Diddipoeler\Component\SportsManagement\Administrator\View\Rounds\HtmlView();
    $method = new \ReflectionMethod($view, 'addDefaultToolbar');
    $method->invoke($view);
    if (\Joomla\CMS\Toolbar\ToolbarHelper::$deletes !== []) {
        throw new \RuntimeException('Unauthorised user received a round deletion action.');
    }
    \Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver::$allowed = true;
    $method->invoke($view);
    $buttons = \Joomla\CMS\Toolbar\ToolbarHelper::$deletes;
    if (count($buttons) !== 2 || $buttons[0] !== ['JGLOBAL_CONFIRM_DELETE', 'rounds.delete', 'JTOOLBAR_DELETE']
        || $buttons[1][0] !== 'JGLOBAL_CONFIRM_DELETE' || $buttons[1][1] !== 'rounds.deleteroundmatches') {
        throw new \RuntimeException('Round deletion and match deletion must be distinct confirmed actions.');
    }
    echo "Rounds delete toolbar ACL and tasks passed.\n";
}
