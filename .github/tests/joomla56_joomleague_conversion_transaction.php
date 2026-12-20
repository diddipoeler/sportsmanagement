<?php
/**
 * Test native JoomlaLeague conversion transactions and person assignments.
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
namespace Joomla\CMS\MVC\Model {
    class ListModel {}
}
namespace Joomla\CMS {
    class Factory {
        public static function getContainer(): object {
            return new class {
                public function get(string $class): object { return $GLOBALS['conversionDb']; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    class SportsManagementAdministratorApplicationResolver {
        public static function resolve(): object { return $GLOBALS['conversionApp']; }
    }
    class JoomLeagueConversionEngine {
        public static array $_success = [], $team_player = [], $team_staff = [], $project_referee = [];
        public static string $storeInfo = 'black', $existingInDbColor = 'blue', $storeSuccessColor = 'green';
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\JoomLeagueConversionEngine;
    define('_JEXEC', 1);
    class ConversionQuery {
        public string $table = '';
        public array $conditions = [];
        public array $bindings = [];
        public bool $delete = false;
        public function select(string $fields): self { return $this; }
        public function from(string $table): self { $this->table = $table; return $this; }
        public function join(string $type, string $sql): self { return $this; }
        public function where(string $sql): self { $this->conditions[] = $sql; return $this; }
        public function bind(string $key, mixed $value, string $type): self { $this->bindings[$key] = $value; return $this; }
        public function delete(string $table): self { $this->table = $table; $this->delete = true; return $this; }
    }
    class ConversionDb implements \Joomla\Database\DatabaseInterface {
        public array $writes = [], $snapshot = [], $queries = [];
        public int $starts = 0, $commits = 0, $rollbacks = 0, $nextId = 100, $lastId = 999;
        public string $failure = '';
        public bool $existingReferee = false;
        public ConversionQuery $query;
        public function createQuery(): ConversionQuery { return new ConversionQuery(); }
        public function replacePrefix(string $table): string { return str_replace('#__', 'test_', $table); }
        public function quoteName(string $name, ?string $alias = null): string { return $name . ($alias ? ' AS ' . $alias : ''); }
        public function getTableColumns(string $table): array { return []; }
        public function setQuery(ConversionQuery $query): self { $this->query = $query; $this->queries[] = clone $query; return $this; }
        public function loadObjectList(): array {
            return [(object) ['id'=>7, 'person_id'=>42, 'season_id'=>3, 'team_id'=>9,
                'picture'=>'', 'project_position_id'=>2, 'firstname'=>'<Test>', 'lastname'=>'Person']];
        }
        public function loadResult(): int|string {
            if ($this->query->table === '#__sportsmanagement_season_person_id') {
                return $this->existingReferee ? 77 : 0;
            }
            if ($this->query->table === '#__sportsmanagement_season_team_person_id') { return 0; }
            return 'Project';
        }
        public function transactionStart(bool $savepoint = false): void { ++$this->starts; $this->snapshot = $this->writes; }
        public function transactionCommit(bool $savepoint = false): void { ++$this->commits; }
        public function transactionRollback(bool $savepoint = false): void { ++$this->rollbacks; $this->writes = $this->snapshot; }
        public function insertObject(string $table, object $record): bool {
            if ($this->failure === $table) { return false; }
            $this->writes[] = [$table, clone $record];
            $this->lastId = ++$this->nextId;
            return true;
        }
        public function insertid(): int { return $this->lastId; }
        public function execute(): bool {
            if ($this->failure === 'delete') { return false; }
            if (!$this->query->delete || $this->query->bindings !== [':legacyId'=>7]) {
                throw new \RuntimeException('Unscoped staging deletion.');
            }
            $this->writes[] = ['delete', $this->query->table];
            return true;
        }
    }
    $GLOBALS['conversionApp'] = new class {
        public bool $allowed = true;
        public function getIdentity(): object { return $this; }
        public function authorise(string $action, string $asset): bool { return $this->allowed && $action === 'core.manage' && $asset === 'com_sportsmanagement'; }
    };
    require dirname(__DIR__, 2) . '/admin/src/Model/JoomleagueimportModel.php';
    $model = new \Diddipoeler\Component\SportsManagement\Administrator\Model\JoomleagueimportModel();
    set_error_handler(static function (int $severity, string $message): never { throw new \ErrorException($message, 0, $severity); });
    foreach (['team_player'=>1, 'team_staff'=>2] as $type=>$personType) {
        $table = '#__sportsmanagement_' . $type;
        $db = $GLOBALS['conversionDb'] = new ConversionDb();
        $model->newstructurjlimport(0, $table, $table, 5);
        if ($db->commits !== 1 || count($db->writes) !== 3
            || $db->writes[1][1]->persontype !== $personType
            || JoomLeagueConversionEngine::${$type}[5][7] !== 102) {
            throw new \RuntimeException('Successful person conversion failed.');
        }
        $lookup = array_filter($db->queries, static fn($q) => $q->table === '#__sportsmanagement_season_team_person_id');
        if (!in_array('persontype = ' . $personType, reset($lookup)->conditions, true)) {
            throw new \RuntimeException('Missing person type scope.');
        }
        foreach (['#__sportsmanagement_season_person_id', '#__sportsmanagement_season_team_person_id', 'delete'] as $failure) {
            $db = $GLOBALS['conversionDb'] = new ConversionDb();
            $db->failure = $failure;
            $state = JoomLeagueConversionEngine::${$type};
            $messages = JoomLeagueConversionEngine::$_success;
            $failed = false;
            try { $model->newstructurjlimport(0, $table, $table, 5); }
            catch (\RuntimeException $error) { $failed = true; }
            if (!$failed || $db->rollbacks !== 1 || $db->commits !== 0 || $db->writes !== []
                || $state !== JoomLeagueConversionEngine::${$type}
                || $messages !== JoomLeagueConversionEngine::$_success) {
                throw new \RuntimeException('Failed conversion did not roll back.');
            }
        }
    }
    $db = $GLOBALS['conversionDb'] = new ConversionDb();
    $db->existingReferee = true;
    $table = '#__sportsmanagement_project_referee';
    $model->newstructurjlimport(0, $table, $table, 5);
    if (JoomLeagueConversionEngine::$project_referee[5][42] !== 77 || $db->writes !== []) {
        throw new \RuntimeException('Existing referee ID was replaced.');
    }
    $db = $GLOBALS['conversionDb'] = new ConversionDb();
    $GLOBALS['conversionApp']->allowed = false;
    try { $model->newstructurjlimport(0, $table, $table, 5); throw new \LogicException('ACL bypass'); }
    catch (\RuntimeException $error) { if ($error->getCode() !== 403) { throw $error; } }
    $GLOBALS['conversionApp']->allowed = true;
    try { $model->newstructurjlimport(0, '#__joomleague_team_player', '#__sportsmanagement_team_player', 5); throw new \LogicException('Unsafe deletion target accepted'); }
    catch (\InvalidArgumentException $error) {}
    if ($db->starts !== 0 || $db->queries !== []) { throw new \RuntimeException('Invalid conversion reached persistence.'); }
    restore_error_handler();
    echo "JoomlaLeague conversion transaction checks OK\n";
}
