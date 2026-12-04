<?php
/**
 * Regression coverage for historical XML country identifiers.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportCountry;

define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportCountry.php';

/**
 * Verify a legacy identifier without relying on PHP assertion settings.
 * @param string $input Imported country value.
 * @param string $expected Historical mapping or unchanged input.
 * @return void
 */
function verifyCountry(string $input, string $expected): void
{
    if (XmlImportCountry::normalise($input) !== $expected) {
        throw new RuntimeException('Unexpected country mapping for ' . var_export($input, true));
    }
}

$cases = [
    ['', ''], ['   ', ''], ['0', ''], ['000', ''],
    ['1', 'AFG'], ['81', 'DEU'], ['081', 'DEU'], [' 81 ', 'DEU'],
    ['235', 'YEM'], ['236', '236'], ['237', '237'],
    ['238', 'ZMB'], ['239', 'ZWE'], ['240', 'ENG'], ['241', 'SCO'],
    ['242', 'WAL'], ['243', 'ALA'], ['244', 'NEI'], ['245', 'MNE'],
    ['246', 'SRB'], ['247', '247'], ['999', '999'],
    ['99999999999999999999999999', '99999999999999999999999999'],
    ['DEU', 'DEU'], [' deu ', 'deu'], ['GBR', 'GBR'], ['XXX', 'XXX'],
    ['-81', '-81'], ['+81', '+81'], ['81.0', '81.0'],
    ['8e1', '8e1'], ['Deutschland', 'Deutschland'],
];

// Repeat in reverse order to exercise the already initialised mapping.
foreach ([$cases, array_reverse($cases)] as $pass) {
    foreach ($pass as [$input, $expected]) {
        verifyCountry($input, $expected);
    }
}
echo "XML import country regression: OK\n";
