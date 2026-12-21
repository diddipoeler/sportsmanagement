<?php
/**
 * Shared parser for native and historic ranking colour configurations.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class RankingColorRules
{
    /**
     * Decode native ranking colour ranges, ignoring malformed entries.
     * Preserve commas within the final description and trim field whitespace.
     *
     * @param mixed $config Stored semicolon-separated rules.
     * @return array<int,array{from:string,to:string,color:string,description:string}> Valid ranges.
     */
    public static function parse(mixed $config): array
    {
        if (!is_string($config) || trim($config) === '') {
            return [];
        }

        $colors = [];
        foreach (array_filter(array_map('trim', explode(';', $config))) as $item) {
            $parts = array_map('trim', explode(',', $item, 4));
            if (count($parts) === 4) {
                $colors[] = self::record($parts);
            }
        }

        return $colors;
    }

    /**
     * Retain the historical colour parser's empty sentinel and stop-at-error policy.
     * Existing template overrides still expect the untrimmed four-field records.
     *
     * @param mixed $config Stored historical colour rules.
     * @return array<int,array{from:string,to:string,color:string,description:string}> Historical ranges.
     */
    public static function legacy(mixed $config): array
    {
        $colors = [self::record(['', '', '', ''])];
        if (!is_string($config) || trim($config) === '') {
            return $colors;
        }

        foreach (explode(';', $config) as $index => $entry) {
            $parts = explode(',', $entry);
            if (count($parts) !== 4) {
                break;
            }
            $colors[$index] = self::record($parts);
        }

        return $colors;
    }

    /**
     * Convert the four stored fields to a named ranking range record.
     *
     * @param array<int,string> $parts Exactly four parsed strings.
     * @return array{from:string,to:string,color:string,description:string} Range.
     */
    private static function record(array $parts): array
    {
        return ['from' => $parts[0], 'to' => $parts[1], 'color' => $parts[2], 'description' => $parts[3]];
    }
}
