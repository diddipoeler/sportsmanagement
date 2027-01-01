<?php
/**
 * Test retry-safe additive installer migration with isolated database metadata.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Installer { interface InstallerScriptInterface {} }
namespace Joomla\Database { interface DatabaseInterface {} }
namespace Joomla\CMS {
    final class Factory
    {
        public static object $container;
        /** Return the isolated database container. @return object Test container. */
        public static function getContainer(): object { return self::$container; }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/script.joomla56.php';

    final class ReplayDatabase implements \Joomla\Database\DatabaseInterface
    {
        public array $tables = [];
        public array $commands = [];
        public bool $fail = false;
        private string $query = '';

        /** Return a nondefault Joomla prefix. @return string Test prefix. */
        public function getPrefix(): string { return 'custom_'; }
        /** List existing tables. @return array Table names. */
        public function getTableList(): array { return array_keys($this->tables); }
        /** Read column metadata. @param string $table Table name. @return array Column definitions. */
        public function getTableColumns(string $table): array { return $this->tables[$table]; }
        /** Quote fixed identifiers. @param string $name Identifier. @return string Quoted name. */
        public function quoteName(string $name): string { return chr(96) . $name . chr(96); }
        /** Store SQL to execute. @param string $query SQL statement. @return void */
        public function setQuery(string $query): void { $this->query = $query; }
        /**
         * Execute only additive DDL; fail on a duplicate or unexpected statement.
         * @return bool Whether the operation succeeded.
         */
        public function execute(): bool
        {
            $this->commands[] = $this->query;
            if ($this->fail) { return false; }
            if (!preg_match('/^ALTER TABLE \x60([^\x60]+)\x60 ADD COLUMN \x60([^\x60]+)\x60 (.+)$/', $this->query, $m)) {
                throw new \RuntimeException('Unexpected DDL: ' . $this->query);
            }
            if (array_key_exists($m[2], $this->tables[$m[1]])) {
                throw new \RuntimeException('Duplicate column: ' . $m[2]);
            }
            $this->tables[$m[1]][$m[2]] = $m[3];
            return true;
        }
    }
    /** Execute the real installer preflight against the optional MariaDB integration database. */
    final class LiveReplayDatabase implements \Joomla\Database\DatabaseInterface
    {
        public array $commands = [];
        private string $query = '';

        /** @param \PDO $pdo Connected MariaDB fixture. */
        public function __construct(private \PDO $pdo) {}
        /** Return the integration schema prefix. @return string Prefix. */
        public function getPrefix(): string { return 'jsm_'; }
        /** Read actual table names. @return array Table names. */
        public function getTableList(): array { return $this->pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN); }
        /** Read actual column names and types. @param string $table Table. @return array Column metadata. */
        public function getTableColumns(string $table, bool $typeOnly = true): array
        {
            $columns = [];
            foreach ($this->pdo->query('SHOW COLUMNS FROM ' . $this->quoteName($table)) as $row) {
                $columns[$row['Field']] = $typeOnly ? $row['Type'] : (object) $row;
            }
            return $columns;
        }
        /** Quote SQL identifiers. @param string $name Identifier. @return string Quoted identifier. */
        public function quoteName(string $name): string { return chr(96) . str_replace(chr(96), str_repeat(chr(96), 2), $name) . chr(96); }
        /** Return the scalar result of the pending query. @return mixed SQL result. */
        public function loadResult(): mixed { return $this->pdo->query($this->query)->fetchColumn(); }
        /** Quote the session mode. @param string $value Mode. @return string Quoted mode. */
        public function quote(string $value): string { return $this->pdo->quote($value); }
        /** Record the pending DDL. @param string $query Installer SQL. @return void */
        public function setQuery(string $query): void { $this->query = $query; }
        /** Execute installer DDL against MariaDB. @return bool Whether it succeeded. */
        public function execute(): bool
        {
            $this->commands[] = $this->query;
            return $this->pdo->exec($this->query) !== false;
        }
    }

    /** Assert a migration invariant. @param bool $ok Condition. @param string $message Error. @return void */
    function requireReplay(bool $ok, string $message): void
    {
        if (!$ok) { throw new \RuntimeException($message); }
    }

    $db = new ReplayDatabase();
    \Joomla\CMS\Factory::$container = new class($db) {
        /** Store the test database. @param object $db Database fixture. */
        public function __construct(public object $db) {}
        /** Resolve the test service. @param string $id Service ID. @return object Database fixture. */
        public function get(string $id): object { return $this->db; }
    };
    $installer = new \com_sportsmanagementInstallerScript();
    $method = new \ReflectionMethod($installer, 'ensureRoundAndSeasonColumns');
    $round = 'custom_sportsmanagement_round';
    $season = 'custom_sportsmanagement_season';
    $method->invoke($installer);
    requireReplay($db->commands === [], 'Fresh installation must not alter absent tables.');

    for ($mask = 0; $mask < 8; ++$mask) {
        $db->tables = [$round => ['id' => 'int'], $season => ['id' => 'int']];
        $db->commands = [];
        $fields = [[$round, 'notes'], [$season, 'picture_blob'], [$season, 'picture']];
        $existing = 0;
        foreach ($fields as $i => [$table, $field]) {
            if ($mask & (1 << $i)) {
                $db->tables[$table][$field] = 'existing definition';
                ++$existing;
            }
        }
        $method->invoke($installer);
        requireReplay(count($db->commands) === 3 - $existing, 'Only missing columns may be added.');
        foreach ($fields as $i => [$table, $field]) {
            requireReplay(isset($db->tables[$table][$field]), 'Missing field: ' . $field);
            if ($mask & (1 << $i)) {
                requireReplay($db->tables[$table][$field] === 'existing definition', 'Existing column modified.');
            }
        }
        $method->invoke($installer);
        requireReplay(count($db->commands) === 3 - $existing, 'Second pass must not issue DDL.');
    }

    $db->tables = [$season => ['id' => 'int']];
    $db->fail = true;
    try {
        $method->invoke($installer);
        throw new \LogicException('Failed DDL accepted.');
    } catch (\RuntimeException $error) {
        requireReplay(str_contains($error->getMessage(), 'Could not add SportsManagement schema column'), 'Unexpected error.');
    }

    $sql = file_get_contents(dirname(__DIR__, 2) . '/admin/sql/updates/mysql/4.24.03.sql');
    requireReplay(!preg_match('/^\s*ALTER TABLE/im', $sql), 'Historical SQL can replay duplicate DDL.');
    echo "Installer schema replay tests passed (all eight partial-column combinations).\n";

    $dsn = getenv('JSM_SCHEMA_TEST_DSN');
    if ($dsn !== false && $dsn !== '') {
        $pdo = new \PDO($dsn, 'root', (string) getenv('MYSQL_PWD'), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $live = new LiveReplayDatabase($pdo);
        \Joomla\CMS\Factory::$container->db = $live;
        $method->invoke($installer);
        requireReplay(count($live->commands) === 3, 'Real MariaDB migration did not add all three missing columns.');
        $method->invoke($installer);
        requireReplay(count($live->commands) === 3, 'Repeated MariaDB preflight must not issue additional DDL.');
        requireReplay((int) $pdo->query("SELECT COUNT(*) FROM jsm_sportsmanagement_round WHERE id=99 AND name='Existing round'")->fetchColumn() === 1,
            'Migration lost existing round data.');
        requireReplay((int) $pdo->query("SELECT COUNT(*) FROM jsm_sportsmanagement_season WHERE id=99 AND name='Existing season'")->fetchColumn() === 1,
            'Migration lost existing season data.');
        $originalMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $pdo->exec("SET SESSION sql_mode = ''");
        $pdo->exec("CREATE TABLE jsm_sportsmanagement_project (id INT PRIMARY KEY, start_date DATE NOT NULL DEFAULT '0000-00-00', end_date DATE NULL)");
        $pdo->exec("INSERT INTO jsm_sportsmanagement_project VALUES (1,'0000-00-00','2026-03-01'),(2,'2026-05-01',NULL)");
        $pdo->exec("ALTER TABLE jsm_sportsmanagement_round ADD round_date_first DATE NULL, ADD round_date_last DATE NULL");
        $pdo->exec("UPDATE jsm_sportsmanagement_round SET round_date_first='0000-00-00', round_date_last='2026-06-01' WHERE id=99");
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($originalMode));
        $dates = new \ReflectionMethod($installer, 'ensureNullableScheduleDates');
        $dates->invoke($installer);
        $dates->invoke($installer);
        requireReplay((int) $pdo->query("SELECT COUNT(*) FROM jsm_sportsmanagement_project WHERE id=1 AND start_date IS NULL AND end_date='2026-03-01'")->fetchColumn() === 1,
            'Date repair did not preserve a custom end date or clear a zero date.');
        requireReplay((int) $pdo->query("SELECT COUNT(*) FROM jsm_sportsmanagement_project WHERE id=2 AND start_date='2026-05-01'")->fetchColumn() === 1,
            'Date repair lost a valid project date.');
        requireReplay((int) $pdo->query("SELECT COUNT(*) FROM jsm_sportsmanagement_round WHERE id=99 AND round_date_first IS NULL AND round_date_last='2026-06-01'")->fetchColumn() === 1,
            'Date repair lost a valid round date or failed to clear a zero date.');
        requireReplay((string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn() === $originalMode,
            'Date repair failed to restore SQL mode.');
        echo "Real MariaDB installer preflight, date repair and replay passed.\n";
    }
}
