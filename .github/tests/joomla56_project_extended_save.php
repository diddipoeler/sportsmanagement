<?php
/**
 * Verify the actual project and shared administrator form preparation methods.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\Model { class AdminModel {} }
namespace Joomla\CMS\Application {
    class AdministratorApplication {
        public array $post = [];
        /** Provide the submitted top-level Joomla form groups. */
        public function getInput(): object {
            return (object) ['post' => new class($this->post) {
                public function __construct(private array $values) {}
                /** Return the submitted form groups without transformation. */
                public function getArray(): array { return $this->values; }
            }];
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class SportsManagementAdministratorApplicationResolver {
        public static \Joomla\CMS\Application\AdministratorApplication $app;
        /** Resolve the isolated administrator application for the real model. */
        public static function resolve(): \Joomla\CMS\Application\AdministratorApplication { return self::$app; }
    }
}
namespace Joomla\CMS\Date {
    class Date extends \DateTimeImmutable {
        /** Return the modification timestamp using Joomla's Date API. */
        public function toUnix(): int { return $this->getTimestamp(); }
    }
}
namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Generate a predictable alias for the synthetic project name. */
        public static function stringURLSafe($name): string { return strtolower(str_replace(' ', '-', $name)); }
    }
}
namespace Joomla\Registry {
    final class Registry {
        private array $data = [];
        /** Record the exact array provided by the shared model preparation. */
        public function loadArray(array $data): void { $this->data = $data; }
        /** Serialize the fixture registry using the JSON storage contract. */
        public function toString(): string { return json_encode($this->data, JSON_THROW_ON_ERROR); }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver as Resolver;
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Model/SportsManagementAdminModel.php';
    require $root . '/admin/src/Model/ProjectModel.php';
    Resolver::$app = new \Joomla\CMS\Application\AdministratorApplication();
    $class = new ReflectionClass(\Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectModel::class);
    $model = $class->newInstanceWithoutConstructor();
    $prepare = $class->getMethod('prepareSportsManagementData');
    $extended = ['enabled' => '0', 'caption' => ''];
    $user = ['title' => 'Benutzerfeld ä', 'number' => '0', 'choices' => ['a', 'b'], 'nested' => ['key' => 'value']];
    Resolver::$app->post = ['extended' => $extended, 'extendeduser' => $user];
    $data = $prepare->invoke($model, ['id' => 7, 'name' => ' Test Project ']);
    if (json_decode($data['extended'] ?? '', true) !== $extended
        || json_decode($data['extendeduser'] ?? '', true) !== $user
        || $data['name'] !== 'Test Project' || $data['alias'] !== 'test-project'
        || !is_int($data['modified_timestamp'])) {
        throw new RuntimeException('Project preparation lost extended form groups or project metadata.');
    }
    Resolver::$app->post = [];
    $data = $prepare->invoke($model, ['id' => 7]);
    if (isset($data['extended']) || isset($data['extendeduser'])) {
        throw new RuntimeException('Absent extended forms must not overwrite stored settings.');
    }
    $data = $prepare->invoke($model, ['extendeduser' => '{"existing":true}']);
    if ($data['extendeduser'] !== '{"existing":true}') {
        throw new RuntimeException('Explicit programmatic registry value was lost.');
    }
    echo "Project extended and extendeduser save preparation passed.\n";
}
