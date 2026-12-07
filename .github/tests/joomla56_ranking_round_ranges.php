<?php
/**
 * Verify ranking ranges using non-sequential round IDs in competition order.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') || define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Legacy/RankingCalculationAdapter.php';

use Diddipoeler\Component\SportsManagement\Site\Legacy\RankingCalculationAdapter;

/**
 * Invoke the actual range resolver and compare its inclusive endpoints.
 * @param array $ids Round IDs in competition order.
 * @param int $current Current round ID.
 * @param int $from Requested starting round.
 * @param int $to Requested ending round.
 * @param int $part Requested season half (zero for custom range).
 * @param array $expected Expected inclusive endpoints.
 */
function checkRange(array $ids, int $current, int $from, int $to, int $part, array $expected): void
{
    $rounds = array_map(static fn ($id) => (object) ['id' => $id], $ids);
    $method = new ReflectionMethod(RankingCalculationAdapter::class, 'resolveRange');
    $actual = $method->invoke(null, $rounds, $ids[0] ?? 0, $ids[count($ids)-1] ?? 0, $current, $from, $to, $part);
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected ranking range: ' . json_encode([$ids, $current, $from, $to, $part, $expected, $actual]));
    }
}

checkRange([40, 7, 81, 3], 81, 0, 0, 1, [40, 7]);
checkRange([40, 7, 81, 3], 81, 0, 0, 2, [81, 3]);
checkRange([40, 7, 81, 3, 92], 81, 0, 0, 1, [40, 81]);
checkRange([40, 7, 81, 3, 92], 81, 0, 0, 2, [3, 92]);
checkRange([40], 40, 0, 0, 1, [40, 40]);
checkRange([40], 40, 0, 0, 2, [40, 40]);
checkRange([40, 7, 81, 3], 81, 0, 0, 0, [40, 81]);
checkRange([40, 7, 81, 3], 81, 3, 7, 0, [7, 3]);
checkRange([40, 7, 81, 3], 81, 999, 888, 0, [40, 81]);
checkRange([40, 7, 81, 3], 999, 0, 0, 0, [40, 3]);
checkRange([], 0, 0, 0, 0, [0, 0]);
echo "Ranking range regression: 11 cases passed.\n";
