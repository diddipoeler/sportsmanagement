<?php
/**
 * Verify the native factory and connection used by legacy backend adapters.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface { public function getMVCFactory(): object; }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
    class AdminModel extends BaseDatabaseModel {
        public array $errors = [];
        public function setError(string $message): void { $this->errors[] = $message; }
    }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView { public object $app; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel extends \Joomla\CMS\MVC\Model\AdminModel {
        public function __construct(private \Joomla\Database\DatabaseInterface $database) {}
        public function getDatabase(): \Joomla\Database\DatabaseInterface { return $this->database; }
        public function useResolvedDatabase(\Joomla\Database\DatabaseInterface $db): void { $this->database = $db; }
    }
    class TeamModel extends SportsManagementAdminModel {
        public static array $reads = [];
        public static array $writes = [];
        public function getTeam(int $teamId, int $projectTeamId): object {
            self::$reads[] = [$teamId, $projectTeamId, $this->getDatabase()];
            return (object) ['id' => $teamId, 'name' => 'Fixture team'];
        }
        public function DeleteTrainigData(int $id, int $teamId): bool {
            self::$writes[] = [$id, $teamId, $this->getDatabase()];
            return true;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    class SeasonteamTable {
        public static array $connections = [];
        public int $team_id = 0;
        public function __construct(object $database, bool $resolved) {
            self::$connections[] = [$database, $resolved];
        }
        public function load(int $id): bool {
            $this->team_id = $id === 17 ? 29 : 0;
            return $id === 17;
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Legacy\JSMModelAdmin;
    use Diddipoeler\Component\SportsManagement\Administrator\Legacy\sportsmanagementView;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Table\SeasonteamTable;
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Service/AdministratorModelFactory.php';
    require $root . '/admin/src/Legacy/JSMModelAdmin.php';
    require $root . '/admin/src/Legacy/sportsmanagementView.php';

    $default = new class implements \Joomla\Database\DatabaseInterface {};
    $operation = new class implements \Joomla\Database\DatabaseInterface {};
    $factory = new class($default) {
        public int $calls = 0;
        public bool $wrongModel = false;
        public function __construct(private object $database) {}
        public function createModel(string $name, string $prefix, array $config): object {
            if ([$name, $prefix, $config] !== ['Team', 'Administrator', ['ignore_request' => true]]) {
                throw new \RuntimeException('Incorrect legacy related MVC factory request.');
            }
            ++$this->calls;
            return $this->wrongModel ? new \Joomla\CMS\MVC\Model\BaseDatabaseModel()
                : new TeamModel($this->database);
        }
    };
    $app = new class($factory) implements \Joomla\CMS\Application\CMSApplicationInterface {
        public function __construct(private object $factory) {}
        public function isClient(string $name): bool { return $name === 'administrator'; }
        public function bootComponent(string $name): object {
            if ($name !== 'com_sportsmanagement') {
                throw new \RuntimeException('Incorrect component.');
            }
            return new class($this->factory) implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
                public function __construct(private object $factory) {}
                public function getMVCFactory(): object { return $this->factory; }
            };
        }
    };

    $view = (new \ReflectionClass(sportsmanagementView::class))->newInstanceWithoutConstructor();
    $view->app = $app;
    $lookup = new \ReflectionMethod($view, 'projectTeamForPresentation');
    if ($lookup->invoke($view, 0) !== null || $factory->calls !== 0) {
        throw new \RuntimeException('Invalid legacy relation triggered model construction.');
    }
    if ($lookup->invoke($view, 17)->id !== 29
        || TeamModel::$reads !== [[29, 0, $default]]
        || SeasonteamTable::$connections !== [[$default, true]]) {
        throw new \RuntimeException('Legacy team lookup did not use the exact native model connection.');
    }
    if ($lookup->invoke($view, 18) !== null || count(TeamModel::$reads) !== 1) {
        throw new \RuntimeException('Missing season-team reached a team lookup.');
    }

    $model = (new \ReflectionClass(JSMModelAdmin::class))->newInstanceWithoutConstructor();
    $model->jsmapp = $app;
    $model->jsmdb = $operation;
    $write = new \ReflectionMethod($model, 'saveLegacyTrainingData');
    if (!$write->invoke($model, ['delete' => [31]], 29)
        || TeamModel::$writes !== [[31, 29, $operation]]) {
        throw new \RuntimeException('Legacy training write lost its authorised operation connection.');
    }
    $factory->wrongModel = true;
    if ($write->invoke($model, ['delete' => [32]], 29) !== false
        || count(TeamModel::$writes) !== 1 || $model->errors === []) {
        throw new \RuntimeException('Legacy operation accepted an incorrect factory model.');
    }

    echo "Joomla 5/6 legacy administrator related-model factory passed.\n";
}
