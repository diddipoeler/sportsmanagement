<?php
/**
 * Regression coverage for bounded XML import success reports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportSuccessReport;

define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';

/**
 * Assert a report invariant and identify the failing scenario.
 * @param bool $condition Expected invariant.
 * @param string $message Diagnostic for a failed assertion.
 * @return void
 */
function verifySuccessReport(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$report = new XmlImportSuccessReport();
verifySuccessReport($report->summary() === '', 'Empty report has a summary');
for ($i = 0; $i < 1000; ++$i) {
    verifySuccessReport($report->allowsDetail($i % 2 === 0 ? 'player' : 'staff'), 'Detail limit reached prematurely');
}
verifySuccessReport($report->summary() === '', 'Exactly 1000 successes produced a summary');
for ($i = 0; $i < 5000; ++$i) {
    verifySuccessReport(!$report->allowsDetail('player'), 'Excess detail was allowed');
}
verifySuccessReport(!$report->allowsDetail('staff'), 'Category incorrectly reset detail limit');
verifySuccessReport(!$report->allowsDetail('<tag>&"'), 'Escaping test was not summarized');
$expected = '<span style="color:green">Additional prepared player: </span><strong>5000</strong><br />'
    . '<span style="color:green">Additional prepared staff: </span><strong>1</strong><br />'
    . '<span style="color:green">Additional prepared &lt;tag&gt;&amp;&quot;: </span><strong>1</strong><br />';
verifySuccessReport($report->summary() === $expected, 'Summary counts or escaping changed');
verifySuccessReport($report->summary() === $expected, 'Rendering consumed counters');
verifySuccessReport(str_contains($report->summary('<created>'), 'Additional &lt;created&gt; player:'), 'Action was not escaped');
$fresh = new XmlImportSuccessReport();
verifySuccessReport($fresh->summary() === '' && $fresh->allowsDetail('player'), 'Report state leaked between instances');
verifySuccessReport($report->summary() === $expected, 'Fresh report modified existing state');

echo "XML import success report regression: OK\n";
