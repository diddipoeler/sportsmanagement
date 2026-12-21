<?php
/**
 * Discover installed SportsManagement extension directories for both Joomla clients.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class ExtensionDirectoryRegistry
{
    /**
     * Return the extension matching the current component view, if installed.
     *
     * @param mixed $view Filtered Joomla view identifier.
     * @param string $root Installed SportsManagement extensions directory.
     * @return array<string> Matching extension names.
     */
    public static function forView(mixed $view, string $root): array
    {
        if (!self::validName($view) || !is_dir($root)) {
            return [];
        }

        return is_dir($root . '/' . $view) ? [$view] : [];
    }

    /**
     * Return existing administrator extension roots for compatibility MVC lookups.
     * Reject malformed names and keep the original order of unique paths.
     *
     * @param iterable $names Extension registry results.
     * @param string $root Installed SportsManagement extensions directory.
     * @return array<string> Existing administrator extension directories.
     */
    public static function administratorPaths(iterable $names, string $root): array
    {
        $paths = [];
        foreach ($names as $name) {
            if (!self::validName($name)) {
                continue;
            }

            $path = $root . '/' . $name . '/admin';
            if (is_dir($path)) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Accept only a single legacy extension directory name without separators.
     *
     * @param mixed $name Candidate extension identifier.
     * @return bool Whether the identifier can form a directory segment.
     */
    private static function validName(mixed $name): bool
    {
        return is_string($name) && preg_match('/^[A-Za-z0-9_-]+$/D', $name) === 1;
    }
}
