<?php
/**
 * Administrator storage engine inspection access and routing regression.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS\MVC\Controller {
    class BaseController {
        public object $app;
        public bool $token = true;
        public array $redirect = [];
        /** Simulate Joomla rejecting an invalid form token. */
        public function checkToken(): void {
            if (!$this->token) {
                throw new \RuntimeException('Invalid token', 403);
            }
        }
        /** Capture administrator feedback without performing a redirect. */
        public function setRedirect($url, $message = null, $type = null): void {
            $this->redirect = [$url, $message, $type];
        }
    }
}
namespace Joomla\CMS\Log {
    class Log {
        public const INFO = 1;
        public const ERROR = 2;
        public static array $events = [];
        public static bool $fail = false;
        /** Record safe diagnostic events or simulate unavailable logging. */
        public static function add($message, $priority, $category): void {
            if (self::$fail) {
                throw new \RuntimeException('Logger unavailable');
            }
            self::$events[] = [$message, $priority, $category];
        }
    }
}
namespace Joomla\CMS\Language {
    class Text {
        /** Return the requested language key. */
        public static function _($key): string { return $key; }
        /** Preserve translated message arguments for assertions. */
        public static function sprintf($key, ...$args): string {
            return $key . '|' . implode('|', $args);
        }
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper {
        public static mixed $configured = 0;
        /** Return a simulated component registry. */
        public static function getParams($component): object {
            return new class {
                /** Return the configured external database switch. */
                public function get($key, $default): mixed { return ComponentHelper::$configured; }
            };
        }
    }
}
namespace Joomla\CMS {
    class Factory {
        public static object $container;
        /** Return the fixture container. */
        public static function getContainer(): object { return self::$container; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class LegacyModelDatabaseHelper {
        public static int $mode = 0;
        public static bool $invalid = false;
        public static int $calls = 0;
        public static \Joomla\Database\DatabaseInterface $selected;
        /** Simulate validated selector access. */
        public static function selector(): int {
            if (self::$invalid) {
                throw new \InvalidArgumentException('Invalid selector', 400);
            }
            return self::$mode;
        }
        /** Return the selected connection and record resolution attempts. */
        public static function resolve($primary): \Joomla\Database\DatabaseInterface {
            self::$calls++;
            return self::$selected;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class DatabaseEngineMigrationService {
        public static array $calls = [];
        public static array $engines = [];
        public static array $migrations = [];
        public static array $converted = ['club', 'team'];
        public static bool $fail = false;
        /** Retain the exact connection chosen by the controller. */
        public function __construct(private \Joomla\Database\DatabaseInterface $database) {}
        /** Record the selected migration driver and simulate conversion failure. */
        public function migrate(): array {
            self::$migrations[] = $this->database;
            if (self::$fail) {
                throw new \RuntimeException('Private driver details');
            }
            return self::$converted;
        }
        /** Record read-only inspection or simulate a driver failure. */
        public function inspect(): array {
            self::$calls[] = $this->database;
            if (self::$fail) {
                throw new \RuntimeException('Private driver details');
            }
            return self::$engines;
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Controller\DatabasetoolController;
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper as Resolver;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\DatabaseEngineMigrationService as Inspector;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Controller/DatabasetoolController.php';

    /** Assert a controller access or routing invariant. */
    function verifyInspection(bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $primary = new class implements DatabaseInterface {};
    $external = new class implements DatabaseInterface {};
    Factory::$container = new class($primary) {
        /** Retain the primary connection. */
        public function __construct(private DatabaseInterface $primary) {}
        /** Return the primary connection from the container. */
        public function get($key): DatabaseInterface { return $this->primary; }
    };
    $controller = new DatabasetoolController();
    $controller->app = new class {
        public bool $allowed = true;
        public bool $guest = false;
        public bool $offline = true;
        public string $method = 'POST';
        public mixed $confirmation = 'INNODB';
        /** Return the maintenance mode setting. */
        public function get($key, $default): bool { return $this->offline; }
        /** Provide simulated HTTP method and raw POST data. */
        public function getInput(): object {
            return new class($this->method, $this->confirmation) {
                public object $post;
                /** Preserve the raw confirmation without coercion. */
                public function __construct(private string $method, mixed $confirmation) {
                    $this->post = new class($confirmation) {
                        /** Store the supplied raw input. */
                        public function __construct(private mixed $confirmation) {}
                        /** Return the raw POST confirmation. */
                        public function get($key, $default, $filter): mixed { return $this->confirmation; }
                    };
                }
                /** Return the simulated HTTP request method. */
                public function getMethod(): string { return $this->method; }
            };
        }
        /** Simulate guest and administrator identities. */
        public function getIdentity(): ?object {
            return $this->guest ? null : $this;
        }
        /** Enforce the exact component administration permission. */
        public function authorise($action, $asset): bool {
            return $this->allowed && $action === 'core.admin' && $asset === 'com_sportsmanagement';
        }
    };

    foreach (['token', 'guest', 'permission'] as $failure) {
        $controller->token = $failure !== 'token';
        $controller->app->guest = $failure === 'guest';
        $controller->app->allowed = $failure !== 'permission';
        try {
            $controller->inspectengines();
            throw new LogicException('Unauthorised inspection accepted');
        } catch (RuntimeException $exception) {
            verifyInspection($exception->getCode() === 403, 'Wrong access status');
        }
        verifyInspection(Resolver::$calls === 0 && Inspector::$calls === [], 'Access denied after database access');
    }
    $controller->token = true;
    $controller->app->guest = false;
    $controller->app->allowed = true;

    Resolver::$selected = $primary;
    Inspector::$engines = array_fill(0, 75, 'INNODB');
    $controller->inspectengines();
    verifyInspection(Inspector::$calls === [$primary], 'Wrong local connection');
    verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_RESULT|COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_LOCAL|75|0|0|0', 'Wrong local report');
    verifyInspection($controller->redirect[2] === 'message', 'Wrong success severity');

    foreach ([[1, 0], [0, true], [0, 'true'], [0, '1'], [0, 1]] as [$mode, $configured]) {
        Resolver::$mode = $mode;
        ComponentHelper::$configured = $configured;
        $controller->inspectengines();
        verifyInspection(count(Inspector::$calls) === 1, 'External fallback inspected local data');
        verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_UNAVAILABLE' && $controller->redirect[2] === 'warning', 'Missing fallback warning');
    }

    Resolver::$selected = $external;
    Inspector::$engines = ['INNODB', 'MYISAM', 'ARIA', null];
    $controller->inspectengines();
    verifyInspection(Inspector::$calls === [$primary, $external], 'Wrong external connection');
    verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_RESULT|COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_ENGINES_EXTERNAL|1|1|1|1', 'Wrong external report');
    verifyInspection($controller->redirect[2] === 'warning', 'Missing mixed-engine warning');

    Resolver::$invalid = true;
    $before = Resolver::$calls;
    $controller->inspectengines();
    verifyInspection(Resolver::$calls === $before && count(Inspector::$calls) === 2, 'Invalid selector accessed database');
    verifyInspection($controller->redirect[2] === 'error', 'Invalid selector not reported');
    Resolver::$invalid = false;
    Inspector::$fail = true;
    $controller->inspectengines();
    verifyInspection($controller->redirect[1] === 'JERROR_AN_ERROR_HAS_OCCURRED' && $controller->redirect[2] === 'error', 'Driver details leaked');
    Inspector::$fail = false;
    Resolver::$mode = 0;
    ComponentHelper::$configured = 0;
    $before = Resolver::$calls;

    foreach (['token', 'guest', 'permission'] as $failure) {
        $controller->token = $failure !== 'token';
        $controller->app->guest = $failure === 'guest';
        $controller->app->allowed = $failure !== 'permission';
        try {
            $controller->migrateengines();
            throw new LogicException('Unauthorised migration accepted');
        } catch (RuntimeException $exception) {
            verifyInspection($exception->getCode() === 403, 'Wrong migration access status');
        }
    }
    $controller->token = true;
    $controller->app->guest = false;
    $controller->app->allowed = true;
    foreach ([['GET', 'INNODB', true], ['POST', '', true], ['POST', 'innodb', true], ['POST', ['INNODB'], true], ['POST', 'INNODB', false]] as [$method, $confirmation, $offline]) {
        $controller->app->method = $method;
        $controller->app->confirmation = $confirmation;
        $controller->app->offline = $offline;
        $controller->migrateengines();
        verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_CONFIRM', 'Invalid confirmation accepted');
    }
    $controller->app->method = 'POST';
    $controller->app->confirmation = 'INNODB';
    $controller->app->offline = true;
    foreach ([[1, 0], [0, true], [0, '1'], [0, []]] as [$mode, $configured]) {
        Resolver::$mode = $mode;
        ComponentHelper::$configured = $configured;
        $controller->migrateengines();
        verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_LOCAL_ONLY', 'External or malformed selection accepted');
    }
    verifyInspection(Inspector::$migrations === [] && Resolver::$calls === $before, 'Rejected action accessed migration driver');
    Resolver::$mode = 0;
    ComponentHelper::$configured = 0;
    $controller->migrateengines();
    verifyInspection(Inspector::$migrations === [$primary], 'Migration did not use primary driver');
    verifyInspection(Resolver::$calls === $before, 'Migration used fallback resolver');
    verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_RESULT|2', 'Wrong migration result');
    verifyInspection(count(\Joomla\CMS\Log\Log::$events) === 2, 'Missing migration start or result log');
    Inspector::$fail = true;
    $controller->migrateengines();
    verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_FAILED', 'Failure not reported');
    verifyInspection(count(\Joomla\CMS\Log\Log::$events) === 4, 'Missing failure log');
    verifyInspection(!str_contains(json_encode(\Joomla\CMS\Log\Log::$events), 'Private driver details'), 'Driver details leaked in log');
    Inspector::$fail = false;
    \Joomla\CMS\Log\Log::$fail = true;
    $controller->migrateengines();
    verifyInspection($controller->redirect[1] === 'COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_RESULT|2', 'Logger failure hid migration result');
    echo "Administrator engine inspection and migration regression: OK\n";
}
