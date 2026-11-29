<?php
/**
 * Shared runtime limit handling for Joomla 5/6 import models.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

final class ImportRuntimeLimits
{
    /**
     * Parse positive PHP memory quantities using binary K/M/G multipliers.
     * Unlimited, malformed and overflowing values are not finite limits.
     * @param mixed $value PHP ini value or component configuration.
     * @return int|null Finite positive byte count, or null.
     */
    public static function memoryBytes(mixed $value): ?int
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $value = trim((string) $value);
        if (strlen($value) > 24 || preg_match('/^([0-9]+)([KMG]?)$/iD', $value, $parts) !== 1) {
            return null;
        }

        $factor = ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($parts[2])];
        $digits = ltrim($parts[1], '0');
        $maximum = (string) intdiv(PHP_INT_MAX, $factor);
        if ($digits === '' || strlen($digits) > strlen($maximum)
            || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
            return null;
        }

        return (int) $digits * $factor;
    }

    /**
     * Determine whether a finite memory limit should be increased.
     * Never replace an unlimited or unrecognised current limit.
     * @param mixed $current Current PHP memory limit.
     * @param mixed $requested Requested positive memory limit.
     * @return bool Whether a finite increase is appropriate.
     */
    public static function shouldRaiseMemory(mixed $current, mixed $requested): bool
    {
        $currentBytes = self::memoryBytes($current);
        $requestedBytes = self::memoryBytes($requested);

        return $currentBytes !== null && $requestedBytes !== null && $requestedBytes > $currentBytes;
    }

    /**
     * Determine whether the finite execution time can be increased.
     * Zero is PHP's unlimited execution time and must remain unchanged.
     * @param mixed $current Current limit in seconds.
     * @param mixed $requested Requested limit in seconds.
     * @return bool Whether a valid finite increase is appropriate.
     */
    public static function shouldRaiseTime(mixed $current, mixed $requested): bool
    {
        foreach ([$current, $requested] as $value) {
            if ((!is_int($value) && !is_string($value))
                || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) === false) {
                return false;
            }
        }

        return (int) $requested > (int) $current;
    }

    /**
     * Increase runtime limits where PHP permits it, without lowering existing limits.
     * Invalid or unlimited requested values are ignored; configuration defaults
     * remain the responsibility of the calling import workflow.
     * @param mixed $seconds Requested execution time.
     * @param mixed $memory Requested memory limit.
     * @return void
     */
    public static function apply(mixed $seconds, mixed $memory): void
    {
        if (self::shouldRaiseTime(ini_get('max_execution_time'), $seconds)) {
            @set_time_limit((int) $seconds);
        }

        if (self::shouldRaiseMemory(ini_get('memory_limit'), $memory)) {
            @ini_set('memory_limit', (string) self::memoryBytes($memory));
        }
    }
}
