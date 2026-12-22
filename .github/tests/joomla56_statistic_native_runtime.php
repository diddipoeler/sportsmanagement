<?php
/**
 * Regression fixture for the Joomla 5/6 statistic factory and client/database context.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Object {
    class CMSObject {}
}
namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS {
    class Factory
    {
        public static object $app;
        public static object $db;
        public static function getApplication() { return self::$app; }
        public static function getContainer()
        {
            return new class {
                public function get($id) { return Factory::$db; }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class SportsManagementDatabaseResolver
    {
        public static array $modes = [];
        public function resolve($mode, $database)
        {
            self::$modes[] = $mode;
            return $database;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementDatabaseResolver
    {
        public static array $modes = [];
        public static function resolve($database, $mode)
        {
            self::$modes[] = $mode;
            return $database;
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Statistic\Statistic;
    use Diddipoeler\Component\SportsManagement\Administrator\Statistic\StatisticFactory;
    use Diddipoeler\Component\SportsManagement\Administrator\Statistic\StatisticRuntime;
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDatabaseResolver as AdminResolver;
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver as SiteResolver;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/statistics/sumstats.php';
    require_once $root . '/admin/src/Statistic/StatisticFactory.php';
    require_once $root . '/admin/src/Statistic/StatisticRuntime.php';

    function check($condition, $message)
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    class QueryFixture
    {
        public array $conditions = [];
        public function select($value) { return $this; }
        public function from($value) { return $this; }
        public function join($type, $value) { return $this; }
        public function where($value) { $this->conditions[] = $value; return $this; }
    }

    class DatabaseFixture implements DatabaseInterface
    {
        public array $queries = [];
        public array $rows = [];
        public function createQuery() { return new QueryFixture(); }
        public function setQuery($query) { $this->queries[] = $query; return $this; }
        public function loadObjectList($key) { return $this->rows; }
        public function quote($value) { return "'" . (int) $value . "'"; }
    }

    class ApplicationFixture implements CMSApplicationInterface
    {
        public function __construct(public string $client, public mixed $mode = 0) {}
        public function isClient($name) { return $this->client === $name; }
        public function getInput() { return $this; }
        public function get($name, $default, $filter) { return $this->mode; }
    }

    $types = [
        'basic' => 'BasicStatistic',
        'complexsum' => 'ComplexSumStatistic',
        'complexsumpergame' => 'ComplexSumPerGameStatistic',
        'difference' => 'DifferenceStatistic',
        'eventpergame' => 'EventPerGameStatistic',
        'percentage' => 'PercentageStatistic',
        'pergame' => 'PerGameStatistic',
        'sumevents' => 'SumEventsStatistic',
        'sumstats' => 'SumStatsStatistic',
        'winpergame' => 'WinPerGameStatistic',
    ];
    $db = new DatabaseFixture();
    $db2 = new DatabaseFixture();
    Factory::$db = $db;
    Factory::$app = new ApplicationFixture('site');
    foreach ($types as $type => $name) {
        $native = 'Diddipoeler\Component\SportsManagement\Administrator\Statistic\\' . $name;
        $first = StatisticFactory::create($type, $db);
        $second = \SMStatistic::getInstance($type);
        check(get_class($first) === $native, "Wrong native implementation: $type");
        check($first instanceof Statistic && $first instanceof \SMStatistic, "Base compatibility: $type");
        check($first !== $second && get_class($second) === $native, "Fresh legacy factory instance: $type");
        check($first->getXmlPath() === $root . "/admin/statistics/$type.xml" && is_file($first->getXmlPath()), "XML path: $type");
        require_once $root . "/admin/statistics/$type.php";
        $legacy = 'SMStatistic' . ucfirst($type);
        check(class_exists($legacy, false) && new $legacy() instanceof Statistic, "Direct include: $type");
    }

    $first = StatisticFactory::create('basic', $db);
    $second = StatisticFactory::create('basic', $db2);
    $first->id = 10;
    $second->id = 20;
    $first->_params = new class { public function get($key, $default = null) { return 2; } };
    $db->rows = [1 => (object) ['value' => 12.345]];
    check($first->getMatchPlayersStats(11)[1]->value === '12.35', 'Basic statistic formula or precision');
    $second->getMatchPlayersStats(22);
    check(count($db->queries) === 1 && count($db2->queries) === 1, 'Injected DBs must stay independent');
    check(in_array('ms.match_id = 11', $db->queries[0]->conditions, true), 'First query criteria');
    check(in_array('ms.match_id = 22', $db2->queries[0]->conditions, true), 'Second query criteria');

    $difference = StatisticFactory::create('difference', $db);
    $percentage = StatisticFactory::create('percentage', $db);
    check($difference->formatValue(7, 3, 0) === '4', 'Difference formula');
    check($percentage->formatValue(1, 4, 1, true) === '25.0%', 'Percentage formula');
    $emptyParams = new class { public function get($key, $default = null) { return $default; } };
    $difference->_params = $percentage->_params = $emptyParams;
    check($difference->getSids() === ['add' => [0], 'sub' => [0]], 'Malformed difference IDs');
    check($percentage->getSids() === ['num' => [0], 'den' => [0]], 'Malformed percentage IDs');
    check($percentage->getQuotedSids() === ['num' => [0], 'den' => [0]], 'Malformed quoted percentage IDs');

    Factory::$app = new ApplicationFixture('site', '0001');
    check(StatisticRuntime::application() === Factory::$app, 'Active site application');
    check(StatisticRuntime::database() === $db, 'Site connection');
    Factory::$app = new ApplicationFixture('site', '1junk');
    check(StatisticRuntime::database() === $db && SiteResolver::$modes === [1, 0], 'Validated site selector');
    Factory::$app = new ApplicationFixture('administrator', 1);
    check(StatisticRuntime::database() === $db && AdminResolver::$modes === [0], 'Administrator setting remains authoritative');
    Factory::$app = new ApplicationFixture('cli');
    try {
        StatisticRuntime::application();
        throw new \LogicException('CLI application accepted');
    } catch (\RuntimeException $expected) {
        check($expected->getCode() === 500, 'Wrong application rejection');
    }

    if (!class_exists('SMStatisticFixture', false)) {
        class SMStatisticFixture extends \SMStatistic {}
    }
    check(StatisticFactory::create('fixture') instanceof \SMStatisticFixture, 'Installed extension compatibility');
    foreach (['../base', '', [], 'unknownFixture'] as $invalid) {
        try {
            StatisticFactory::create($invalid);
            throw new \LogicException('Invalid statistic accepted');
        } catch (\RuntimeException $expected) {
            // Invalid identifiers and unknown types must fail before calculation.
        }
    }

    echo "Native statistics runtime regression passed.\n";
}
