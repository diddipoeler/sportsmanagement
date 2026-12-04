<?php
/**
 * Shared UTF-8 name preparation for Joomla 5/6 XML imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;

/** Apply historical byte limits without splitting UTF-8 characters. */
final class XmlImportName
{
    /**
     * Return a valid UTF-8 name limited to the requested number of bytes.
     * Return an empty string for invalid encoding so existing caller-specific
     * validation and error handling remain in control. Do not trim or otherwise
     * change the supplied name.
     * @param string $name Already prepared source name.
     * @param int $limit Maximum number of bytes.
     * @return string Valid truncated name or an empty string.
     */
    public static function truncate(string $name, int $limit): string
    {
        return mb_check_encoding($name, 'UTF-8') ? mb_strcut($name, 0, $limit, 'UTF-8') : '';
    }

    /**
     * Validate a scalar import name before trimming and optionally limiting
     * its UTF-8 byte length. Return null for malformed or nonscalar input,
     * but retain an empty string for valid empty names. Callers decide whether
     * empty names are permitted and whether invalid input should abort import.
     *
     * @param mixed $value Raw import field.
     * @param int|null $limit Optional maximum byte length.
     * @return string|null Valid prepared name or null for invalid input.
     */
    public static function prepare(mixed $value, ?int $limit = null): ?string
    {
        if (!is_scalar($value) || !mb_check_encoding((string) $value, 'UTF-8')) {
            return null;
        }

        $name = trim((string) $value);

        return $limit === null ? $name : mb_strcut($name, 0, $limit, 'UTF-8');
    }

    /**
     * Generate a Joomla URL-safe alias using the existing output filter.
     * Apply the historical byte limit only where the calling importer requires
     * one; preserve Joomla's alias generation and do not trim the input again.
     * @param string $name Prepared import name.
     * @param int|null $limit Optional maximum alias length in bytes.
     * @return string Joomla-generated alias.
     */
    public static function alias(string $name, ?int $limit = null): string
    {
        $alias = OutputFilter::stringURLSafe($name);

        return $limit === null ? $alias : mb_strcut($alias, 0, $limit, 'UTF-8');
    }

    /**
     * Derive the historical short display name from a prepared UTF-8 name.
     * Preserve the existing 14-byte database limit without splitting characters.
     * @param string $name Prepared full name.
     * @return string Short display name.
     */
    public static function shortName(string $name): string
    {
        return self::truncate($name, 14);
    }

    /**
     * Derive the historical middle display name from a prepared UTF-8 name.
     * Preserve the existing 24-byte limit used in team identity comparisons.
     * @param string $name Prepared full name.
     * @return string Middle display name.
     */
    public static function middleName(string $name): string
    {
        return self::truncate($name, 24);
    }
}
