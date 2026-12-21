<?php
/** Regression test for explicit historical site model aliases. */
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
    class ItemModel extends BaseDatabaseModel {}
}
namespace Joomla\CMS\Component {
    class ComponentHelper {
        public static int $calls = 0;
        public static function getParams($component) {
            ++self::$calls;
            return new class {
                public function get($name, $default = null) { return $default; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    // The test isolates class loading, not the native database model stack.
    class MatchreportModel {}
    class MatchreportDataModel {}
    class MatchreportMatchDataModel {}
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_SITE', dirname(__DIR__, 2));
    $root = dirname(__DIR__, 2);
    $namespace = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\';
    // PSR-4 class loading must not attempt to fetch Joomla component parameters.
    require $root . '/site/src/Model/ProjectLegacyModel.php';
    if (\Joomla\CMS\Component\ComponentHelper::$calls !== 0
        || defined('COM_SPORTSMANAGEMENT_CFG_WHICH_DATABASE')) {
        throw new \RuntimeException('Project class loading requested Joomla configuration before application startup');
    }
    foreach ([
        'project' => 'ProjectLegacyModel',
        'ranking' => 'RankingLegacyModel',
        'matchreport' => 'MatchreportLegacyModel',
        'sportsmanagement' => 'SportsmanagementLegacyModel',
    ] as $name => $target) {
        $path = $root . '/site/models/' . $name . '.php';
        require $path;
        require $path;
        $alias = 'sportsmanagementModel' . $name;
        if ((new \ReflectionClass($alias))->getName() !== $namespace . $target) {
            throw new \RuntimeException('Incorrect historical model alias: ' . $alias);
        }
    }
    sportsmanagementModelProject::$cfg_which_database = 7;
    if (\Diddipoeler\Component\SportsManagement\Site\Model\ProjectLegacyModel::$cfg_which_database !== 7) {
        throw new \RuntimeException('Project adapter lost shared static state');
    }
    \Diddipoeler\Component\SportsManagement\Site\Model\RankingLegacyModel::$projectid = 32;
    if (sportsmanagementModelRanking::$projectid !== 32) {
        throw new \RuntimeException('Ranking adapter lost shared static state');
    }
    $a = (object) ['cnt_matches' => 3];
    $b = (object) ['cnt_matches' => 5];
    // PHP sorting callbacks require the sign, not the numerical difference.
    if (sportsmanagementModelRanking::playedCmp($a, $b) >= 0
        || sportsmanagementModelRanking::playedCmp($b, $a) <= 0
        || sportsmanagementModelRanking::playedCmp($a, $a) !== 0) {
        throw new \RuntimeException('Ranking comparator behavior changed');
    }
    if (!defined('COM_SPORTSMANAGEMENT_CFG_WHICH_DATABASE') || !defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO')
        || \Joomla\CMS\Component\ComponentHelper::$calls !== 1) {
        throw new \RuntimeException('Historical Project constants are missing');
    }
    echo "Four namespaced site compatibility model aliases verified.\n";
}
