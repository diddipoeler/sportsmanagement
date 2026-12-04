<?php
/**
 * Regression coverage for XML project name validation before reference writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const STRING = 'string'; public const INTEGER = 'integer'; }
}
namespace Joomla\CMS\Component {
    final class ComponentHelper {
        /** Provide isolated component parameters. */
        public static function getParams(string $component): self { return new self(); }
        /** Return the supplied default without loading Joomla. */
        public function get(string $key, mixed $default): mixed { return $default; }
    }
}
namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Preserve input for deterministic project alias tests. */
        public static function stringURLSafe(string $value): string { return $value; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectReferenceImportService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportFieldFilter.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportName.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlReferenceLookupService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlSportTypeLookupService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectCoreImportService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectReferenceImportService.php';

    final class NameQuery
    {
        public string $name = '';
        public array $bindings = [];
        /** Accept the project ID projection. */
        public function select(string|array $field): self { return $this; }
        /** Accept the project table. */
        public function from(string $table): self { return $this; }
        /** Accept the bound project name predicate. */
        public function where(string $condition): self { return $this; }
        /** Capture the normalised project name for duplicate lookup. */
        public function bind(string $key, string|int $value, string $type): self
        {
            $this->bindings[$key] = $value;
            if (in_array($key, [':class', ':id'], true)) {
                return $this;
            }
            if (!in_array($key, [':projectName', ':name'], true) || $type !== 'string') {
                throw new LogicException('Unexpected project name binding');
            }
            $this->name = $value;
            return $this;
        }
    }

    final class NameDatabase implements DatabaseInterface
    {
        public int $reads = 0;
        public int $writes = 0;
        public ?int $existing = null;
        public string $name = '';
        public array $referenceNames = [];
        public array $objects = [];
        public array $scalarResults = [];
        public array $schemaReads = [];
        public array $inserted = [];
        public array $columns = [];
        public bool $allowWrites = false;
        /** Count queries to prove invalid input is rejected before database access. */
        public function createQuery(): NameQuery { ++$this->reads; return new NameQuery(); }
        /** Return the identifier unchanged for this isolated fixture. */
        public function quoteName(string $name): string { return $name; }
        /** Capture the lookup value used by the production service. */
        public function setQuery(NameQuery $query, int $offset, int $limit): void { $this->name = $query->name; }
        /** Simulate a missing or existing project. */
        public function loadResult(): ?int { return $this->scalarResults === [] ? $this->existing : array_shift($this->scalarResults); }
        /** Simulate reuse of existing reference data and capture the lookup name. */
        public function loadObject(): object
        {
            $this->referenceNames[] = $this->name;
            return $this->objects === [] ? (object) ['id' => count($this->referenceNames), 'name' => $this->name] : array_shift($this->objects);
        }
        /** Fail immediately if validation unexpectedly permits a reference write. */
        public function insertObject(string $table, object $row): bool
        {
            ++$this->writes;
            if (!$this->allowWrites) {
                throw new LogicException('Unexpected reference write');
            }
            $this->inserted[] = [$table, clone $row];
            return true;
        }
        /** Record the schema requested by the core writer. */
        public function getTableColumns(string $table): array
        {
            $this->schemaReads[] = $table;
            return $this->columns;
        }
        /** Return a deterministic new project identifier. */
        public function insertid(): int { return 73; }
    }

    /** Assert a project-name validation invariant. */
    function verifyName(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    /** Require the specified validation status from the public import entry point. */
    function expectNameFailure(NameDatabase $db, array $post, array $data, int $code): void
    {
        try {
            (new XmlProjectReferenceImportService($db))->prepare($post, $data, '14');
        } catch (RuntimeException $exception) {
            verifyName($exception->getCode() === $code, 'Unexpected validation status');
            return;
        }
        throw new LogicException('Expected validation failure');
    }

    $data = ['project' => (object) []];
    foreach ([[], ['name' => null], ['name' => []], ['name' => new stdClass()], ['name' => ''], ['name' => "  \t\n"]] as $post) {
        $db = new NameDatabase();
        expectNameFailure($db, $post, $data, 400);
        verifyName($db->reads === 0 && $db->writes === 0, 'Invalid name reached database');
    }

    $db = new NameDatabase();
    expectNameFailure($db, ['name' => 'League'], [], 400);
    verifyName($db->reads === 0 && $db->writes === 0, 'Invalid project reached database');

    $db = new NameDatabase();
    $db->existing = 42;
    expectNameFailure($db, ['name' => '  ' . str_repeat('A', 110) . '  '], $data, 409);
    verifyName($db->name === str_repeat('A', 99), 'Duplicate lookup differs from core name limit');
    verifyName($db->reads === 1 && $db->writes === 0, 'Duplicate name triggered a write');

    $db = new NameDatabase();
    $result = (new XmlProjectReferenceImportService($db))->prepare(['name' => '  League  '], $data, '0');
    verifyName($db->name === 'League' && $db->reads === 1 && $db->writes === 0, 'Valid name lookup changed');
    verifyName($result['projectId'] === null && $result['messages'] === [], 'Stage zero unexpectedly imported records');

    $db = new NameDatabase();
    $db->existing = 42;
    expectNameFailure($db, ['name' => str_repeat('ä', 50)], $data, 409);
    verifyName($db->name === str_repeat('ä', 49), 'UTF-8 character split at byte limit');
    verifyName(mb_check_encoding($db->name, 'UTF-8') && $db->writes === 0, 'Invalid UTF-8 lookup or unexpected write');

    $db = new NameDatabase();
    expectNameFailure($db, ['name' => "Invalid\xC3"], $data, 400);
    verifyName($db->reads === 0 && $db->writes === 0, 'Malformed UTF-8 reached database');

    $db = new NameDatabase();
    (new XmlProjectReferenceImportService($db))->prepare(['name' => '  Fußball 東京  '], $data, '0');
    verifyName($db->name === 'Fußball 東京', 'International project name changed');

    $db = new NameDatabase();
    $post = [
        'name' => 'International project',
        'sportstypeNew' => str_repeat('ä', 13),
        'leagueNew' => str_repeat('界', 26),
        'seasonNew' => str_repeat('é', 38),
    ];
    $result = (new XmlProjectReferenceImportService($db))->prepare($post, $data, '3');
    verifyName($db->referenceNames === [str_repeat('ä', 12), str_repeat('界', 24), str_repeat('é', 37)], 'Reference lookup split UTF-8 characters');
    verifyName($result['post']['sportstype'] === 1 && $result['post']['league'] === 2 && $result['post']['season'] === 3, 'Reference ID mappings changed');
    verifyName($db->writes === 0, 'Existing reference data was not reused');

    foreach (['sportstypeNew', 'leagueNew', 'seasonNew'] as $field) {
        foreach ([[], new stdClass(), "Invalid\xC3", '   '] as $invalid) {
            $db = new NameDatabase();
            $invalidPost = $post;
            $invalidPost[$field] = $invalid;
            expectNameFailure($db, $invalidPost, $data, 400);
            verifyName($db->writes === 0, 'Invalid reference name triggered a write');
        }
    }

    foreach (['sportstype', 'league', 'season', 'agegroup_id', 'admin', 'editor', 'copyTemplate', 'dbEventID_0', 'dbStatisticID_0'] as $field) {
        foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
            $db = new NameDatabase();
            expectNameFailure($db, ['name' => 'Project', $field => $invalid], $data, 400);
            verifyName($db->reads === 0 && $db->writes === 0, 'Invalid reference selection reached database: ' . $field);
        }
    }

    foreach ([['promoteEventIds', 'event', 'eventID_0', 'dbEventID_0'], ['promoteStatisticIds', 'statistic', 'statisticID_0', 'dbStatisticID_0']] as [$methodName, $collection, $createField, $idField]) {
        $method = new ReflectionMethod(XmlProjectReferenceImportService::class, $methodName);
        $records = [$collection => [(object) ['name' => 'Test', 'class' => 'fixture']]];
        $db = new NameDatabase();
        $db->objects = [(object) ['id' => '0042', 'name' => 'Test']];
        $result = $method->invoke(new XmlProjectReferenceImportService($db), [$createField => 1], $records);
        verifyName($result[$idField] === 42 && !isset($result[$createField]), 'Prepared reference mapping failed');

        foreach ([0, '42bad', [], true] as $invalid) {
            $db = new NameDatabase();
            $db->objects = [(object) ['id' => $invalid, 'name' => 'Test']];
            try {
                $method->invoke(new XmlProjectReferenceImportService($db), [$createField => 1], $records);
                throw new LogicException('Expected invalid prepared reference ID failure');
            } catch (RuntimeException $exception) {
                verifyName($exception->getCode() === 500 && $db->writes === 0, 'Invalid prepared reference accepted');
            }
        }

        $db = new NameDatabase();
        $db->objects = [(object) ['id' => 43, 'name' => 'Test']];
        try {
            $method->invoke(new XmlProjectReferenceImportService($db), [$idField => '0042'], $records);
            throw new LogicException('Expected mismatched selected reference failure');
        } catch (RuntimeException $exception) {
            verifyName($exception->getCode() === 500 && $db->writes === 0, 'Mismatched selected reference accepted');
        }
    }

    // The core writer must reuse one schema snapshot per import, not across imports.
    $db = new NameDatabase();
    $db->allowWrites = true;
    $core = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectCoreImportService($db);
    $corePost = ['name' => 'Project', 'league' => 1, 'season' => 2, 'sportstype' => 3];
    $coreData = ['project' => (object) ['id' => 99, 'published' => 0, 'unknown' => 'discard']];
    $db->scalarResults = [null, 1, 2, 3];
    $db->columns = array_fill_keys(['id', 'name', 'league_id', 'season_id', 'sports_type_id', 'published'], 'fixture');
    verifyName($core->import($corePost, $coreData) === 73, 'Core project insert ID changed');
    verifyName($db->schemaReads === ['#__sportsmanagement_project'], 'Project schema read more than once');
    verifyName($db->inserted[0][0] === '#__sportsmanagement_project' && get_object_vars($db->inserted[0][1]) == ['published' => '0', 'name' => 'Project', 'league_id' => 1, 'season_id' => 2, 'sports_type_id' => 3], 'Core project filter changed');
    $db->scalarResults = [null, 1, 2, 3];
    $db->columns = array_fill_keys(['name', 'alias'], 'fixture');
    verifyName($core->import($corePost, $coreData) === 73, 'Repeated core import failed');
    verifyName($db->schemaReads === ['#__sportsmanagement_project', '#__sportsmanagement_project'] && get_object_vars($db->inserted[1][1]) === ['name' => 'Project', 'alias' => 'Project'], 'Core import reused stale schema');

    echo "XML project name validation regression: OK\n";
}
