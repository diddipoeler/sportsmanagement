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
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/D', $template)) {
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
}
