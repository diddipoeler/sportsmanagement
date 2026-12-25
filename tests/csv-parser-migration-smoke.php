<?php
/**
 * Standalone CSV parser migration smoke test.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);
define('_JEXEC', 1);
require_once dirname(__DIR__) . '/admin/src/Helper/CsvParser.php';

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CsvParser;

function checkCsv(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$csv = "Spielberichtsnummer;Name;Hinweis\n00123;Muster;\"A;B\"\n00456;Test;C\n";
$parser = new CsvParser();
checkCsv($parser->auto($csv) === ';', 'Delimiter detection failed');
checkCsv(count($parser->data) === 2, 'Row count mismatch');
checkCsv($parser->data[0]['Spielberichtsnummer'] === '00123', 'Leading zeros lost');
checkCsv($parser->data[0]['Hinweis'] === 'A;B', 'Quoted field changed');
$adapter = new CsvParser();
$adapter->delimiter = ';';
$adapter->parseCSV($csv);
checkCsv($adapter->data === $parser->data, 'parseCSV method output differs');
echo "CSV parser migration smoke test passed.\n";
