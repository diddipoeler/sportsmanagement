<?php
/**
 * Resolve SportsManagement template titles from native Joomla metadata.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

final class TemplateMetadataHelper
{
    /**
     * Read a template title, preferring native metadata with a legacy fallback.
     *
     * Configuration-only templates do not have a Joomla MVC view and are stored
     * separately to avoid publishing nonexistent Joomla menu targets.
     * @param string $siteRoot Installed frontend component directory.
     * @param string $template Template basename.
     * @return string The XML title language key or an empty string.
     */
    public static function title(string $siteRoot, string $template): string
    {
        if (!self::isValidName($template)) {
            return '';
        }

        foreach ([
            $siteRoot . '/tmpl/' . $template . '/default.xml',
            $siteRoot . '/src/Metadata/Template/' . $template . '.xml',
            $siteRoot . '/views/' . $template . '/tmpl/default.xml',
        ] as $file) {
            if (!is_file($file)) {
                continue;
            }

            $xml = @simplexml_load_file($file, \SimpleXMLElement::class, LIBXML_NONET);
            if ($xml && isset($xml->layout)) {
                return (string) ($xml->layout->attributes()->title ?? '');
            }
        }

        return '';
    }

    /**
     * Resolve settings XML using the same precedence for listing and editing.
     *
     * @param string $siteRoot Installed frontend component directory.
     * @param array $extensions Active project extensions in their original order.
     * @return array<string> Existing settings directories.
     */
    public static function settingsDirectories(string $siteRoot, array $extensions = []): array
    {
        $directories = [$siteRoot . '/settings/default'];

        foreach ($extensions as $extension) {
            $name = basename((string) $extension);

            if (self::isValidName($name)) {
                $directories[] = $siteRoot . '/extensions/' . $name . '/settings/default';
            }
        }

        return array_values(array_filter(array_unique($directories), 'is_dir'));
    }

    /**
     * Enumerate settings for the project, preferring the first definition.
     *
     * @param string $siteRoot Installed frontend component directory.
     * @param array $extensions Active project extensions.
     * @return array<string,string> Template names mapped to XML paths.
     */
    public static function settingsFiles(string $siteRoot, array $extensions = []): array
    {
        $files = [];

        foreach (self::settingsDirectories($siteRoot, $extensions) as $directory) {
            foreach (glob($directory . '/*.xml') ?: [] as $file) {
                $name = pathinfo($file, PATHINFO_FILENAME);

                if (self::isValidName($name) && is_file($file)) {
                    $files[$name] ??= $file;
                }
            }
        }

        return $files;
    }

    /**
     * Locate XML for an existing configuration, including installed inactive extensions.
     *
     * @param string $siteRoot Installed frontend component directory.
     * @param string $template Template basename.
     * @param array $extensions Active project extensions.
     * @return string|null Settings XML path.
     */
    public static function settingsFile(string $siteRoot, string $template, array $extensions = []): ?string
    {
        if (!self::isValidName($template)) {
            return null;
        }

        foreach (self::settingsDirectories($siteRoot, $extensions) as $directory) {
            $file = $directory . '/' . $template . '.xml';

            if (is_file($file)) {
                return $file;
            }
        }

        // Old projects can retain settings from a previously active extension.
        foreach (glob($siteRoot . '/extensions/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $file = $directory . '/settings/default/' . $template . '.xml';

            if (self::isValidName(basename($directory)) && is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Accept only component template or extension basenames, never paths.
     *
     * @param string $name Candidate basename.
     * @return bool Whether the name is valid.
     */
    private static function isValidName(string $name): bool
    {
        return preg_match('/\A[A-Za-z0-9_-]+\z/D', $name) === 1;
    }
}
