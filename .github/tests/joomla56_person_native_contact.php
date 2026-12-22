<?php
/**
 * Verify native project-scoped person contact permissions and event history.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; }
}
namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS {
    class Factory {
        public static function getContainer(): object {
            return new class {
                public function get(string $class): object { return $GLOBALS['contactDatabases'][0]; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementSiteApplicationResolver {
        public static function resolve(): \Joomla\CMS\Application\CMSApplicationInterface {
            return $GLOBALS['contactApp'];
        }
    }
    final class SiteModelFactory {
        /** Supply native project/player test doubles through the related model seam. */
        public static function create(object $app, string $modelClass, int $selector): object {
            if (!in_array($modelClass, [
                \Diddipoeler\Component\SportsManagement\Site\Model\ProjectModel::class,
                \Diddipoeler\Component\SportsManagement\Site\Model\PlayerModel::class,
            ], true)) {
                throw new \RuntimeException('Unexpected contact model class.');
            }
            $model = new $modelClass();
            $model->setDatabaseSelector($selector);
            return $model;
        }
    }
    class SportsManagementDatabaseResolver {
        public static function resolve($db, int $selector): \Joomla\Database\DatabaseInterface {
            return $GLOBALS['contactDatabases'][$selector];
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementProjectModel {
        public int $fixtureDatabaseMode = 0;
        /** Model the instance's actual selected database, independently of legacy static state. */
        protected function selectedDatabaseMode(): int { return $this->fixtureDatabaseMode; }
    }
    class ProjectModel {
        private int $project = 0, $selector = 0;
        public function setProjectId(int $id): void { $this->project = $id; }
        public function setDatabaseSelector(int $selector): void { $this->selector = $selector; }
        public function isUserProjectAdminOrEditor(int $userId): bool {
            return [$this->project, $this->selector, $userId] === [5, 1, 99];
        }
    }
    class PlayerModel {
        private int $project = 0, $selector = 0;
        public function setProjectId(int $id): void { $this->project = $id; }
        public function setDatabaseSelector(int $selector): void { $this->selector = $selector; }
        public function getAllEvents(int $sportType = 0, ?int $personId = null): array {
            return [$this->project, $this->selector, $personId];
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\PersonModel;

    define('_JEXEC', 1);
    class ContactQuery {
        private string $selection = '', $table = '';
        private array $joins = [], $conditions = [];
        public array $bindings = [];
        public function select(string $fields): self { $this->selection = $fields; return $this; }
        public function from(string $table): self { $this->table = $table; return $this; }
        public function join(string $type, string $sql): self { $this->joins[] = "$type JOIN $sql"; return $this; }
        public function where(string $sql): self { $this->conditions[] = $sql; return $this; }
        public function bind(string $key, int $value, string $type): self { $this->bindings[$key] = $value; return $this; }
        public function sql(): string {
            return 'SELECT ' . $this->selection . ' FROM ' . $this->table . ' '
                . implode(' ', $this->joins) . ' WHERE ' . implode(' AND ', $this->conditions) . ' LIMIT 1';
        }
    }
    class ContactDatabase implements \Joomla\Database\DatabaseInterface {
        public \PDO $pdo;
        private ContactQuery $query;
        public function __construct() { $this->pdo = new \PDO('sqlite::memory:'); }
        public function createQuery(): ContactQuery { return new ContactQuery(); }
        public function quoteName(string $name, ?string $alias = null): string {
            return implode('.', array_map(static fn($part) => '"' . str_replace('#__', '', $part) . '"', explode('.', $name)))
                . ($alias === null ? '' : ' AS "' . $alias . '"');
        }
        public function setQuery(ContactQuery $query, int $offset = 0, int $limit = 0): self { $this->query = $query; return $this; }
        public function loadResult(): mixed {
            $stmt = $this->pdo->prepare($this->query->sql());
            foreach ($this->query->bindings as $key => $value) {
                $stmt->bindValue($key, $value, \PDO::PARAM_INT);
            }
            $stmt->execute();
            return $stmt->fetchColumn();
        }
    }
    $GLOBALS['contactApp'] = new class implements \Joomla\CMS\Application\CMSApplicationInterface {
        public object $identity;
        public function getIdentity(): object { return $this->identity; }
        public function getInput(): object {
            return new class { public function getInt(string $key, int $default = 0): int { return $default; } };
        }
    };
    foreach ([0, 1] as $selector) {
        $database = $GLOBALS['contactDatabases'][$selector] = new ContactDatabase();
        $database->pdo->exec('
            CREATE TABLE sportsmanagement_project (id INTEGER, season_id INTEGER, published INTEGER);
            CREATE TABLE sportsmanagement_project_team (project_id INTEGER, team_id INTEGER);
            CREATE TABLE sportsmanagement_season_team_id (id INTEGER, team_id INTEGER, season_id INTEGER);
            CREATE TABLE sportsmanagement_season_team_person_id (person_id INTEGER, team_id INTEGER, season_id INTEGER, published INTEGER, persontype INTEGER);
            CREATE TABLE sportsmanagement_person (id INTEGER, user_id INTEGER, published INTEGER);
            INSERT INTO sportsmanagement_project VALUES (5, 3, 1), (6, 4, 1);
            INSERT INTO sportsmanagement_project_team VALUES (5, 101), (6, 102);
            INSERT INTO sportsmanagement_season_team_id VALUES (101, 9, 3), (102, 9, 4);
            INSERT INTO sportsmanagement_person VALUES (10, 0, 1), (20, 42, 1), (30, 43, 1), (40, 44, 1);
            INSERT INTO sportsmanagement_season_team_person_id VALUES (10, 9, 3, 1, 1), (20, 9, 4, 1, 1), (30, 9, 3, 0, 1), (40, 9, 3, 1, 3);
        ');
        if ($selector === 1) {
            $database->pdo->exec('INSERT INTO sportsmanagement_season_team_person_id VALUES (20, 9, 3, 1, 2)');
        }
    }
    require dirname(__DIR__, 2) . '/site/src/Model/PersonModel.php';

    function checkContact(bool $expected, int $userId, int $projectId, int $personId, int $selector): void {
        $GLOBALS['contactApp']->identity = (object) ['id' => $userId];
        if (PersonModel::isContactDataVisible(true, $projectId, $personId, $selector) !== $expected) {
            throw new \RuntimeException("Unexpected visibility: $userId/$projectId/$personId/$selector");
        }
    }
    checkContact(false, 0, 5, 10, 1);
    checkContact(true, 42, 5, 10, 1);
    checkContact(false, 42, 5, 10, 0);
    checkContact(false, 42, 6, 10, 1);
    checkContact(false, 43, 5, 10, 1);
    checkContact(false, 44, 5, 10, 1);
    checkContact(true, 99, 5, 10, 1);
    checkContact(false, 99, 5, 10, 0);
    $GLOBALS['contactDatabases'][1]->pdo->exec('UPDATE sportsmanagement_person SET published=0 WHERE id=10');
    checkContact(false, 42, 5, 10, 1);
    $GLOBALS['contactDatabases'][1]->pdo->exec('DROP TABLE sportsmanagement_project_team');
    checkContact(false, 42, 5, 10, 1);
    if (!PersonModel::isContactDataVisible(false)) {
        throw new \RuntimeException('Unrestricted contact should remain visible.');
    }
    PersonModel::$projectid = 5;
    PersonModel::$personid = 10;
    PersonModel::$cfg_which_database = 0;
    $person = (new \ReflectionClass(PersonModel::class))->newInstanceWithoutConstructor();
    $person->fixtureDatabaseMode = 1;
    if ($person->getAllEvents() !== [5, 1, 10]) {
        throw new \RuntimeException('Event history did not use the explicit native context.');
    }
    echo "Native person contact and event history OK\n";
}
