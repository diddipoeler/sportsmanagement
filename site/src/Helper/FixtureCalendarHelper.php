<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

/** Render a project fixture calendar without legacy calendar libraries. */
final class FixtureCalendarHelper
{
    /** Render published fixture rows as an escaped iCalendar document with UTC event times. */
    public static function render(array $matches, object $project, string $uidScope, int $timestamp): string
    {
        try {
            $timezone = new \DateTimeZone((string) ($project->timezone ?? 'UTC'));
        } catch (\Exception) {
            $timezone = new \DateTimeZone('UTC');
        }
        $utc = new \DateTimeZone('UTC');
        $duration = max(1, min(1440, (int) ($project->game_regular_time ?? 90)
            + max(0, min(20, (int) ($project->game_parts ?? 2) - 1)) * max(0, min(120, (int) ($project->halftime ?? 0)))));
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SportsManagement//Fixtures//EN', 'CALSCALE:GREGORIAN'];
        foreach ($matches as $match) {
            if (!is_object($match) || (int) ($match->id ?? 0) <= 0) {
                continue;
            }
            $date = (string) ($match->match_date ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date)) {
                continue;
            }
            $start = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, $timezone);
            if (!$start || $start->format('Y-m-d H:i:s') !== $date || str_starts_with($date, '0000-')) {
                continue;
            }
            $home = trim((string) ($match->home_name ?? ''));
            $away = trim((string) ($match->away_name ?? ''));
            if ($home === '' || $away === '') {
                continue;
            }
            $location = implode(', ', array_filter([
                (string) ($match->playground_name ?? ''),
                (string) ($match->playground_address ?? ''),
                trim((string) ($match->playground_zipcode ?? '') . ' ' . (string) ($match->playground_city ?? '')),
            ], static fn (string $part): bool => $part !== ''));
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:fixture-' . (int) $match->id . '-' . hash('sha256', $uidScope) . '@sportsmanagement';
            $lines[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', $timestamp);
            $lines[] = 'DTSTART:' . $start->setTimezone($utc)->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $start->setTimezone($utc)->modify('+' . $duration . ' minutes')->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:' . self::text((string) ($project->name ?? '') . ': ' . $home . ' - ' . $away);
            $lines[] = 'LOCATION:' . self::text($location);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /** Escape iCalendar text delimiters and line breaks while rejecting malformed UTF-8. */
    private static function text(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        if (preg_match('//u', $value) !== 1) {
            return '';
        }
        return str_replace(["\\", "\r\n", "\r", "\n", ";", ","], ["\\\\", "\\n", "\\n", "\\n", "\\;", "\\,"], $value);
    }

    /** Fold calendar content lines at 75 bytes without splitting UTF-8 characters. */
    private static function fold(string $line): string
    {
        $result = '';
        while (strlen($line) > 75) {
            $length = 75;
            while ((ord($line[$length]) & 0xC0) === 0x80) {
                --$length;
            }
            $result .= substr($line, 0, $length) . "\r\n";
            $line = ' ' . substr($line, $length);
        }
        return $result . $line;
    }
}
