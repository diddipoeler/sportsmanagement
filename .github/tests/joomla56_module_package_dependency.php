<?php
/**
 * Isolated regression tests for the separate module installer dependency.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Installer {
    class InstallerAdapter {}
    interface InstallerScriptInterface {
        public function preflight(string $type, InstallerAdapter $adapter): bool;
        public function install(InstallerAdapter $adapter): bool;
        public function update(InstallerAdapter $adapter): bool;
        public function uninstall(InstallerAdapter $adapter): bool;
        public function postflight(string $type, InstallerAdapter $adapter): bool;
    }
}

namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType {
        public const STRING = 'string';
    }
}

namespace Joomla\CMS {
    class Factory {
        public static object $container;
        public static object $application;

        /** Return the isolated dependency container. */
        public static function getContainer(): object { return self::$container; }

        /** Return the isolated message collector. */
        public static function getApplication(): object { return self::$application; }
    }
}

namespace {
    use Joomla\CMS\Factory;
    use Joomla\CMS\Installer\InstallerAdapter;
    use Joomla\Database\DatabaseInterface;

    /** Record the actual lookup constraints and bound parameters. */
    final class ModuleDependencyQuery {
        public array $conditions = [];
        public array $bindings = [];

        /** Accept the selected manifest field. */
        public function select(string $column): self { return $this; }

        /** Accept the extension registry table. */
        public function from(string $table): self { return $this; }

        /** Record a lookup condition. */
        public function where(string $condition): self {
            $this->conditions[] = $condition;
            return $this;
        }

        /** Record a bound value. */
        public function bind(string $key, mixed $value, string $type): self {
            $this->bindings[$key] = $value;
            return $this;
        }
    }

    /** Test registry with configurable results and database failure. */
    final class ModuleDependencyDatabase implements DatabaseInterface {
        public mixed $cache = null;
        public bool $enabled = true;
        public bool $fail = false;
        public int $calls = 0;
        private ModuleDependencyQuery $query;

        /** Create a fresh query and count registry access. */
        public function createQuery(): ModuleDependencyQuery {
            ++$this->calls;
            return new ModuleDependencyQuery();
        }

        /** Return a fixture identifier. */
        public function quoteName(string $name): string { return $name; }

        /** Capture the query that will be evaluated. */
        public function setQuery(ModuleDependencyQuery $query, int $offset, int $limit): void {
            $this->query = $query;
        }

        /** Simulate the enabled-component lookup or a registry outage. */
        public function loadResult(): mixed {
            if ($this->fail) {
                throw new \RuntimeException('Fixture registry failure');
            }
            if ($this->query->bindings !== [':element' => 'com_sportsmanagement', ':extensionType' => 'component']
                || !in_array('enabled = 1', $this->query->conditions, true)) {
                throw new \RuntimeException('Unexpected registry query');
            }
            return $this->enabled ? $this->cache : null;
        }
    }

    /** Fail explicitly when an installer assertion does not hold. */
    function checkDependency(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    define('_JEXEC', 1);
    // Use existing repository fixtures for the successful filesystem check:
    // the dedicated test directory below is not a Joomla installation.
    $temporary = sys_get_temp_dir() . '/jsm-module-dependency-' . bin2hex(random_bytes(8));
    define('JPATH_ADMINISTRATOR', $temporary);
    $component = $temporary . '/components/com_sportsmanagement';
    mkdir($component . '/services', 0700, true);
    $db = new ModuleDependencyDatabase();
    Factory::$container = new class($db) {
        /** Store the test database. */
        public function __construct(private ModuleDependencyDatabase $db) {}

        /** Return the test database through the expected interface. */
        public function get(string $name): object { return $this->db; }
    };
    Factory::$application = new class {
        public array $messages = [];

        /** Capture error messages without a real Joomla application. */
        public function enqueueMessage(string $message, string $type): void {
            $this->messages[] = [$message, $type];
        }
    };

    try {
        $script = require dirname(__DIR__, 2) . '/package/modules/script.php';
        $adapter = new InstallerAdapter();
        foreach ([null, '{broken', '{}', '{"version":"4.24.02"}', '{"version":42}'] as $cache) {
            $db->cache = $cache;
            checkDependency(!$script->preflight('install', $adapter), 'Invalid component registry accepted');
        }
        $db->cache = '{"version":"4.24.03"}';
        checkDependency(!$script->preflight('install', $adapter), 'Missing manifest accepted');
        file_put_contents($component . '/sportsmanagement.xml', '<extension type="component"/>');
        checkDependency(!$script->preflight('install', $adapter), 'Missing service provider accepted');
        file_put_contents($component . '/services/provider.php', '<?php');
        $db->enabled = false;
        checkDependency(!$script->preflight('update', $adapter), 'Disabled component accepted');
        $db->enabled = true;
        $db->fail = true;
        checkDependency(!$script->preflight('update', $adapter), 'Unavailable registry accepted');
        $db->fail = false;
        foreach (['4.24.03', '4.24.04'] as $version) {
            $db->cache = json_encode(['version' => $version], JSON_THROW_ON_ERROR);
            foreach (['install', 'update', 'discover_install'] as $type) {
                $count = count(Factory::$application->messages);
                checkDependency($script->preflight($type, $adapter), 'Compatible component rejected');
                checkDependency(count(Factory::$application->messages) === $count, 'Unexpected success warning');
            }
        }
        $db->cache = null;
        $calls = $db->calls;
        checkDependency($script->preflight('uninstall', $adapter), 'Removal requires the component');
        checkDependency($script->uninstall($adapter), 'Removal callback failed');
        checkDependency($db->calls === $calls, 'Removal accessed the component registry');
        foreach (Factory::$application->messages as [$message, $type]) {
            checkDependency($type === 'error' && str_contains($message, 'SportsManagement Modules'), 'Invalid rejection message');
        }
        echo "Module package dependency checks passed.\n";
    } finally {
        foreach ([$component . '/services/provider.php', $component . '/sportsmanagement.xml'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($component . '/services');
        rmdir($component);
        rmdir($temporary . '/components');
        rmdir($temporary);
    }
}
