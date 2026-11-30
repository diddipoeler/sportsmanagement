<?php
/**
 * Shared identifier validation for native XML imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Normalises source and destination identifiers without PHP's loose casts.
 */
final class XmlImportIdentifier
{
    /**
     * Accept positive integers and complete zero-padded decimal strings.
     * Reject booleans, floats, nested values, partial numbers and overflow.
     * @param mixed $value Untrusted source or destination identifier.
     * @return int Positive identifier or zero when absent or invalid.
     */
    public static function positiveId(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }

        if (!is_string($value) || strlen($value) > 128 || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return 0;
        }

        $id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Distinguish an optional absent reference from a malformed nonempty ID.
     * Preserve the historical null, empty string and decimal zero sentinels.
     * @param mixed $value Original optional XML identifier.
     * @return bool Whether the reference is absent.
     */
    public static function isAbsentId(mixed $value): bool
    {
        return $value === null || $value === '' || $value === 0
            || (is_string($value) && preg_match('/^0+$/D', $value) === 1);
    }
}
