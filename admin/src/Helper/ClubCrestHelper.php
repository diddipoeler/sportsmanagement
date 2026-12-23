<?php
/**
 * Native Joomla 5/6 administrator club crest helper.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

final class ClubCrestHelper
{
    /**
     * Resolve the smallest existing local club crest, excluding placeholders.
     * @param object $club Club data containing the three logo fields.
     * @return string Public URL or an empty string when no crest exists.
     */
    public static function url(object $club): string
    {
        $root = realpath(JPATH_ROOT);
        if ($root === false) {
            return '';
        }
        foreach (['logo_small', 'logo_middle', 'logo_big'] as $field) {
            $path = ltrim(trim((string) ($club->$field ?? '')), '/');
            if (in_array('..', explode('/', $path), true) || in_array('.', explode('/', $path), true)
                || $path === '' || stripos($path, 'placeholder') !== false
                || !preg_match('~^[^:\\\\?#\x00-\x1f]+\.(?:png|jpe?g|gif|webp|svg|avif|ico)$~iD', $path)) {
                continue;
            }
            $file = realpath($root . DIRECTORY_SEPARATOR . $path);
            if ($file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
                return Uri::root() . implode('/', array_map('rawurlencode', explode('/', $path)));
            }
        }
        return '';
    }
}
