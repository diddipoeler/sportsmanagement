<?php
/**
 * Regression test for explicit SportsManagement engine migration.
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
    use Diddipoeler\Component\SportsManagement\Administrator\Service\DatabaseEngineMigrationService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/DatabaseEngineMigrationService.php';

    final class EngineQuery
    {
        public array $conditions = [];
        public array $bindings = [];
        public string $source;

        /** Accept the metadata projection. */
        public function select(array $fields): self { return $this; }

        /** Record the metadata table. */
        public function from(string $source): self { $this->source = $source; return $this; }

        /** Record the schema and table type restrictions. */
        public function where(string $condition): self { $this->conditions[] = $condition; return $this; }

        /** Capture the bound metadata filter. */
        public function bind(string $key, mixed $value, string $type): self
        {
            $this->bindings[$key] = [$value, $type];
            return $this;
        }
    }

    final class EngineDatabase implements DatabaseInterface
    {
        public string $prefix = 'ext_';
        public array $engines = [];
        public array $writes = [];
        public bool $metadataFailure = false;
        public array $extraMetadataRows = [];
        public bool $noChange = false;
        public ?string $failTable = null;
        private EngineQuery|string $query;

        /** Return the target schema prefix rather than a global Joomla prefix. */
        public function getPrefix(): string { return $this->prefix; }

        /** Quote each part of an identifier as the database driver would. */
        public function quoteName(string $name): string
        {
            return implode('.', array_map(
                /** Quote a single identifier segment. */
                static fn(string $part): string => chr(96) . $part . chr(96),
                explode('.', $name)
            ));
        }

        /** Create the metadata query fixture. */
        public function createQuery(): EngineQuery { return new EngineQuery(); }

        /** Capture either the metadata query or the DDL statement. */
        public function setQuery(EngineQuery|string $query): void { $this->query = $query; }

        /** Supply engine metadata and verify the query is limited to the current schema. */
        public function loadAssocList(): ?array
        {
            verifyEngine($this->query instanceof EngineQuery, 'Expected metadata query');
            verifyEngine($this->query->source === chr(96).'information_schema'.chr(96).'.'.chr(96).'TABLES'.chr(96), 'Wrong metadata source');
            verifyEngine($this->query->conditions === [chr(96).'TABLE_SCHEMA'.chr(96).' = DATABASE()', chr(96).'TABLE_TYPE'.chr(96).' = :tableType'], 'Missing schema/type restriction');
            verifyEngine($this->query->bindings === [':tableType' => ['BASE TABLE', 'string']], 'Wrong type filter');
            if ($this->metadataFailure) {
                return null;
            }
            $rows = [];
            foreach ($this->engines as $name => $engine) {
                $rows[] = ['TABLE_NAME' => $name, 'ENGINE' => $engine];
            }
            return array_merge($rows, $this->extraMetadataRows);
        }

        /** Simulate a scoped ALTER and optional write or verification failure. */
        public function execute(): bool
        {
            verifyEngine(is_string($this->query), 'Expected DDL');
            $pattern = '/^ALTER TABLE ' . chr(96) . '#__sportsmanagement_([a-z0-9_]+)' . chr(96) . ' ENGINE=InnoDB$/D';
            verifyEngine(preg_match($pattern, $this->query, $match) === 1, 'Unexpected DDL');
            $name = $this->prefix . 'sportsmanagement_' . $match[1];
            $this->writes[] = $name;
            if ($name === $this->failTable) {
                return false;
            }
            verifyEngine(isset($this->engines[$name]), 'Attempted to alter missing table');
            if (!$this->noChange) {
                $this->engines[$name] = 'InnoDB';
            }
            return true;
        }
    }

    /** Assert a migration invariant. */
    function verifyEngine(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    /** Require the expected runtime failure rather than accepting any exception. */
    function expectEngineFailure(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RuntimeException $exception) {
            verifyEngine($exception->getMessage() === $message, 'Wrong exception: ' . $exception->getMessage());
            return;
        }
        throw new LogicException('Expected failure: ' . $message);
    }

    $db = new EngineDatabase();
    $db->engines = [
        'ext_sportsmanagement_associations' => 'MyISAM',
        'ext_sportsmanagement_club' => 'myisam',
        'ext_sportsmanagement_match' => 'InnoDB',
        'ext_sportsmanagement_team' => 'Aria',
        'ext_sportsmanagement_unknown' => 'MyISAM',
        'local_sportsmanagement_person' => 'MyISAM',
        'ext_users' => 'MyISAM',
    ];
    $service = new DatabaseEngineMigrationService($db);
    $report = $service->inspect();
    verifyEngine(count($report) === 75 && $report['person'] === null, 'Incomplete schema inventory');
    verifyEngine($report['associations'] === 'MYISAM' && $report['match'] === 'INNODB' && $report['team'] === 'ARIA', 'Incorrect engine normalisation');
    verifyEngine($db->writes === [], 'Inspection modified database');
    $db->failTable = 'ext_sportsmanagement_club';
    expectEngineFailure([$service, 'migrate'], 'Unable to convert SportsManagement table: club');
    verifyEngine($db->writes === ['ext_sportsmanagement_associations', 'ext_sportsmanagement_club'], 'Wrong migration scope or order');
    $db->failTable = null;
    verifyEngine($service->migrate() === ['club'], 'Migration did not resume');
    verifyEngine($service->migrate() === [], 'Repeated migration performed unnecessary writes');
    verifyEngine(count($db->writes) === 3, 'Unexpected DDL count');
    $db->engines['ext_sportsmanagement_club'] = 'MyISAM';
    $db->noChange = true;
    expectEngineFailure([$service, 'migrate'], 'Unable to verify SportsManagement table engine: club');
    $db->metadataFailure = true;
    expectEngineFailure([$service, 'inspect'], 'Unable to inspect SportsManagement table engines.');
    $db->prefix = 'invalid-prefix';
    expectEngineFailure([$service, 'inspect'], 'Invalid SportsManagement database prefix.');

    $install = file_get_contents(dirname(__DIR__, 2) . '/admin/sql/install.mysql.utf8.sql');
    $migration = file_get_contents(dirname(__DIR__, 2) . '/admin/sql/migrate-innodb.mysql.sql');
    preg_match_all('/CREATE\s+TABLE\s+IF NOT EXISTS\s+\x60#__sportsmanagement_([a-z0-9_]+)\x60/i', $install, $created);
    preg_match_all('/ALTER TABLE \x60#__sportsmanagement_([a-z0-9_]+)\x60 ENGINE=InnoDB;/', $migration, $altered);
    verifyEngine($created[1] === array_keys($report) && $altered[1] === array_keys($report), 'SQL and service inventories diverged');
    verifyEngine(preg_match_all('/ENGINE\s*=\s*InnoDB\b/i', $install) === count($report), 'Incomplete InnoDB installation schema');
    $db = new EngineDatabase();
    $service = new DatabaseEngineMigrationService($db);
    $expected = [];
    // Derive the inventory independently from the production import graph.
    $serviceRoot = dirname(__DIR__, 2) . '/admin/src/Service/';
    $files = array_merge(array_values(array_filter(glob($serviceRoot . 'XmlProject*Service.php'),
        static fn(string $file): bool => basename($file) !== 'XmlProjectExportService.php')), [
        $serviceRoot . 'XmlEventImportService.php',
        $serviceRoot . 'XmlStatisticImportService.php',
        $serviceRoot . 'XmlPositionImportService.php',
        $serviceRoot . 'XmlPositionEventTypeImportService.php',
        $serviceRoot . 'XmlVenueTeamLookupService.php',
        $serviceRoot . 'XmlReferenceLookupService.php',
    ]);
    foreach ($files as $file) {
        preg_match_all('/#__sportsmanagement_([a-z0-9_]+)/', file_get_contents($file), $matches);
        foreach ($matches[1] as $name) {
            $expected[$name] = null;
        }
    }
    // Retain the conservative association prerequisite for historical import data.
    $expected['associations'] = null;
    ksort($expected);
    verifyEngine(count($expected) === 37, 'Project import inventory changed; review transaction scope');
    verifyEngine($service->xmlProjectTransactionBlockers() === $expected, 'Missing import tables not reported');
    foreach ($expected as $name => $engine) {
        $db->engines['ext_sportsmanagement_' . $name] = 'InnoDB';
    }
    $db->engines['ext_sportsmanagement_error_log'] = 'MyISAM';
    verifyEngine($service->xmlProjectTransactionBlockers() === [], 'Unrelated MyISAM table blocked import');
    $db->engines['ext_sportsmanagement_match'] = 'MyISAM';
    $db->engines['ext_sportsmanagement_team'] = 'Aria';
    unset($db->engines['ext_sportsmanagement_project']);
    verifyEngine($service->xmlProjectTransactionBlockers() === [
        'match' => 'MYISAM', 'project' => null, 'team' => 'ARIA',
    ], 'Mixed engine or missing-table blocker not reported');
    verifyEngine($db->writes === [], 'Transaction readiness check performed writes');
    $db->metadataFailure = true;
    expectEngineFailure([$service, 'xmlProjectTransactionBlockers'], 'Unable to inspect SportsManagement table engines.');
    $db->metadataFailure = false;
    $db->extraMetadataRows = [['TABLE_NAME' => 'ext_sportsmanagement_match', 'ENGINE' => 'InnoDB']];
    expectEngineFailure([$service, 'xmlProjectTransactionBlockers'], 'Duplicate SportsManagement table engine metadata.');
    expectEngineFailure([$service, 'migrate'], 'Duplicate SportsManagement table engine metadata.');
    $db->extraMetadataRows = [['ENGINE' => 'InnoDB']];
    expectEngineFailure([$service, 'inspect'], 'Invalid SportsManagement table engine metadata.');
    $db->extraMetadataRows = [];
    $db->engines['ext_sportsmanagement_match'] = '   ';
    verifyEngine($service->xmlProjectTransactionBlockers()['match'] === null, 'Blank engine metadata must block transactions');
    verifyEngine($db->writes === [], 'Ambiguous metadata triggered a database write');
    echo "Database engine migration and XML transaction readiness regression: OK\n";
}
