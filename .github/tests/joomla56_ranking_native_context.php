<?php
/**
 * Verify explicit native ranking context with a preloaded legacy project alias.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
    class SiteApplication implements CMSApplicationInterface {
        public static mixed $rawSelector = '0001';
        public function getInput(): object {
            return new class {
                public function get(string $name, mixed $default, string $filter): mixed { return $name === 'cfg_which_database' && $filter === 'raw' ? SiteApplication::$rawSelector : $default; }
                public function getInt(string $name, int $default = 0): int { return $name === 'cfg_which_database' ? 1 : $default; }
                public function getCmd(string $name, string $default = ''): string { return $default; }
                public function getString(string $name, string $default = ''): string { return $default; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementSiteApplicationResolver {
        public static function resolve(): \Joomla\CMS\Application\SiteApplication {
            return new \Joomla\CMS\Application\SiteApplication();
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementProjectModel {
        public function __construct(private int $selector) {}
        public function getProjectId(): int { return 7; }
        public function getProject(): object {
            return (object) ['id' => 7, 'current_round' => 1, 'season_id' => 2, 'slug' => '7:test', 'round_slug' => '1:one'];
        }
        public function getTemplateConfig(string $name): array { return ['native-selector' => $this->selector]; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Legacy {
    class RankingLegacyHelper {
        public static array $extensions = [];
        public static function getExtensions($id): array { return self::$extensions; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking;
    use Diddipoeler\Component\SportsManagement\Site\Legacy\RankingLegacyHelper;
    use Diddipoeler\Component\SportsManagement\Site\Legacy\RankingProjectFacade;
    use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementProjectModel;

    define('_JEXEC', 1);
    // Simulate an existing non-facade legacy alias (for example one loaded by a plugin).
    class sportsmanagementModelProject {
        public static array $calls = [];
        public static function setProjectID($id, $selector): void { self::$calls[] = [$id, $selector]; }
        public static function getTemplateConfig($template, $selector, $context): array { return ['legacy' => true]; }
    }
    class sportsmanagementHelper {
        public static function getExtensions($id): array { return []; }
    }

    $root = dirname(__DIR__, 2);
    require $root . '/site/src/Service/SiteModelFactory.php';
    require $root . '/site/src/Legacy/RankingProjectFacade.php';
    require $root . '/site/src/Legacy/Ranking/JSMRanking.php';

    foreach ([0, 1, 0] as $selector) {
        $model = new SportsManagementProjectModel($selector);
        $engine = JSMRanking::getNativeInstance($model, $model->getProject(), $selector);
        if ($engine->_params !== ['native-selector' => $selector]
            || RankingProjectFacade::$cfg_which_database !== $selector
            || sportsmanagementModelProject::$calls !== []) {
            throw new \RuntimeException('Native ranking fell back to the old global class or request database.');
        }
    }

    foreach (['1junk' => 0, '0001' => 1] as $raw => $expected) {
        \Joomla\CMS\Application\SiteApplication::$rawSelector = $raw;
        $implicitModel = new SportsManagementProjectModel($expected);
        RankingProjectFacade::setModel($implicitModel);
        if (!RankingProjectFacade::isBoundTo($implicitModel, $expected)) {
            throw new \RuntimeException('Implicit ranking database selector was not normalized.');
        }
    }

    $oldModel = new SportsManagementProjectModel(1);
    $oldEngine = JSMRanking::getNativeInstance($oldModel, $oldModel->getProject(), 1);
    $newEngine = JSMRanking::getNativeInstance($model, $model->getProject(), 0);
    $oldEngine->setProjectId(7, 1);
    if ($oldEngine->_params !== ['native-selector' => 1]) {
        throw new \RuntimeException('Interleaved native engine instances share the wrong model.');
    }

    $legacy = JSMRanking::getInstance($model->getProject(), 1);
    if ($legacy->_params !== ['legacy' => true] || sportsmanagementModelProject::$calls !== [[7, 1]]) {
        throw new \RuntimeException('Historical ranking factory changed its project provider.');
    }

    // Existing sport-specific subclasses still inherit the historical contract.
    class JSMRankingExample extends JSMRanking {}
    RankingLegacyHelper::$extensions = ['example'];
    $extension = JSMRanking::getNativeInstance($model, $model->getProject(), 0);
    if (!$extension instanceof JSMRankingExample || $extension->_params !== ['legacy' => true]
        || sportsmanagementModelProject::$calls !== [[7, 1], [7, 0]]) {
        throw new \RuntimeException('Native ranking broke the historical sport extension contract.');
    }

    echo "Native ranking context and legacy extension compatibility OK\n";
}
