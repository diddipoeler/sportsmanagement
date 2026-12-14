<?php
/**
 * Shared loader for historical administrator controller aliases.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyControllerAliases
{
    /**
     * Resolve a native administrator list controller.
     * @param string $target Native controller class basename.
     * @param string $legacy Historical controller class name.
     * @return void
     */
    public static function loadAdminBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, 'SportsManagementAdminController');
    }

    /**
     * Resolve a native administrator form controller.
     * @param string $target Native controller class basename.
     * @param string $legacy Historical controller class name.
     * @return void
     */
    public static function loadFormBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, 'SportsManagementFormController');
    }

    /**
     * Resolve a standalone native controller without a component-specific base.
     * @param string $target Native controller class basename.
     * @param string $legacy Historical controller class name.
     * @return void
     */
    public static function loadNativeBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, '');
    }

    /**
     * Load the fixed native dependency chain and preserve the historical alias.
     * @param string $target Native controller class basename.
     * @param string $legacy Historical controller class name.
     * @param string $base Native base controller class basename.
     * @return void
     */
    private static function loadBridge(string $target, string $legacy, string $base): void
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Controller$/D', $target)
            || !preg_match('/^sportsmanagementController[A-Za-z0-9]+$/iD', $legacy)) {
            throw new \InvalidArgumentException('Invalid administrator controller bridge name.');
        }

        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Controller\\';
        if (!class_exists($namespace . $target)) {
            foreach (array_filter([$base, $target]) as $dependency) {
                if (class_exists($namespace . $dependency, false)) {
                    continue;
                }
                $file = dirname(__DIR__) . '/Controller/' . $dependency . '.php';
                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement administrator controller dependency is missing: ' . basename($file), 500);
                }
                require_once $file;
            }
        }

        $native = $namespace . $target;
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native controller could not be loaded: ' . $target, 500);
        }
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
