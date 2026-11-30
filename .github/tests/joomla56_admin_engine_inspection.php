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
        public static bool $fail = false;
        /** Retain the exact connection chosen by the controller. */
        public function __construct(private \Joomla\Database\DatabaseInterface $database) {}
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
    echo "Administrator engine inspection regression: OK\n";
}
