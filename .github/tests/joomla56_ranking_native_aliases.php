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
define('JPATH_SITE', $root . '/site');
define('JPATH_ADMINISTRATOR', $root . '/admin');
require_once $root . '/site/src/Service/LegacyPresentationLoader.php';
$loader = \Diddipoeler\Component\SportsManagement\Site\Service\LegacyPresentationLoader::class;

if (($argv[1] ?? '') === 'native-first') {
    require_once $root . '/site/src/Legacy/Ranking/JSMRanking.php';
    $engine = ($native . 'JSMRanking')::getInstance();
    $loader::register();
} else {
    $loader::register();
    $engine = JSMRanking::getInstance();
}
$loader::register();
if (!class_exists('JSMRanking') || !class_exists('JSMRankingTeamClass', false)) {
    throw new RuntimeException('Ranking aliases not registered.');
}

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

foreach ([
    'site/src/Model/RankingLegacyModel.php',
    'site/src/Model/RankingalltimeCalculatorModel.php',
    'site/src/Model/NextmatchModel.php',
    'site/src/Model/TeaminfoModel.php',
    'site/src/Legacy/RankingCalculationAdapter.php',
    'site/src/Legacy/CurveRankingAdapter.php',
] as $file) {
    $source = file_get_contents($root . '/' . $file);
    if (!str_contains($source, 'use ' . $native . 'JSMRanking')
        || str_contains($source, '/helpers/ranking.php')
        || str_contains($source, 'new \\JSMRankingTeamClass')
        || str_contains($source, '\\JSMRanking::getInstance')) {
        throw new RuntimeException('Native ranking consumer depends on a legacy entry point: ' . $file);
    }
}

echo "Native and historical ranking aliases: OK\n";
