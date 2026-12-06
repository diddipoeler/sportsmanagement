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
}
