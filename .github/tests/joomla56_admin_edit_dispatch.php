<?php
/**
 * Verify native routing for migrated administrator editors.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Dispatcher {
    class ComponentDispatcher {}
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Dispatcher/Dispatcher.php';
    $class = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Dispatcher\Dispatcher::class);
    $dispatcher = $class->newInstanceWithoutConstructor();
    $display = $class->getMethod('isModernEditDisplay');
    $crud = $class->getMethod('isModernCrudTask');
    foreach (['statistic', 'division', 'project', 'round', 'club', 'team', 'player', 'league', 'playground', 'jlextfederation'] as $view) {
        foreach (['', 'display'] as $controller) {
            if (!$display->invoke($dispatcher, 'display', $view, $controller, 'edit', 'html')) {
                throw new RuntimeException('Native edit route missing: ' . $view);
            }
        }
        foreach (['add', 'edit', 'apply', 'save', 'save2new', 'save2copy', 'cancel'] as $action) {
            if (!$crud->invoke($dispatcher, $view . '.' . $action, 'html')) {
                throw new RuntimeException('Native form action missing: ' . $view . '.' . $action);
            }
        }
        if ($display->invoke($dispatcher, 'display', $view, '', 'edit', 'json')
            || $display->invoke($dispatcher, 'display', $view, 'other', 'edit', 'html')
            || $crud->invoke($dispatcher, $view . '.save', 'json')
            || $crud->invoke($dispatcher, $view . '.unknown', 'html')) {
            throw new RuntimeException('Unexpected native route: ' . $view);
        }
    }
    echo "Native administrator edit dispatch OK\n";
}
