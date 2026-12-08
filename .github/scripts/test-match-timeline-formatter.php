<?php
/**
 * Standalone regression test for match timeline calculations.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
if (PHP_SAPI !== 'cli') { exit(1); }
define('_JEXEC', 1);
require __DIR__ . '/../../site/src/Service/MatchResultFormatter.php';
require __DIR__ . '/../../site/src/Service/MatchTimelineFormatter.php';
use Diddipoeler\Component\SportsManagement\Site\Service\MatchTimelineFormatter as Timeline;
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$project = (object) ['game_regular_time' => '90', 'add_time' => '30'];
$cases = [
    [Timeline::duration($project, (object) ['match_result_type' => 0]), 90.0],
    [Timeline::duration($project, (object) ['match_result_type' => 1]), 120.0],
    [Timeline::duration($project, (object) ['match_result_type' => 2]), 90.0],
    [Timeline::duration($project, (object) ['match_result_type' => 2, 'team1_result_ot' => 0]), 120.0],
    [Timeline::duration($project, (object) ['match_result_type' => 99]), 90.0],
    [Timeline::duration(null, null), 0.0],
    [Timeline::duration((object) ['game_regular_time' => '-90', 'add_time' => 'invalid'], (object) ['match_result_type' => 1]), 0.0],
    [Timeline::percentage(45, 90), 50.0],
    [Timeline::percentage(90, 0), 0.0],
    [Timeline::percentage(null, 90), 0.0],
    [Timeline::percentage(-5, 90), 0.0],
    [Timeline::percentage(95, 90), 100.0],
    [Timeline::percentage('invalid', 90), 0.0],
    [Timeline::percentage(1, INF), 0.0],
];
foreach ($cases as $index => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException('Failed case ' . $index . ': ' . var_export($actual, true));
    }
}
echo "Match timeline regression passed.\n";
