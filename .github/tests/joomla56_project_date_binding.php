<?php
/**
 * Verify project table date binding before SQL writes.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class SportsManagementTable {
        public array $bound = [];
        public string $error = '';
        /** Record the values passed to the underlying Joomla table binding. */
        public function bind($src, $ignore = []) { $this->bound = $src; return true; }
        /** Record validation errors without touching the actual database. */
        public function setError($error) { $this->error = $error; }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Helper/SportsManagementDateHelper.php';
    require dirname(__DIR__, 2) . '/admin/src/Table/ProjectTable.php';
    $class = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Table\ProjectTable::class);
    $table = $class->newInstanceWithoutConstructor();
    error_reporting(E_ALL);
    set_error_handler(static function ($severity, $message, $file, $line) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    foreach (['start_date', 'end_date'] as $field) {
        foreach ([
            ['01-08-1959', '1959-08-01'],
            ['1959-08-01', '1959-08-01'],
            ['01.08.1959', '1959-08-01'],
            ['01/08/1959', '1959-08-01'],
            [' 29-02-2024 ', '2024-02-29'],
            ['', null], [null, null], ['0000-00-00', null], ['00-00-0000', null],
        ] as [$input, $expected]) {
            if (!$table->bind([$field => $input]) || $table->bound[$field] !== $expected) {
                throw new RuntimeException('Unexpected project date binding: ' . $field);
            }
        }
        foreach (['31-02-2024', '29-02-2025', '1959-13-01', '01-08.1959', '0001-01-01', [], 19590801, true, "1959-08-01\0", str_repeat(' ', 40) . '1959-08-01'] as $input) {
            $table->bound = [];
            if ($table->bind([$field => $input]) !== false || $table->bound !== []) {
                throw new RuntimeException('Invalid project date passed to parent binding: ' . $field);
            }
        }
    }
    if (!$table->bind((object) ['start_date' => '01-08-1959', 'end_date' => 'invalid'], 'end_date')
        || $table->bound['start_date'] !== '1959-08-01') {
        throw new RuntimeException('Object input or ignored field handling failed.');
    }
    echo "Project date binding regression passed.\n";
}
