<?php
/**
 * Native prediction schedule and deadline calculations for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class PredictionScheduleService
{
    /**
     * Resolve the configured timezone, using UTC for absent or invalid settings.
     * @param mixed $value Stored project timezone.
     * @return DateTimeZone Effective timezone.
     */
    public static function timezone(mixed $value): DateTimeZone
    {
        try {
            return new DateTimeZone(is_string($value) && $value !== '' ? $value : 'UTC');
        } catch (\Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    /**
     * Parse a stored calendar date or SQL datetime, never a relative expression or zero date.
     * @param mixed $value Stored date or datetime.
     * @param mixed $timezone Stored project timezone.
     * @return DateTimeImmutable|null Valid instant, or null for malformed calendar data.
     */
    public static function parse(mixed $value, mixed $timezone): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        $format = match (strlen($value)) {
            10 => 'Y-m-d',
            16 => 'Y-m-d H:i',
            19 => 'Y-m-d H:i:s',
            default => '',
        };
        if ($format === '' || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}(?::[0-9]{2})?)?$/D', $value)
            || str_starts_with($value, '0000-')) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, self::timezone($timezone));

        return $date instanceof DateTimeImmutable && $date->format($format) === $value ? $date : null;
    }

    /**
     * Resolve the configured prediction-game start in the project's timezone.
     * @param object $project Prediction settings with start_date and start_time.
     * @param mixed $timezone Optional explicit legacy timezone; null uses the project setting.
     * @return DateTimeImmutable|null Valid game start, or null.
     */
    public static function projectStart(object $project, mixed $timezone = null): ?DateTimeImmutable
    {
        $date = $project->start_date ?? null;
        $time = $project->start_time ?? '00:00:00';
        if (!is_string($date) || !is_string($time)) {
            return null;
        }
        return self::parse(trim($date . ' ' . $time), $timezone ?? $project->timezone ?? 'UTC');
    }

    /**
     * Subtract the configured closing interval from a valid prediction deadline.
     * @param DateTimeImmutable|null $date Valid scheduled instant.
     * @param int $seconds Number of seconds before the scheduled start.
     * @return DateTimeImmutable|null Adjusted deadline, or null if unavailable.
     */
    public static function closeBefore(?DateTimeImmutable $date, int $seconds): ?DateTimeImmutable
    {
        if ($date === null || $seconds <= 0) {
            return $date;
        }
        try {
            return $date->sub(new DateInterval('PT' . $seconds . 'S'));
        } catch (\Throwable) {
            return null;
        }
    }
}
