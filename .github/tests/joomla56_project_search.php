<?php
/**
 * Exercise the real project list query and reference-bound filter values.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Database {
    final class ParameterType {
        const STRING = 'string';
        const INTEGER = 'int';
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementListModel {
        public array $values = [];
        /** Return the supplied test state. */
        public function getState($key = null, $default = null) { return $this->values[$key] ?? $default; }
        /** Supply a query fixture that preserves actual PHP references. */
        protected function getDatabase() { return new \ProjectSearchDatabase(); }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Model/ProjectsModel.php';
    final class ProjectSearchQuery {
        public array $bindings = [];
        public array $conditions = [];
        /** Record query operations without requiring a database server. */
        public function __call($method, $args) { return $this; }
        /** Record WHERE clauses. */
        public function where($condition) { $this->conditions[] = $condition; return $this; }
        /** Preserve parameter references just as Joomla does. */
        public function bind($key, &$value, $type) { $this->bindings[$key] =& $value; return $this; }
        /** Supply a subquery representation. */
        public function __toString(): string { return 'SELECT COUNT(*)'; }
    }
    final class ProjectSearchDatabase {
        /** Create a fresh query fixture. */
        public function createQuery() { return new ProjectSearchQuery(); }
        /** Quote SQL identifiers for structural assertions. */
        public function quoteName($name, $alias = null) { return $name . ($alias ? ' AS ' . $alias : ''); }
        /** Quote constant SQL values. */
        public function quote($value) { return "'" . $value . "'"; }
    }
    $class = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectsModel::class);
    $model = $class->newInstanceWithoutConstructor();
    $model->values = ['filter.search' => "O'Neil 100%_!", 'filter.search_league' => 7,
        'filter.season' => 13, 'filter.sports_type' => 3, 'filter.search_agegroup' => 5,
        'filter.userfields' => 9, 'filter.state' => '1'];
    $query = $class->getMethod('getListQuery')->invoke($model);
    $expected = [':projectSearch' => "%O'Neil 100%!_!!%", ':filterLeagueId' => 7,
        ':filterSeasonId' => 13, ':filterSportsTypeId' => 3, ':filterAgegroupId' => 5,
        ':userFieldTemplate' => 'project', ':userFieldId' => 9, ':projectPublished' => 1];
    foreach ($expected as $key => $value) {
        if (($query->bindings[$key] ?? null) !== $value) {
            throw new RuntimeException('Unexpected project parameter: ' . $key);
        }
    }
    if (!str_contains(implode(' ', $query->conditions), "LOWER(p.name) LIKE LOWER(:projectSearch) ESCAPE '!'")) {
        throw new RuntimeException('Wildcard substring search clause missing');
    }
    foreach ([
        ['Bundesliga', '%Bundesliga%'],
        ['westfalen%gelsenkirch', '%westfalen%gelsenkirch%'],
        ['Westfalen%%Gelsenkirchen', '%Westfalen%%Gelsenkirchen%'],
        ['A_B', '%A!_B%'],
        ['  Liga  ', '%Liga%'],
        ['0', '%0%'],
        ['100%_', '%100%!_%'],
        ['!', '%!!%'],
    ] as [$term, $pattern]) {
        $model->values = ['filter.search' => $term];
        $query = $class->getMethod('getListQuery')->invoke($model);
        if (($query->bindings[':projectSearch'] ?? null) !== $pattern) {
            throw new RuntimeException('Unexpected LIKE pattern for ' . $term);
        }
    }
    $model->values = ['filter.search' => ''];
    $query = $class->getMethod('getListQuery')->invoke($model);
    if (isset($query->bindings[':projectSearch'])) { throw new RuntimeException('Cleared search remains active'); }
    echo "Project search parameter regression passed.\n";
}
