<?php
/**
 * Verify the native country table rejects deletion of referenced countries.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType {
        const INTEGER = 'int';
        const STRING = 'string';
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Return the requested language key in the test fixture. */
        public static function _($key): string { return $key; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class SportsManagementTable {
        public $id = 7;
        public array $deleted = [];
        public string $error = '';
        /** Keep the injected test connection for reference queries. */
        public function __construct($table, $key, private $db, $resolved = false) {}
        /** Return the connection used for both reads and deletion. */
        public function getDatabase() { return $this->db; }
        /** Capture deletion calls without changing a real database. */
        public function delete($pk = null) { $this->deleted[] = $pk; return true; }
        /** Capture the user-facing validation message. */
        public function setError($error) { $this->error = $error; }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Table/JlextcountryTable.php';
    final class QueryFixture {
        public string $table = '';
        public string $condition = '';
        public array $values = [];
        /** Preserve the fluent query interface for a selected expression. */
        public function select($expression) { return $this; }
        /** Capture the table used for the reference query. */
        public function from($table) { $this->table = $table; return $this; }
        /** Capture the country reference column and placeholder. */
        public function where($condition) { $this->condition = $condition; return $this; }
        /** Capture the parameter value and its database type. */
        public function bind($key, $value, $type) { $this->values[$key] = [$value, $type]; return $this; }
    }
    final class DatabaseFixture implements \Joomla\Database\DatabaseInterface {
        public array $columns = [];
        public array $references = [];
        public array $checks = [];
        public bool $missing = false;
        public bool $failure = false;
        public ?QueryFixture $query = null;
        /** Create an isolated reference query for the native table. */
        public function createQuery() { return new QueryFixture(); }
        /** Preserve identifiers for direct assertions without SQL execution. */
        public function quoteName($name) { return $name; }
        /** Return the effective prefix of the selected database. */
        public function getPrefix() { return 'test_'; }
        /** List only the tables available in the active schema fixture. */
        public function getTableList() {
            if ($this->failure) { throw new RuntimeException('private connection details'); }
            return array_keys($this->columns);
        }
        /** Return the installed column definitions for the requested table. */
        public function getTableColumns($table) { return $this->columns[$table]; }
        /** Capture the query and its optional result limit. */
        public function setQuery($query, $offset = 0, $limit = 0) { $this->query = $query; }
        /** Return the country row with both reference codes. */
        public function loadObject() {
            if ($this->query->values !== [':countryId' => [7, 'int']]) {
                throw new LogicException('Unexpected country identifier binding.');
            }
            return $this->missing ? null : (object) ['alpha2' => 'DE', 'alpha3' => 'DEU'];
        }
        /** Simulate the existence query and verify bound reference values. */
        public function loadResult() {
            $field = explode(' = ', $this->query->condition)[0];
            $code = $field === 'country_code' ? 'DE' : 'DEU';
            if ($this->query->values !== [':countryCode' => [$code, 'string']]) {
                throw new LogicException('Unexpected country code binding.');
            }
            $key = $this->query->table . '.' . $field;
            $this->checks[] = $key;
            return in_array($key, $this->references, true) ? 1 : null;
        }
    }
    $db = new DatabaseFixture();
    $fields = [
        'associations' => ['country'], 'federations' => ['country'],
        'club' => ['country', 'country_geocode'], 'club_names' => ['country'],
        'dfbkey' => ['country'], 'league' => ['country'],
        'person' => ['country', 'address_country', 'second_country'],
        'playground' => ['country'], 'rosterposition' => ['country'],
        'agegroup' => ['country'], 'position_ringen' => ['country'],
        'confidential' => ['country'], 'countries_gazetteer' => ['country_code'],
        'countries_plz' => ['country_code'],
    ];
    $expected = [];
    foreach ($fields as $suffix => $columns) {
        $tableName = 'test_sportsmanagement_' . $suffix;
        $db->columns[$tableName] = array_fill_keys($columns, 'varchar');
        foreach ($columns as $column) { $expected[] = $tableName . '.' . $column; }
    }
    $table = new \Diddipoeler\Component\SportsManagement\Administrator\Table\JlextcountryTable($db, true);
    foreach ($expected as $reference) {
        $db->references = [$reference];
        if ($table->delete(7) !== false || $table->deleted !== []
            || $table->error !== 'COM_SPORTSMANAGEMENT_COUNTRY_IN_USE') {
            throw new RuntimeException('Referenced country was not protected: ' . $reference);
        }
    }
    $db->references = [];
    $db->checks = [];
    if (!$table->delete('7') || $table->deleted !== [7] || $db->checks !== $expected) {
        throw new RuntimeException('Unreferenced country did not pass all checks.');
    }
    $db->columns = ['test_sportsmanagement_club' => ['country' => 'varchar']];
    $db->checks = [];
    if (!$table->delete() || $db->checks !== ['test_sportsmanagement_club.country']) {
        throw new RuntimeException('Legacy schema compatibility failed.');
    }
    $db->failure = true;
    if ($table->delete(7) !== false || $table->error !== 'JLIB_APPLICATION_ERROR_DELETE_FAILED') {
        throw new RuntimeException('Database failure must block deletion.');
    }
    $db->failure = false;
    $db->missing = true;
    if ($table->delete(7) !== false) { throw new RuntimeException('Missing country accepted.'); }
    foreach ([0, -1, [], true, '7x', '99999999999999999999999999'] as $invalid) {
        if ($table->delete($invalid) !== false) { throw new RuntimeException('Invalid country ID accepted.'); }
    }
    if ($table->deleted !== [7, 7]) { throw new RuntimeException('Unexpected deletion calls.'); }
    echo "Country reference protection passed.\n";
}
