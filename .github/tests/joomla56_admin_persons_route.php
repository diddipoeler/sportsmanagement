<?php
/**
 * Verify the Joomla 5/6 administrator persons shortcut and legacy view alias.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    final class AdministratorApplication
    {
        public function isClient(string $client): bool { return $client === 'administrator'; }

        public function getIdentity(): object
        {
            return new class {
                public function authorise(string $action, string $asset): bool
                {
                    return $action === 'core.manage' && $asset === 'com_sportsmanagement';
                }
            };
        }
    }
}

namespace Joomla\CMS\Dispatcher {
    class ComponentDispatcher
    {
        public string $dispatchedView = '';

        public function __construct(protected object $app, protected object $input) {}

        public function dispatch()
        {
            $this->dispatchedView = $this->input->getCmd('view');
        }
    }
}

namespace Joomla\CMS\Router {
    final class Route
    {
        public static function _(string $url, bool $xhtml = true): string { return $url; }
    }
}

namespace Joomla\CMS\Toolbar {
    final class ToolbarHelper
    {
        public static function back(string $label, string $href): void {}
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\View\Players {
    final class HtmlView {}
}

namespace {
    define('_JEXEC', 1);
    define('JPATH_ADMINISTRATOR', __DIR__ . '/missing-joomla-administrator');

    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Dispatcher/Dispatcher.php';

    foreach (['jsmpersons', 'JSMPERSONS', 'players'] as $view) {
        $input = new class($view) {
            private array $values;

            public function __construct(string $view) { $this->values = ['view' => $view]; }

            public function get(string $key, mixed $default = null, string $filter = 'raw'): mixed
            {
                return $this->values[$key] ?? $default;
            }

            public function getCmd(string $key, string $default = ''): string
            {
                return $this->values[$key] ?? $default;
            }

            public function set(string $key, mixed $value): void { $this->values[$key] = $value; }
        };

        $dispatcher = new \Diddipoeler\Component\SportsManagement\Administrator\Dispatcher\Dispatcher(
            new \Joomla\CMS\Application\AdministratorApplication(),
            $input
        );
        $dispatcher->dispatch();

        if ($dispatcher->dispatchedView !== 'players' || $input->getCmd('view') !== 'players') {
            throw new \RuntimeException('Persons view failed native dispatch: ' . $view);
        }
    }

    $dashboard = file_get_contents($root . '/admin/src/View/Cpanel/HtmlView.php');
    $classic = file_get_contents($root . '/admin/tmpl/cpanel/default.php');
    if (!str_contains($dashboard, "'players', 'COM_SPORTSMANAGEMENT_D_MENU_PERSONS'")
        || !str_contains($classic, 'view=players')
        || str_contains($dashboard, 'jsmpersons') || str_contains($classic, 'jsmpersons')
        || !is_file($root . '/admin/src/View/Players/HtmlView.php')
        || !is_file($root . '/admin/src/Model/PlayersModel.php')
        || !is_file($root . '/admin/tmpl/players/default.php')) {
        throw new \RuntimeException('Persons shortcut does not target its installed native MVC view.');
    }

    echo "Joomla 5/6 persons shortcuts and legacy view dispatch: OK\n";
}
