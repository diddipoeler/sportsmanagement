<?php
/**
 * Test native press report transaction handling with isolated dependencies.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    final class MatchTable {
        public int $project_id = 42, $projectteam1_id = 11, $projectteam2_id = 12;
        public function __construct(object $db, bool $selected) {}
        public function load(int $id): bool { return $id === 7; }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Model/PressReportPersistenceTrait.php';

    $db = new class {
        public array $calls = [];
        public array $rows = [];
        public function transactionStart(): void { $this->calls[] = 'start'; }
        public function transactionCommit(): void { $this->calls[] = 'commit'; }
        public function transactionRollback(): void { $this->calls[] = 'rollback'; $this->rows = []; }
    };
    $model = new class($db) {
        use \Diddipoeler\Component\SportsManagement\Administrator\Model\PressReportPersistenceTrait;
        public object $jsmapp;
        public array $csv_referee = [], $csv_staff = [], $csv_cards = [], $csv_in_out = [], $csv_player = [], $_success_text = [];
        public bool $fail = false;
        public function __construct(public object $jsmdb) {
            $this->jsmapp = new class {
                public function getInput(): object { return $this; }
                public function getCmd(string $key): string { return 'com_sportsmanagement'; }
                public function getInt(string $key, int $default): int { return 7; }
                public function getUserState(string $key): array {
                    return ['project_id'=>42, 'season_id'=>3, 'fav_team'=>8, 'projectteamid'=>11,
                        'csv_referee'=>[(object) ['firstname'=>'Test', 'lastname'=>'Example', 'person_id'=>0]], 'csv_staff'=>[], 'csv_cards'=>[], 'csv_in_out'=>[], 'csv_player'=>[]];
                }
            };
        }
        public function getProjectPosition(mixed $id, int $project): ?object {
            return (int) $id === 5 && $project === 42 ? (object) ['position_id'=>2] : null;
        }
        public function getEventsOptions(int $project): array { return [(object) ['value'=>9]]; }
        public function createPerson(...$args): int {
            if ($args !== ['Test', 'Example', 2]) { throw new \RuntimeException('Untrusted person data used.'); }
            $this->jsmdb->rows[] = 'person'; return 21;
        }
        public function createSeasonPersonAssignment(...$args): int { return 22; }
        public function getProjectReferee(...$args): ?object { return null; }
        public function createProjectReferee(...$args): int { return 23; }
        public function createMatchReferee(...$args): int {
            if ($this->fail) { throw new \RuntimeException('simulated write error'); }
            $this->jsmdb->rows[] = 'referee'; return 24;
        }
    };
    $post = ['refereelastname'=>['Changed'], 'refereefirstname'=>['Tampered'],
        'refereepersonid'=>[999], 'refereeprojectrefereeid'=>[999], 'referee_project_position_id'=>[5]];
    $model->fail = true;
    try {
        $model->savePressebericht($post);
        throw new \LogicException('Failed import reported success.');
    } catch (\RuntimeException $error) {
        if ($error->getMessage() !== 'simulated write error') { throw $error; }
    }
    if ($db->calls !== ['start','rollback'] || $db->rows !== [] || $model->_success_text !== []) {
        throw new \RuntimeException('Import rollback did not clear partial writes.');
    }
    $db->calls = [];
    $model->fail = false;
    $model->savePressebericht($post);
    if ($db->calls !== ['start','commit'] || $db->rows !== ['person','referee']) {
        throw new \RuntimeException('Valid report was not committed.');
    }
    foreach (['referee_project_position_id'=>[999], 'project_events_id'=>[999]] as $key=>$value) {
        $db->calls = [];
        try {
            $model->savePressebericht(array_replace($post, [$key=>$value]));
            throw new \LogicException('Foreign selection was accepted.');
        } catch (\InvalidArgumentException $expected) {}
        if ($db->calls !== []) { throw new \RuntimeException('Foreign selection reached transaction.'); }
    }
    $db->calls = [];
    try {
        $model->savePressebericht(array_replace($post, ['referee_project_position_id'=>[5, 5]]));
        throw new \LogicException('Unknown preview row was accepted.');
    } catch (\InvalidArgumentException $expected) {}
    if ($db->calls !== []) { throw new \RuntimeException('Unknown preview row reached transaction.'); }
    echo "Press report commit, rollback and project validation OK\n";
}
