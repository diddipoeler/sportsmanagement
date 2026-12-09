<?php
/**
 * Verify exact player lookup and report-local assignment caching.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    final class PlayerModel {
        public static array $calls = [];
        private int $database = 0;
        /** Record the database selector for the next exact lookup. */
        public function setDatabaseSelector(int $database): void { $this->database = $database; }
        /** Return the exact assignment and capture the project and database scope. */
        public function getExactTeamPlayer(int $project, int $id): array {
            self::$calls[] = [$this->database, $project, $id];
            return [(object) ['id' => $id]];
        }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/View/Matchreport/MatchReportPresentationTrait.php';
    $view = new class {
        use \Diddipoeler\Component\SportsManagement\Site\View\Matchreport\MatchReportPresentationTrait;
        public $project;
        public $input;
    };
    $view->project = (object) ['id' => 4];
    $view->input = new class {
        public $database = '1';
        /** Return the unfiltered database selector for validation. */
        public function get($name, $default, $filter) { return $this->database; }
    };
    foreach ([7, 7, 8, 0, -1] as $id) {
        $result = $view->getMatchTeamPlayer($id);
        if ($id > 0 ? ($result[0]->id !== $id) : ($result !== [])) {
            throw new RuntimeException('Unexpected exact assignment.');
        }
    }
    $view->input->database = '1junk';
    $view->getMatchTeamPlayer(7);
    $view->project->id = 5;
    $view->getMatchTeamPlayer(7);
    if (\Diddipoeler\Component\SportsManagement\Site\Model\PlayerModel::$calls !== [[1,4,7],[1,4,8],[0,4,7],[0,5,7]]) {
        throw new RuntimeException('Cache or database isolation failed.');
    }
    echo "Match assignment cache regression passed.\n";
}
