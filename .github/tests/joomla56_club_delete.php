<?php
/**
 * Verify club and unassigned team deletion with all-season membership protection.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\Database {
    class ParameterType { public const INTEGER = 1; }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class AdministratorModelFactory {
        public static function createFromFactory(object $factory, string $class, object $db): object {
            return new \Diddipoeler\Component\SportsManagement\Administrator\Model\TeamModel($db);
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel {
        public string $error = '';
        public bool $allowed = true;
        public function __construct(public object $db) {}
        protected function administratorApplication(): object {
            return new class($this->allowed) {
                public function __construct(public bool $allowed) {}
                public function getIdentity(): object {
                    return new class($this->allowed) {
                        public function __construct(public bool $allowed) {}
                        public function authorise(string $action, string $asset): bool { return $this->allowed; }
                    };
                }
            };
        }
        public function getDatabase(): object { return $this->db; }
        public function getMVCFactory(): object { return new \stdClass(); }
        public function setError(string $message): void { $this->error = $message; }
        public function delete(&$pks) {
            $this->db->remove('club', $pks);
            return !$this->db->failClub;
        }
    }
    class TeamModel extends SportsManagementAdminModel {
        public function delete(&$pks) {
            $this->db->remove('team', $pks);
            return !$this->db->failTeam;
        }
    }
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Model/ClubModel.php';

    /** Fail on unexpected deletion behaviour. */
    function expectClub(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $db = new class {
        public array $rows = [], $snapshot = [];
        public object $query;
        public bool $failTeam = false, $failClub = false;
        public int $commits = 0, $rollbacks = 0;

        public function createQuery(): object {
            return new class {
                public string $table = '', $column = '', $operation = '';
                public array $ids = [];
                public function select(string $column): self { $this->operation = 'select'; return $this; }
                public function from(string $table): self { $this->table = $table; return $this; }
                public function delete(string $table): self { $this->operation = 'delete'; $this->table = $table; return $this; }
                public function update(string $table): self { $this->operation = 'update'; $this->table = $table; return $this; }
                public function set(string $expression): self { return $this; }
                public function whereIn(string $column, array $ids, int $type): self {
                    if (!$ids) { throw new \LogicException('Unscoped query'); }
                    $this->column = $column; $this->ids = $ids; return $this;
                }
            };
        }
        public function quoteName(string $name): string { return $name; }
        public function setQuery(object $query): self { $this->query = $query; return $this; }
        public function loadColumn(): array {
            $table = substr($this->query->table, strlen('#__sportsmanagement_'));
            return array_column(array_filter($this->rows[$table], fn ($row) => in_array($row[$this->query->column], $this->query->ids, true)), 'id');
        }
        public function execute(): bool {
            $table = substr($this->query->table, strlen('#__sportsmanagement_'));
            $ids = $this->loadColumn();
            if ($this->query->operation === 'delete') { $this->remove($table, $ids); }
            elseif ($this->query->operation === 'update') {
                foreach ($this->rows[$table] as &$row) {
                    if (in_array($row['id'], $ids, true)) { $row['club_id'] = 0; }
                }
                unset($row);
            }
            return true;
        }
        public function remove(string $table, array $ids): void {
            $this->rows[$table] = array_values(array_filter($this->rows[$table], fn ($row) => !in_array($row['id'], $ids, true)));
        }
        public function transactionStart(): void { $this->snapshot = $this->rows; }
        public function transactionCommit(): void { ++$this->commits; }
        public function transactionRollback(): void { $this->rows = $this->snapshot; ++$this->rollbacks; }
    };
    $initial = [
        'club' => [['id' => 1], ['id' => 2], ['id' => 3]],
        'team' => [['id' => 10, 'club_id' => 1], ['id' => 20, 'club_id' => 2], ['id' => 30, 'club_id' => 1]],
        'season_team_id' => [['id' => 100, 'team_id' => 10], ['id' => 200, 'team_id' => 20], ['id' => 101, 'team_id' => 10]],
        'project_team' => [['id' => 900, 'team_id' => 101], ['id' => 901, 'team_id' => 200]],
        'season_team_person_id' => [['id' => 1000, 'team_id' => 10], ['id' => 2000, 'team_id' => 20]],
        'team_trainingdata' => [['id' => 1, 'team_id' => 30], ['id' => 2, 'team_id' => 20]],
        'club_logos' => [['id' => 1, 'club_id' => 1], ['id' => 2, 'club_id' => 2]],
        'playground' => [['id' => 1, 'club_id' => 1], ['id' => 2, 'club_id' => 2]],
        'season_person_id' => [['id' => 1, 'club_id' => 1], ['id' => 2, 'club_id' => 2]],
    ];
    $model = new \Diddipoeler\Component\SportsManagement\Administrator\Model\ClubModel($db);
    $db->rows = $initial;
    foreach ([[1], [1, 3], [2], [1, 99], [1, '2junk'], []] as $ids) {
        expectClub(!$model->delete($ids) && $db->rows === $initial, 'Unsafe or malformed club selection changed data.');
    }
    $ids = [1];
    $model->allowed = false;
    expectClub(!$model->delete($ids) && $db->rows === $initial, 'ACL bypass.');
    $model->allowed = true;

    // The later season assignment blocks deletion even though another team of
    // this club has no season registration at all. Removing it allows deletion.
    $db->rows['project_team'] = [['id' => 901, 'team_id' => 200]];
    $before = $db->rows;
    foreach (['failTeam', 'failClub'] as $failure) {
        $db->$failure = true;
        $ids = [1];
        expectClub(!$model->delete($ids) && $db->rows === $before, 'Failed delete did not roll back.');
        $db->$failure = false;
    }
    $ids = ['01', 1, 3];
    expectClub($model->delete($ids) && $ids === [1, 3], 'Valid club deletion failed.');
    expectClub($db->rows['club'] === [['id' => 2]] && $db->rows['team'] === [['id' => 20, 'club_id' => 2]], 'Incorrect master rows deleted.');
    expectClub($db->rows['project_team'] === $before['project_team'], 'Project membership modified.');
    expectClub($db->rows['season_team_id'] === [['id' => 200, 'team_id' => 20]], 'Season references not scoped.');
    expectClub($db->rows['season_team_person_id'] === [['id' => 2000, 'team_id' => 20]], 'Roster references not scoped.');
    expectClub($db->rows['team_trainingdata'] === [['id' => 2, 'team_id' => 20]], 'Team training references not scoped.');
    expectClub($db->rows['club_logos'] === [['id' => 2, 'club_id' => 2]], 'Club logos not scoped.');
    expectClub($db->rows['playground'] === [['id' => 1, 'club_id' => 0], ['id' => 2, 'club_id' => 2]]
        && $db->rows['season_person_id'] === $db->rows['playground'], 'Independent records lost or not detached.');
    expectClub($db->commits === 1, 'Unexpected transaction commits.');

    $view = file_get_contents($root . '/admin/src/View/Clubs/HtmlView.php');
    $controller = file_get_contents($root . '/admin/src/Controller/ClubsController.php');
    $dispatcher = file_get_contents($root . '/admin/src/Dispatcher/Dispatcher.php');
    expectClub(str_contains($view, "deleteList('COM_SPORTSMANAGEMENT_CLUB_CONFIRM_DELETE', 'clubs.delete'")
        && str_contains($view, "authorise('core.delete', 'com_sportsmanagement')")
        && str_contains($controller, "assertWritePermission('core.delete')")
        && str_contains($dispatcher, "'clubs.delete'"), 'Delete toolbar, permissions or routing missing.');
    echo "Club and unassigned team deletion checks passed.\n";
}
