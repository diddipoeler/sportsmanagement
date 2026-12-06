<?php
/**
 * Read the installed SportsManagement version without legacy dependencies.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

final class InstalledVersionHelper
{
    /**
     * Read the version from the fixed installed component manifest.
     * Avoids database access, remote requests and the legacy global helper.
     * Missing or invalid manifests produce an empty version rather than
     * interrupting the administrator page. External XML entities are not loaded.
     *
     * @return string Installed component version or empty string.
     */
    public static function getVersion(): string
    {
        $path = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sportsmanagement.xml';
        if (!is_file($path) || !is_readable($path)) {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        try {
            $manifest = simplexml_load_file($path, \SimpleXMLElement::class, LIBXML_NONET);
            if ($manifest === false || $manifest->getName() !== 'extension'
                || (string) $manifest['type'] !== 'component'
                || (string) $manifest->element !== 'com_sportsmanagement') {
                return '';
            }
            $version = trim((string) $manifest->version);
            return preg_match('/^[0-9][A-Za-z0-9.+_-]{0,63}$/D', $version) === 1 ? $version : '';
        } catch (\Throwable) {
            return '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
