<?php
/**
 * Exercise native and historical ranking entry points without a Joomla runtime.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
$native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Legacy\\Ranking\\';
$bridge = $root . '/site/helpers/ranking.php';

if (($argv[1] ?? '') === 'native-first') {
    require_once $root . '/site/src/Legacy/Ranking/JSMRanking.php';
    $engine = ($native . 'JSMRanking')::getInstance();
    require $bridge;
} else {
    require $bridge;
    $engine = JSMRanking::getInstance();
}
require $bridge;

foreach (['JSMRanking', 'JSMRankingTeamClass'] as $name) {
    if ((new ReflectionClass($name))->getName() !== $native . $name) {
        throw new RuntimeException('Unexpected ranking alias: ' . $name);
    }
}

$extension = new class extends JSMRanking {};
if (!($engine instanceof JSMRanking) || !($extension instanceof JSMRanking)) {
    throw new RuntimeException('Sport-specific ranking inheritance changed.');
}

$team = new JSMRankingTeamClass();
$team->sum_points = 9;
$team->setStartpoints(3);
$team->setPtid(42);
if ($team->getPoints() !== 12 || $team->getPoints(false) !== 9 || $team->getPtid() !== 42) {
    throw new RuntimeException('Ranking team point or identifier semantics changed.');
}

echo "Native and historical ranking aliases: OK\n";
