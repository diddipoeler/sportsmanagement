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
    final class ParameterType { public const STRING = 'string'; }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectReferenceImportService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectCoreImportService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectReferenceImportService.php';

    final class NameQuery
    {
        public string $name = '';
        /** Accept the project ID projection. */
        public function select(string $field): self { return $this; }
        /** Accept the project table. */
        public function from(string $table): self { return $this; }
        /** Accept the bound project name predicate. */
        public function where(string $condition): self { return $this; }
        /** Capture the normalised project name for duplicate lookup. */
        public function bind(string $key, string $value, string $type): self
        {
            if ($key !== ':projectName' || $type !== 'string') {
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
        /** Count queries to prove invalid input is rejected before database access. */
        public function createQuery(): NameQuery { ++$this->reads; return new NameQuery(); }
        /** Return the identifier unchanged for this isolated fixture. */
        public function quoteName(string $name): string { return $name; }
        /** Capture the lookup value used by the production service. */
        public function setQuery(NameQuery $query, int $offset, int $limit): void { $this->name = $query->name; }
        /** Simulate a missing or existing project. */
        public function loadResult(): ?int { return $this->existing; }
        /** Fail immediately if validation unexpectedly permits a reference write. */
        public function insertObject(string $table, object $row): bool
        {
            ++$this->writes;
            throw new LogicException('Unexpected reference write');
        }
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

    echo "XML project name validation regression: OK\n";
}
