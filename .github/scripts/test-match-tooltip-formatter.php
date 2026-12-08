<?php
/**
 * Regression test for safe match tooltip attribute formatting.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
if (PHP_SAPI !== 'cli') { exit(1); }
define('_JEXEC', 1);
require __DIR__ . '/../../site/src/Service/MatchTooltipFormatter.php';
use Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter as Tooltip;
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$cases = [
    [Tooltip::attribute('" < > &'), '&quot; &lt; &gt; &amp;'],
    [Tooltip::text('<script>'), '&lt;script&gt;'],
    [Tooltip::image('images/a.png', 'auto', 13), '<img src="images/a.png" height="13" width="auto" />'],
    [Tooltip::image('a" onerror="x', '-2', -3), '<img src="a&quot; onerror=&quot;x" height="0" width="0" />'],
    [html_entity_decode(Tooltip::attribute(Tooltip::image('a&b.png') . Tooltip::text('<name>')), ENT_QUOTES, 'UTF-8'), '<img src="a&amp;b.png" height="0" width="auto" />&lt;name&gt;'],
];
foreach ($cases as $index => [$actual, $expected]) {
    if ($actual !== $expected) {
        throw new RuntimeException('Failed case ' . $index . ': ' . var_export($actual, true));
    }
}
echo "Match tooltip regression passed.\n";
