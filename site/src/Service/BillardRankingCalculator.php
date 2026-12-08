<?php
/**
 * Billard ranking calculation, independent of Joomla views and database access.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class BillardRankingCalculator
{
    /** Preserve historical win bonus, last round loss value and sorting. */
    public static function calculate(array $matches): array
    {
        $ranking = [];
        foreach ($matches as $match) {
            $round = $match->roundcode;
            $players = [$match->teamplayer1_id, $match->teamplayer2_id];
            $teams = [$match->projectteam1_id, $match->projectteam2_id];
            $scores = [$match->team1_result, $match->team2_result];

            foreach ($players as $side => $id) {
                $ranking[$id]['teamplayerid'] = $id;
                $ranking[$id]['projectteamid'] = $teams[$side];
                foreach (['total', 'totalG', 'totalV'] as $counter) {
                    $ranking[$id][$counter] ??= 0;
                }
                $ranking[$id][$round]['G'] ??= 0;
                $ranking[$id][$round]['V'] ??= 0;
            }

            // Apply the win bonus before updating either player's result.
            foreach ($players as $side => $id) {
                if ($scores[$side] > $scores[1 - $side]) {
                    ++$ranking[$id][$round]['G'];
                    ++$ranking[$id]['totalG'];
                }
            }

            foreach ($players as $side => $id) {
                $ranking[$id][$round]['G'] += $scores[$side];
                $ranking[$id][$round]['V'] = $scores[1 - $side];
                $ranking[$id]['totalG'] += $scores[$side];
                $ranking[$id]['totalV'] += $scores[1 - $side];
            }
        }

        $won = array_column($ranking, 'totalG');
        $lost = array_column($ranking, 'totalV');
        array_multisort($won, SORT_DESC, $lost, SORT_ASC, $ranking);

        return $ranking;
    }
}
