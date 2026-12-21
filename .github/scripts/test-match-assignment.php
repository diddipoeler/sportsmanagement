<?php
/**
 * Verify exact player lookup and report-local assignment caching.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace { require_once __DIR__ . '/../tests/site_factory_boundary_fixture.php'; }
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    final class PlayerModel extends SportsManagementModel {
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
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementSiteApplicationResolver {
        public static function resolve(): \SportsManagement\Tests\SiteFactoryApplication {
            return new \SportsManagement\Tests\SiteFactoryApplication();
        }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Service/SiteModelFactory.php';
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
    $view->input->database = '1';
    $view->project->id = 4;
    $view->getMatchTeamPlayer(7);
    if (count(\SportsManagement\Tests\SiteFactoryFixture::$calls) !== 2
        || count(\Diddipoeler\Component\SportsManagement\Site\Model\PlayerModel::$calls) !== 4) {
        throw new RuntimeException('Related report model or assignment cache was not reused per database mode.');
    }
    echo "Match assignment cache regression passed.\n";
}
