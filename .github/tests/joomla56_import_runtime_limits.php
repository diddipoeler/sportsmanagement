<?php
/**
 * Regression tests for import runtime limit parsing and comparison.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ImportRuntimeLimits;

define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/admin/src/Helper/ImportRuntimeLimits.php';

/**
 * Compare actual and expected values strictly and report the failing case.
 * @param mixed $actual Value returned by the helper.
 * @param mixed $expected Expected value including its type.
 * @param string $label Test case identifier.
 * @return void
 */
function verifyLimit(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$maxG = intdiv(PHP_INT_MAX, 1073741824);
$memoryCases = [
    [1, 1], ['1024', 1024], ['128K', 131072], ['150M', 157286400],
    ['350m', 367001600], ['512M', 536870912], ['1G', 1073741824],
    [' 001K ', 1024], [PHP_INT_MAX, PHP_INT_MAX],
    [(string) $maxG . 'G', $maxG * 1073741824],
    [(string) ($maxG + 1) . 'G', null],
    [(string) PHP_INT_MAX . '0', null], [-1, null], ['-1', null],
    [0, null], ['0M', null], ['', null], ['1.5G', null],
    ['128MB', null], ['1T', null], ['1e6', null], ['1 M', null],
    [true, null], [false, null], [null, null], [1.5, null],
    [['128M'], null], [new stdClass(), null], [str_repeat('9', 25), null],
];
foreach ($memoryCases as $index => [$value, $expected]) {
    verifyLimit(ImportRuntimeLimits::memoryBytes($value), $expected, 'Memory parser ' . $index);
}

$raiseCases = [
    ['128M', '350M', true], ['512M', '150M', false],
    ['1G', '350M', false], ['1024M', '1G', false],
    ['512K', '1M', true], ['-1', '512M', false],
    ['256M', '-1', false], ['256M', 'junk', false],
    ['junk', '512M', false], ['256M', ['512M'], false],
];
foreach ($raiseCases as $index => [$current, $requested, $expected]) {
    verifyLimit(ImportRuntimeLimits::shouldRaiseMemory($current, $requested), $expected, 'Memory increase ' . $index);
}

$timeCases = [
    ['30', 480, true], [480, '480', false], [480, 30, false],
    [0, 480, false], ['0', '480', false], [30, 0, false],
    [30, -1, false], [30, '480junk', false], [30, true, false],
    [30, [], false], [30, 480.5, false], [30, '2147483648', false],
    [30, '2147483647', true], [false, 480, false],
];
foreach ($timeCases as $index => [$current, $requested, $expected]) {
    verifyLimit(ImportRuntimeLimits::shouldRaiseTime($current, $requested), $expected, 'Time increase ' . $index);
}

// Invalid requests must never change the process configuration.
$memoryBefore = ini_get('memory_limit');
$timeBefore = ini_get('max_execution_time');
ImportRuntimeLimits::apply([], new stdClass());
verifyLimit(ini_get('memory_limit'), $memoryBefore, 'Invalid memory request');
verifyLimit(ini_get('max_execution_time'), $timeBefore, 'Invalid time request');

echo "Import runtime limits regression: OK\n";
