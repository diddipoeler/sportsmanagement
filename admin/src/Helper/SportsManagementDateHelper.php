<?php
/**
 * Joomla 5/6 date conversion helpers extracted from sportsmanagementHelper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

final class SportsManagementDateHelper
{
    /**
     * Preserve the historical SportsManagement date conversion contract.
     *
     * Direction 1 converts YYYY-MM-DD to DD-MM-YYYY and ignores a trailing
     * time portion in SQL DATETIME values so legacy forms display dates only.
     * Any other direction converts DD-MM-YYYY to YYYY-MM-DD.
     * Compact DDMMYYYY and DDMMYY inputs are converted to YYYY-MM-DD only
     * when they contain digits and form a valid calendar date. The function
     * also validates SQL and display dates, including optional SQL time
     * components, and returns an empty string for malformed values.
     *
     * @param string $date Legacy date text supplied by a component form.
     * @param int $direction Conversion direction; 1 means ISO to display format.
     * @return string Converted date text or empty text for unsupported compact input.
     */
    public static function convertDate(string $date, int $direction = 1): string
    {
        if (!str_contains($date, '-')) {
            // Historical compact dates must contain digits only. Refuse
            // arbitrary eight-character strings before splitting them.
            if (preg_match('/^\d{8}$/D', $date) === 1) {
                if (!checkdate((int) substr($date, 2, 2), (int) substr($date, 0, 2), (int) substr($date, 4, 4))) {
                    return '';
                }

                return substr($date, 4, 4)
                    . '-' . substr($date, 2, 2)
                    . '-' . substr($date, 0, 2);
            }

            if (preg_match('/^\d{6}$/D', $date) === 1) {
                $year = (int) (substr(date('Y'), 0, 2) . substr($date, 4, 2));

                if (!checkdate((int) substr($date, 2, 2), (int) substr($date, 0, 2), $year)) {
                    return '';
                }

                return substr(date('Y'), 0, 2)
                    . substr($date, 4, 2)
                    . '-' . substr($date, 2, 2)
                    . '-' . substr($date, 0, 2);
            }

            return '';
        }

        if ($direction === 1) {
            // Reject malformed SQL dates and time components rather than
            // silently producing a plausible-looking display date.
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?$/D', $date, $parts) !== 1
                || !checkdate((int) ($parts[2] ?? 0), (int) ($parts[3] ?? 0), (int) ($parts[1] ?? 0))) {
                return '';
            }

            if (isset($parts[4]) && ((int) $parts[4] > 23
                || (int) $parts[5] > 59 || (int) $parts[6] > 59)) {
                return '';
            }

            return $parts[3] . '-' . $parts[2] . '-' . $parts[1];
        }

        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D', $date, $parts) !== 1
            || !checkdate((int) ($parts[2] ?? 0), (int) ($parts[1] ?? 0), (int) ($parts[3] ?? 0))) {
            return '';
        }

        return $parts[3] . '-' . $parts[2] . '-' . $parts[1];
    }

    /**
     * Convert a legacy match row into its configured project timezone.
     *
     * The old match relation dropdown expects the match_date property to
     * contain a Joomla Date object. Only complete SQL DATE/DATETIME values
     * are accepted, and the project's timezone is applied for backend edits.
     * Invalid date/time or timezone input becomes null instead of causing
     * PHP 8 exceptions during administration. Impossible calendar days
     * and invalid clock components are rejected before Joomla Date parses them.
     * Stored values and timezone identifiers with raw control bytes are
     * rejected before surrounding whitespace is normalized.
     *
     * @param object $match Match row containing match_date and timezone.
     * @return void Updates match_date and timezone properties in place.
     */
    public static function convertMatchDateToTimezone(object $match): void
    {
        $raw = $match->match_date ?? null;
        // Never let trim() hide a corrupted stored match timestamp.
        if (is_string($raw) && preg_match('/[\\x00-\\x1F\\x7F]/', $raw) === 1) {
            $match->match_date = null;
            return;
        }

        $date = is_string($raw) ? trim($raw)
            : ($raw instanceof \DateTimeInterface ? $raw->format('Y-m-d H:i:s') : '');

        if ($date === '' || str_starts_with($date, '0000-00-00')
            || preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D', $date) !== 1) {
            $match->match_date = null;
            return;
        }

        // DateTime accepts invalid days such as February 30 by rolling them
        // into another month. Reject malformed stored match dates instead.
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);
        $day = (int) substr($date, 8, 2);

        if (!checkdate($month, $day, $year)) {
            $match->match_date = null;
            return;
        }

        if (strlen($date) > 10
            && ((int) substr($date, 11, 2) > 23
                || (int) substr($date, 14, 2) > 59
                || (int) substr($date, 17, 2) > 59)) {
            $match->match_date = null;
            return;
        }

        $rawTimezone = $match->timezone ?? null;
        // Reject an invalid timezone instead of silently stripping control
        // bytes or unexpectedly selecting a different project timezone.
        if (is_string($rawTimezone)
            && preg_match('/[\\x00-\\x1F\\x7F]/', $rawTimezone) === 1) {
            $match->match_date = null;
            return;
        }

        $timezone = is_string($rawTimezone) ? trim($rawTimezone) : '';
        if ($timezone === '') {
            $timezone = 'UTC';
        }

        try {
            $zone = new \DateTimeZone($timezone);
            $dateObject = new \Joomla\CMS\Date\Date($date);
            $dateObject->setTimezone($zone);
            $match->match_date = $dateObject;
            $match->timezone = $timezone;
        } catch (\Throwable) {
            $match->match_date = null;
        }
    }

    /**
     * Normalise a date value for a SQL DATE column.
     *
     * Joomla calendar fields can submit the configured display format while
     * MySQL/MariaDB strict mode only accepts ISO dates for DATE columns.
     * Empty and historical zero-date values become NULL. Recognized date
     * formats are round-trip checked to reject PHP's silent date rollover;
     * unknown input is returned unchanged for upstream validation. Refuses
     * control characters before calling PHP's date parser to avoid ValueError
     * exceptions on malformed Joomla form submissions. Examines the raw
     * value before trimming so discarded control bytes cannot bypass checks.
     *
     * @param string|null $date Date text from Joomla forms or database fields.
     * @return string|null ISO-formatted date, original unknown input, or null for empty dates.
     */
    public static function toSqlDate(?string $date): ?string
    {
        // The original form value must be validated before trim() drops
        // leading or trailing NUL bytes and other control characters.
        if ($date !== null && preg_match('/[\\x00-\\x1F\\x7F]/', $date) === 1) {
            return $date;
        }

        $date = trim((string) $date);

        if ($date === '' || $date === '0000-00-00' || $date === '00-00-0000') {
            return null;
        }

        // PHP 8 raises ValueError for NUL bytes in createFromFormat().
        // Reject control bytes instead of letting malformed form input crash
        // a Joomla administrator save operation.
        if (preg_match('/[\\x00-\\x1F\\x7F]/', $date) === 1) {
            return $date;
        }

        foreach (['Y-m-d', 'd-m-Y', 'd.m.Y', 'd/m/Y'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $date);

            if ($parsed instanceof \DateTimeImmutable && $parsed->format($format) === $date) {
                return $parsed->format('Y-m-d');
            }
        }

        // Preserve an unknown value so Joomla/DB validation can report it
        // instead of silently turning an invalid date into another value.
        return $date;
    }

    /**
     * Validate a submitted calendar date without silently rolling invalid days forward.
     * Accepts the supported SQL and European display formats, returning null
     * only for deliberately empty or historical zero-date values.
     * @param mixed $value Submitted calendar date.
     * @return string|null Valid SQL DATE or an absent date.
     * @throws \InvalidArgumentException If a nonempty date is malformed.
     */
    public static function validatedSqlDate(mixed $value): ?string
    {
        if ($value !== null && (!is_string($value) || strlen($value) > 32
            || preg_match('/[\\x00-\\x1F\\x7F]/', $value))) {
            throw new \InvalidArgumentException('Invalid calendar date.');
        }

        $date = self::toSqlDate($value);
        if ($date === null) {
            return null;
        }

        if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) !== 1
            || (int) $parts[1] < 1000
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new \InvalidArgumentException('Invalid calendar date.');
        }

        return $date;
    }

    /**
     * Preserve getTimestamp() for the no-offset calls used by native code.
     *
     * Treats missing values and legacy database zero-date placeholders,
     * including valid HH:MM:SS suffixes, as the current moment. Rejects
     * corrupt clock components instead of turning them into the current time.
     * Parses other values through PHP before producing a Joomla timestamp;
     * invalid input returns zero. Raw control characters are rejected
     * before whitespace trimming to preserve strict database validation.
     *
     * @param string|null $date Date/time value, or null to use the current time.
     * @return int Unix timestamp, or zero when parsing fails.
     */
    public static function getTimestamp(?string $date = null): int
    {
        // Validate raw input: trim() would silently erase trailing NUL,
        // tab or newline bytes before strtotime() examines the value.
        if ($date !== null && preg_match('/[\\x00-\\x1F\\x7F]/', $date) === 1) {
            return 0;
        }

        $date = trim((string) $date);

        // Historical database imports can contain zero dates with different
        // time suffixes. Treat all zero-date placeholders consistently rather
        // than accepting only two hard-coded time values.
        if ($date === '' || $date === '0000-00-00') {
            $date = 'now';
        } elseif (str_starts_with($date, '0000-00-00')) {
            if (preg_match('/^0000-00-00 (\d{2}):(\d{2}):(\d{2})$/D', $date, $clock) !== 1
                || (int) $clock[1] > 23 || (int) $clock[2] > 59 || (int) $clock[3] > 59) {
                return 0;
            }

            $date = 'now';
        }

        $timestamp = strtotime($date);

        if ($timestamp === false) {
            return 0;
        }

        return Factory::getDate($timestamp)->getTimestamp();
    }
}
