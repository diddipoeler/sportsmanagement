<?php
/**
 * Stable event/substitution ordering for the match report.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchReportEventOrder
{
    /**
     * Sort a local copy, without modifying the input rows or global state.
     *
     * @param array $events Event and substitution rows.
     * @param bool $descending Whether to list the latest events first.
     * @return array Sorted objects, preserving the original order of ties.
     */
    public static function ordered(array $events, bool $descending = false): array
    {
        $events = array_values(array_filter($events, 'is_object'));
        usort($events, static function ($a, $b) use ($descending): int {
            $left = (string) ($a->event_time ?? $a->in_out_time ?? '');
            $right = (string) ($b->event_time ?? $b->in_out_time ?? '');
            $comparison = strnatcmp($left, $right);

            return $descending ? -$comparison : $comparison;
        });

        return $events;
    }
}
