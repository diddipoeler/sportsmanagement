<?php
/**
 * Standalone regression test for match result presentation.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
if (PHP_SAPI !== 'cli') { exit(1); }
define('_JEXEC', 1);
require __DIR__ . '/../../site/src/Service/MatchResultFormatter.php';
use Diddipoeler\Component\SportsManagement\Site\Service\MatchResultFormatter as Formatter;
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$match = (object) ['team1_result_split' => '0;2;;<x>', 'team2_result_split' => null,
    'team1_result' => 0, 'team2_result_decision' => 3, 'team1_result_so' => 0];
$cases = [
    [Formatter::periods(null, 3), false],
    [Formatter::periods($match, 5), true],
    [Formatter::periods($match, 5, 1), '0<br/>2<br/>&lt;x&gt;<br/>'],
    [Formatter::periods($match, 1, 1), '0<br/>'],
    [Formatter::periods($match, 5, 2), ''],
    [Formatter::periods((object) ['alt_decision' => 1], 3), false],
    [Formatter::score($match, false, 1), 0],
    [Formatter::score($match, true, 2), 3],
    [Formatter::score(null, false, 1), null],
    [Formatter::extra($match, 'so'), '0 : '],
    [Formatter::extra($match, 'ot'), false],
];
foreach ($cases as $index => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException('Failed case ' . $index . ': ' . var_export($actual, true));
    }
}
echo "Match result formatter regression passed.\n";
