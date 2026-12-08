<?php
/**
 * Verify the native match table validates SQL date and clock values.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS {
    final class Factory {
        /** Provide the timestamp object used by the administrator date helper. */
        public static function getDate($timestamp): object { return new \DateTimeImmutable('@' . $timestamp); }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class SportsManagementTable {
        public array $bound = [];
        /** Capture validated values without connecting to a real SQL database. */
        public function bind($src, $ignore = []) { $this->bound = $src; return true; }
        /** Accept the validation error reported by the native match table. */
        public function setError($error) {}
    }
}
namespace {
    define('_JEXEC', 1);
    date_default_timezone_set('UTC');
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Helper/SportsManagementDateHelper.php';
    require $root . '/admin/src/Table/MatchTable.php';
    $table = (new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Table\MatchTable::class))->newInstanceWithoutConstructor();
    foreach ([
        ['01-08-1959 15:30', '1959-08-01 15:30:00'],
        ['08.12.2026 18:15:59', '2026-12-08 18:15:59'],
        ['08/12/2026 18:15', '2026-12-08 18:15:00'],
        ['2026-12-08T18:15:00', '2026-12-08 18:15:00'],
        ['2024-02-29 00:00:00', '2024-02-29 00:00:00'],
        ['0000-00-00 00:00:00', '0000-00-00 00:00:00'],
    ] as [$input, $expected]) {
        if (!$table->bind(['match_date' => $input]) || $table->bound['match_date'] !== $expected
            || $table->bound['match_timestamp'] !== ($expected === '0000-00-00 00:00:00' ? 0 : strtotime($expected))) {
            throw new RuntimeException('Match date normalization failed.');
        }
    }
    foreach (['2025-02-29 18:00', '31-02-2026 18:00', '2026-12-08 24:00', '2026-12-08 18:60', '2026-12-08 18:00:60', '2026-12-08', '', null, [], "2026-12-08 18:00\0"] as $input) {
        $table->bound = [];
        if ($table->bind(['match_date' => $input]) !== false || $table->bound !== []) {
            throw new RuntimeException('Invalid match date reached database binding.');
        }
    }
    if (!$table->bind(['id' => 5]) || isset($table->bound['match_timestamp'])) {
        throw new RuntimeException('Omitted match date changed scheduling metadata.');
    }
    echo "Match date and clock binding regression passed.\n";
}
