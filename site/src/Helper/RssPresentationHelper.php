<?php
/**
 * Normalise remote club news for native Joomla 5/6 layouts.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

final class RssPresentationHelper
{
    /**
     * Convert scalar feed text to plain text, removing external markup.
     * @param mixed $value Remote feed field or configuration value.
     * @return string Plain text without HTML tags.
     */
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
    }

    /**
     * Encode plain text for HTML attributes and text nodes.
     * @param mixed $value Scalar value.
     * @return string Escaped HTML text.
     */
    public static function escape(mixed $value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Accept absolute HTTP(S) links without embedded login credentials.
     * @param mixed $value Remote URL.
     * @return string Valid URL or empty string.
     */
    public static function url(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 4096) {
            return '';
        }
        $value = trim($value);
        if (preg_match('/[\x00-\x20\x7f]/', $value) || str_contains($value, '\\')
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return '';
        }
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) ? $value : '';
    }

    /**
     * Bound integer settings without coercing arrays, floats or booleans.
     * @param mixed $value Stored setting.
     * @param int $default Fallback value.
     * @param int $minimum Lowest accepted value.
     * @param int $maximum Highest accepted value.
     * @return int Normalised setting.
     */
    public static function number(mixed $value, int $default, int $minimum, int $maximum): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^[0-9]{1,9}$/D', $value))) {
            return $default;
        }
        return max($minimum, min($maximum, (int) $value));
    }

    /**
     * Collect valid objects from a feed collection, preserving order and bounding output.
     * @param mixed $source Legacy array or iterable feed collection.
     * @param int $limit Maximum number of returned objects.
     * @return array<int,object> Valid feed objects.
     */
    public static function objects(mixed $source, int $limit = 100): array
    {
        $items = [];
        if (!is_iterable($source) || $limit <= 0) {
            return $items;
        }
        foreach ($source as $item) {
            if (is_object($item)) {
                $items[] = $item;
                if (count($items) >= $limit) {
                    break;
                }
            }
        }
        return $items;
    }

    /**
     * Read a legacy SimplePie getter or native feed property without leaking exceptions.
     * @param object $item RSS item.
     * @param string $method Historical getter name.
     * @param string $property Native field name.
     * @return mixed Feed field, or null when unavailable.
     */
    public static function field(object $item, string $method, string $property): mixed
    {
        try {
            return is_callable([$item, $method]) ? $item->{$method}() : ($item->{$property} ?? null);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Render an external link or plain label when its destination is invalid.
     * @param mixed $url Remote destination.
     * @param mixed $label Visible text.
     * @param bool $newWindow Open in a separate tab.
     * @param bool $nofollow Mark the link as nofollow.
     * @return string Safe anchor or plain escaped label.
     */
    public static function link(mixed $url, mixed $label, bool $newWindow = true, bool $nofollow = false): string
    {
        $url = self::url($url);
        $label = self::escape(self::text($label));
        if ($url === '') {
            return $label;
        }
        $rel = 'noopener noreferrer' . ($nofollow ? ' nofollow' : '');
        return '<a href="' . self::escape($url) . '" target="' . ($newWindow ? '_blank' : '_self')
            . '" rel="' . $rel . '">' . $label . '</a>';
    }

    /**
     * Truncate a plain description to a configured word count.
     * @param mixed $value Remote description.
     * @param int $words Maximum words; zero keeps the description unchanged.
     * @return string Plain description.
     */
    public static function description(mixed $value, int $words): string
    {
        $text = self::text($value);
        if ($words <= 0 || $text === '') {
            return $text;
        }
        $parts = preg_split('/\s+/u', $text, $words + 1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts) || count($parts) <= $words) {
            return $text;
        }
        return implode(' ', array_slice($parts, 0, $words)) . '…';
    }
}
