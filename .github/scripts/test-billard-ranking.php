<?php
/**
 * Standalone regression test for the historical Billard ranking rules.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('_JEXEC', 1);
require __DIR__ . '/../../site/src/Service/BillardRankingCalculator.php';

use Diddipoeler\Component\SportsManagement\Site\Service\BillardRankingCalculator;

function check($actual, $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}

function fixture(int $home, int $away, int $a, int $b, string $round): object
{
    return (object) [
        'teamplayer1_id' => $home, 'teamplayer2_id' => $away,
        'projectteam1_id' => $home + 100, 'projectteam2_id' => $away + 100,
        'team1_result' => $a, 'team2_result' => $b, 'roundcode' => $round,
    ];
}

check(BillardRankingCalculator::calculate([]), [], 'empty ranking');
$rows = BillardRankingCalculator::calculate([
    fixture(1, 2, 3, 1, 'R1'),
    fixture(1, 2, 2, 2, 'R1'),
    fixture(2, 3, 4, 0, 'R2'),
]);
check(array_column($rows, 'teamplayerid'), [2, 1, 3], 'descending won points');
check([$rows[0]['totalG'], $rows[0]['totalV']], [8, 5], 'player two totals');
check([$rows[1]['totalG'], $rows[1]['totalV']], [6, 3], 'player one totals');
check($rows[1]['R1'], ['G' => 6, 'V' => 2], 'historical last loss per round');
check($rows[2]['totalG'], 0, 'zero score');
check($rows[0]['projectteamid'], 102, 'team association');
$rows = BillardRankingCalculator::calculate([
    fixture(1, 3, 2, 1, 'R1'),
    fixture(2, 4, 2, 0, 'R1'),
]);
check(array_slice(array_column($rows, 'teamplayerid'), 0, 2), [2, 1], 'ascending lost points tie break');
echo "Billard ranking regression tests passed.\n";
