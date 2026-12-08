<?php
/**
 * Verify round editor date validation before the database binding.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS {
    final class Factory {
        /** Return the timestamp fixture used by the real date helper. */
        public static function getDate($timestamp): object {
            return new \DateTimeImmutable('@' . $timestamp);
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class SportsManagementTable {
        public array $bound = [];
        /** Record the values passed to the underlying Joomla table binding. */
        public function bind($src, $ignore = []) { $this->bound = $src; return true; }
        /** Record a validation error without executing any database writes. */
        public function setError($error) {}
    }
}
namespace {
    define('_JEXEC', 1);
    date_default_timezone_set('UTC');
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Helper/SportsManagementDateHelper.php';
    require $root . '/admin/src/Table/RoundTable.php';
    $class = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Table\RoundTable::class);
    $table = $class->newInstanceWithoutConstructor();
    foreach (['round_date_first' => 'rdatefirst_timestamp', 'round_date_last' => 'rdatelast_timestamp'] as $field => $timestamp) {
        foreach ([
            ['01-08-1959', '1959-08-01'], ['29.02.2024', '2024-02-29'],
            ['13/11/2026', '2026-11-13'], ['2026-11-13', '2026-11-13'],
            ['', null], [null, null], ['0000-00-00', null],
        ] as [$input, $expected]) {
            if (!$table->bind([$field => $input]) || $table->bound[$field] !== $expected
                || $table->bound[$timestamp] !== ($expected === null ? 0 : strtotime($expected))) {
                throw new RuntimeException('Unexpected round date or timestamp.');
            }
        }
        foreach (['31-02-2024', '2025-02-29', '0001-01-01', '2026-11-13 12:00:00', "2026-11-13\0", [], 20261113] as $input) {
            $table->bound = [];
            if ($table->bind([$field => $input]) !== false || $table->bound !== []) {
                throw new RuntimeException('Invalid round date reached table binding.');
            }
        }
    }
    if (!$table->bind(['round_date_first' => 'invalid'], 'round_date_first')
        || isset($table->bound['rdatefirst_timestamp'])) {
        throw new RuntimeException('Ignored round date unexpectedly generated a timestamp.');
    }
    echo "Round editor date binding regression passed.\n";
}
