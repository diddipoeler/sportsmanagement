<?php
/**
 * Independent match timeline calculations for Joomla 5/6.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchTimelineFormatter
{
    /** Calculate regular or extended playing time with a safe fallback for missing configuration. */
    public static function duration(?object $project, ?object $match): float
    {
        $regular = self::nonNegativeNumber($project->game_regular_time ?? null);
        $extra = self::nonNegativeNumber($project->add_time ?? null);
        $type = (int) ($match->match_result_type ?? 0);
        if ($type === 1 || ($type === 2 && MatchResultFormatter::extra($match, 'ot') !== false)) {
            return $regular + $extra;
        }
        return $regular;
    }

    /** Calculate a finite timeline percentage and keep markers within the visible timeline. */
    public static function percentage(mixed $minute, mixed $duration): float
    {
        $length = self::nonNegativeNumber($duration);
        if ($length <= 0.0) {
            return 0.0;
        }
        $time = self::nonNegativeNumber($minute);
        return min(100.0, ($time / $length) * 100.0);
    }

    /** Normalise missing, negative and non-numeric time values without PHP conversion warnings. */
    private static function nonNegativeNumber(mixed $value): float
    {
        if (!is_numeric($value)) {
            return 0.0;
        }
        $number = (float) $value;
        return is_finite($number) ? max(0.0, $number) : 0.0;
    }
}
