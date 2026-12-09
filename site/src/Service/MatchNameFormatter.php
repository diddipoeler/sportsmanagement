<?php
/**
 * Unicode-aware player name formatting for match report HTML.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchNameFormatter
{
    /**
     * Render all historical name formats with escaped text and trusted line breaks.
     * Preserve the identical historical ordering of formats 15 and 16.
     * @return string Safe HTML fragment.
     */
    public static function html(mixed $prefix, mixed $first, mixed $nick, mixed $last, mixed $format): string
    {
        $prefix = self::scalar($prefix);
        $first = self::scalar($first);
        $nick = self::scalar($nick);
        $last = self::scalar($last);
        $f = self::escape($first);
        $n = self::escape($nick);
        $l = self::escape($last);
        $quoted = $nick === '' ? '' : '&#039;' . $n . '&#039;';
        $comma = $last === '' ? '' : $l . ',';
        $dash = $nick === '' ? '' : $quoted . ' - ';
        $fi = self::initial($first);
        $li = self::initial($last);
        $parts = match ((int) $format) {
            0 => [$f, $quoted, $l],
            1 => [$comma, $quoted, $f],
            2 => [$comma, $f, $quoted],
            3 => [$f, $l],
            4 => [$comma, $f],
            5 => [$dash, $f, $l],
            6 => [$dash, $comma, $f],
            7 => [$f, $l, $nick === '' ? '' : '(' . $n . ')'],
            8 => [$fi, $l],
            9 => [$comma, $fi],
            10 => [$l],
            11 => [$f, $quoted, $li],
            12 => [$n],
            13 => [$f, $li],
            14 => [$l, $f],
            15, 16 => [$l, $last === '' ? '' : '<br />', $f],
            default => [],
        };
        array_unshift($parts, $prefix === '0' ? '' : self::escape($prefix));
        return implode(' ', array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /** Convert a scalar name component without triggering array conversion warnings. */
    private static function scalar(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /** Encode user-provided name text for HTML content. */
    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Extract one complete Unicode character rather than the first UTF-8 byte. */
    private static function initial(string $value): string
    {
        return preg_match('/^./us', $value, $match) === 1 ? self::escape($match[0]) . '.' : '';
    }
}
