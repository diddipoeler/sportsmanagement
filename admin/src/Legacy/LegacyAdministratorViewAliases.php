<?php
/**
 * Shared loader for reviewed native administrator HTML view aliases.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyAdministratorViewAliases
{
    /**
     * Resolve a native administrator HTML view and retain its historical alias.
     * @param string $view Native view class directory.
     * @param string $legacy Historical global class name.
     * @return void
     */
    public static function load(string $view, string $legacy): void
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $view)
            || strcasecmp($legacy, 'sportsmanagementView' . $view) !== 0) {
            throw new \InvalidArgumentException('Invalid administrator view alias.');
        }

        $native = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\View\\' . $view . '\\HtmlView';
        if (!class_exists($native)) {
            $file = dirname(__DIR__) . '/View/' . $view . '/HtmlView.php';
            if (is_file($file)) {
                require_once $file;
            }
        }

        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native administrator view could not be loaded: ' . $view, 500);
        }

        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
