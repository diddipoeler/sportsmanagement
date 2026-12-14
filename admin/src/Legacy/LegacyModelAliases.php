<?php
/**
 * Shared loader for historical administrator list model aliases.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyModelAliases
{
    /**
     * Load the native list base and model for a historical direct include.
     * @param string $target Native model class basename.
     * @param string $legacy Historical model class name.
     * @return void
     */
    public static function loadListBridge(string $target, string $legacy): void
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $target)
            || !preg_match('/^sportsmanagementModel[A-Za-z0-9]+$/iD', $legacy)) {
            throw new \InvalidArgumentException('Invalid administrator model bridge name.');
        }

        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\';
        foreach (['SportsManagementListModel', $target] as $dependency) {
            if (class_exists($namespace . $dependency, false)) {
                continue;
            }

            $file = dirname(__DIR__) . '/Model/' . $dependency . '.php';
            if (!is_file($file)) {
                throw new \RuntimeException('SportsManagement administrator model dependency is missing: ' . basename($file), 500);
            }
            require_once $file;
        }

        $native = $namespace . $target;
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native model could not be loaded: ' . $target, 500);
        }
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
