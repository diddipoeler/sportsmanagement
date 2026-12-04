<?php
/**
 * Regression coverage for shared XML season-person assignments.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlSeasonPersonRelationService;
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlSeasonPersonRelationService.php';

    final class RelationQuery {
        public array $bindings = [];
        public array $conditions = [];
        /** Capture the count expression. */
        public function select(string $field): self { return $this; }
        /** Capture the target relation table. */
        public function from(string $table): self { return $this; }
        /** Retain each lookup constraint. */
        public function where(string $condition): self { $this->conditions[] = $condition; return $this; }
        /** Record the typed identifier binding. */
        public function bind(string $name, int $value, string $type): self { $this->bindings[$name] = $value; return $this; }
    }

    final class RelationDatabase implements \Joomla\Database\DatabaseInterface {
        public array $queries = [];
        public array $writes = [];
        public mixed $count = '0';
        public bool $success = true;
        /** Create a fresh relation query. */
        public function createQuery(): RelationQuery { return new RelationQuery(); }
        /** Preserve trusted identifiers for assertions. */
        public function quoteName(string $name): string { return $name; }
        /** Record the pending lookup. */
        public function setQuery(RelationQuery $query): void { $this->queries[] = $query; }
        /** Return the simulated count of existing relations. */
        public function loadResult(): mixed { return $this->count; }
        /** Capture the attempted insertion and its configured outcome. */
        public function insertObject(string $table, object $row): bool {
            $this->writes[] = [$table, get_object_vars($row)];
            return $this->success;
        }
    }

    /** Assert a relation invariant independently of PHP assertion settings. */
    function verifyRelation(bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $db = new RelationDatabase();
    $service = new XmlSeasonPersonRelationService($db);
    $service->ensure(0, 3);
    $service->ensure(7, -1);
    verifyRelation($db->queries === [] && $db->writes === [], 'Invalid identifiers reached database');
    $service->ensure(7, 3);
    $service->ensure(7, 3);
    verifyRelation(count($db->queries) === 1 && count($db->writes) === 1, 'Inserted relation was not reused');
    verifyRelation($db->queries[0]->bindings === [':personId' => 7, ':seasonId' => 3, ':teamId' => 0, ':personType' => 1], 'Lookup scope changed');
    verifyRelation($db->writes[0] === ['#__sportsmanagement_season_person_id', ['person_id' => 7, 'season_id' => 3, 'team_id' => 0, 'persontype' => 1]], 'Incorrect relation inserted');
    $service->ensure(7, 4);
    $service->ensure(8, 3);
    verifyRelation(count($db->queries) === 3 && count($db->writes) === 3, 'Different relations shared cache key');

    $db->count = '1';
    $fresh = new XmlSeasonPersonRelationService($db);
    $fresh->ensure(7, 3);
    $fresh->ensure(7, 3);
    verifyRelation(count($db->queries) === 4 && count($db->writes) === 3, 'Existing relation or fresh instance handled incorrectly');

    $db->count = '0';
    $db->success = false;
    try {
        $fresh->ensure(9, 3);
        throw new LogicException('Failed insertion accepted');
    } catch (RuntimeException $error) {
        verifyRelation($error->getCode() === 500, 'Wrong insertion failure');
    }
    $db->success = true;
    $fresh->ensure(9, 3);
    $fresh->ensure(9, 3);
    verifyRelation(count($db->queries) === 6 && count($db->writes) === 5, 'Failed insertion cached or successful retry not reused');
    echo "XML season person relation regression: OK\n";
}
