<?php
/**
 * Safe presentation helpers for SIS handball XML and Joomla menu settings.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use DateTimeImmutable;
use SimpleXMLElement;

final class SisPresentationHelper
{
    /**
     * Escape XML text or scalar menu settings for an HTML text or attribute context.
     * Unexpected compound values produce empty text rather than PHP conversion warnings.
     * @param mixed $value Text value from XML or configuration.
     * @return string HTML-escaped text.
     */
    public static function escape(mixed $value): string
    {
        return htmlspecialchars(
            is_scalar($value) || $value instanceof SimpleXMLElement ? (string) $value : '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * Parse an exact calendar date without silently normalising invalid days.
     * Supports the German presentation format and the original ISO XML format.
     * @param string $value Date in d.m.Y or Y-m-d format.
     * @return DateTimeImmutable|null Valid date at midnight, or null.
     */
    public static function date(string $value): ?DateTimeImmutable
    {
        foreach (['d.m.Y', 'Y-m-d'] as $format) {
            if (strlen($value) !== 10 || str_contains($value, "\0")) {
                return null;
            }
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date;
            }
        }
        return null;
    }

    /**
     * Resolve the exclusive January 1 cutoff of the configured SIS calendar year.
     * Invalid or missing settings return null instead of falling back to 1970.
     * @param mixed $year Four-digit year from menu parameters.
     * @return DateTimeImmutable|null Exclusive cutoff date.
     */
    public static function yearEnd(mixed $year): ?DateTimeImmutable
    {
        if ((!is_string($year) && !is_int($year)) || !preg_match('/^[1-9][0-9]{3}$/D', (string) $year)) {
            return null;
        }
        return self::date((string) $year . '-01-01');
    }

    /**
     * Format a valid SIS clock time without passing arbitrary XML text to HTML.
     * @param string $value HH:MM or HH:MM:SS time.
     * @return string HH:MM, or empty text if malformed.
     */
    public static function time(string $value): string
    {
        return preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $value) === 1
            ? substr($value, 0, 5) : '';
    }

    /**
     * Accept only explicit HTTP(S) or root-relative local navigation links.
     * Rejects credentials, protocol-relative URLs, control characters and backslashes.
     * @param mixed $value Configured link.
     * @return string Valid URL or empty string.
     */
    private static function safeUrl(mixed $value): string
    {
        if (!is_string($value) || $value === '' || strlen($value) > 4096
            || preg_match('/[\x00-\x20\x7f]/', $value) || str_contains($value, '\\')) {
            return '';
        }
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')) {
            return $value;
        }
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            ? $value : '';
    }

    /**
     * Render a validated navigation link with escaped label and attribute.
     * @param mixed $url Configured destination.
     * @param mixed $label Visible text.
     * @return string Safe anchor or empty text.
     */
    public static function link(mixed $url, mixed $label): string
    {
        $url = self::safeUrl($url);
        return $url === '' ? '' : '<a href="' . self::escape($url) . '">' . self::escape($label) . '</a>';
    }

    /**
     * Build an HTTPS Google Maps search from a venue address without legacy modals.
     * The remote XML address is encoded as one query parameter.
     * @param string $street Venue street.
     * @param string $city Venue town.
     * @return string Safe map anchor, or empty text for missing address.
     */
    public static function mapLink(string $street, string $city): string
    {
        $address = implode(', ', array_filter([trim($street), trim($city)], static fn ($part) => $part !== ''));
        if ($address === '') {
            return '';
        }
        $url = 'https://www.google.com/maps/search/?' . http_build_query(
            ['api' => 1, 'query' => $address], '', '&', PHP_QUERY_RFC3986
        );
        return ' (<a href="' . self::escape($url) . '" target="_blank" rel="noopener noreferrer">Karte</a>)';
    }

    /**
     * Construct the historical local ICS filename using safe directory segments.
     * Rejects path traversal, external directories and unexpected filename characters.
     * @param string $root Joomla site root.
     * @param mixed $directory Calendar directory.
     * @param mixed $club Short club name.
     * @param mixed $selection Calendar selection.
     * @return string Safe subscription link or empty text.
     */
    public static function calendarLink(string $root, mixed $directory, mixed $club, mixed $selection): string
    {
        if (!is_string($directory) || !is_string($club)
            || (!is_string($selection) && !is_int($selection))) {
            return '';
        }
        $directory = trim($directory, '/');
        if (!preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $directory)
            || !preg_match('/^[A-Za-z0-9_-]+$/D', $club)
            || !preg_match('/^[A-Za-z0-9_-]+$/D', (string) $selection)
            || str_starts_with($directory, '/')) {
            return '';
        }
        $url = rtrim($root, '/') . '/' . $directory . '/' . $club . '-spiele_' . $selection . '.ics';
        return self::link($url, 'Spielplan abonnieren');
    }
}
