<?php
/**
 * Verify historical paired points display in native ranking tables.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
require $root . '/site/src/Helper/RankingPresentationHelper.php';
require $root . '/site/src/Service/RankingRow.php';
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper as Presentation;
use Diddipoeler\Component\SportsManagement\Site\Service\RankingRow;

$row = new RankingRow(10);
$row->sum_points = 21.0;
$row->start_points = 3.0;
$row->neg_points = 12.0;
$cases = [
    [$row, 'OLDNEGPOINTS', '24:12'],
    [$row, 'POINTS', '24'],
    [$row, 'NEGPOINTS', '12'],
    [(object) ['sum_points' => 8, 'neg_points' => 3], 'OLDNEGPOINTS', '8:3'],
    [(object) ['sum_points' => 0, 'neg_points' => 0], 'OLDNEGPOINTS', '0:0'],
    [(object) ['sum_points' => -2, 'neg_points' => 5], 'OLDNEGPOINTS', '-2:5'],
    [(object) ['sum_points' => 2.5, 'neg_points' => 1.5], 'OLDNEGPOINTS', '2.5:1.5'],
    [(object) [], 'OLDNEGPOINTS', '0:0'],
    [$row, ' oldnegpoints ', '24:12'],
];
foreach ($cases as [$team, $code, $expected]) {
    $actual = Presentation::value($team, $code);
    if ($actual !== $expected) {
        throw new RuntimeException($code . ': expected ' . $expected . ', got ' . $actual);
    }
}
$rows = [10 => $row, 20 => (object) ['sum_points' => 2, 'neg_points' => 3]];
if (Presentation::sortKey('OLDNEGPOINTS') !== 'negpoints'
    || array_keys(Presentation::sort($rows, 'negpoints', 'ASC')) !== [20, 10]
    || array_keys(Presentation::sort($rows, 'negpoints', 'DESC')) !== [10, 20]) {
    throw new RuntimeException('Historical negative-points sorting changed.');
}
echo "OLDNEGPOINTS presentation and sorting regressions passed.\n";
