<?php
/**
 * Independent match result presentation for Joomla 5/6.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchResultFormatter
{
    /** Render period scores or determine whether they exist. */
    public static function periods(?object $match, int $gameParts, int $team = 0): string|bool
    {
        if (!$match || (int) ($match->alt_decision ?? 0) !== 0) {
            return false;
        }

        $home = (string) ($match->team1_result_split ?? '');
        $away = (string) ($match->team2_result_split ?? '');

        if ((int) $team === 0) {
            return trim(str_replace(';', '', $home)) !== ''
                || trim(str_replace(';', '', $away)) !== '';
        }

        $parts = explode(';', (int) $team === 1 ? $home : $away);
        $limit = max(0, $gameParts);
        $result = '';
        foreach (array_slice($parts, 0, $limit) as $part) {
            if (trim($part) !== '') {
                $result .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '<br/>';
            }
        }

        return $result;
    }


    /** Return the selected regular or alternative result, retaining null for missing scores. */
    public static function score(?object $match, bool $decision, int $team): mixed
    {
        $field = ($team === 1 ? 'team1' : 'team2') . ($decision ? '_result_decision' : '_result');
        return $match->{$field} ?? null;
    }

    /** Format overtime or shootout results without missing-property warnings. */
    public static function extra(?object $match, string $kind): string|false
    {
        if (!in_array($kind, ['ot', 'so'], true)) {
            return false;
        }
        $home = $match->{'team1_result_' . $kind} ?? null;
        $away = $match->{'team2_result_' . $kind} ?? null;
        if ($home === null && $away === null) {
            return false;
        }
        return htmlspecialchars((string) $home, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . ' : ' . htmlspecialchars((string) $away, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
