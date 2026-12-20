<?php
/**
 * Test ten native administrator list models' filter precedence and cache identity.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    final class FilterTestInput
    {
        public array $values = [];

        public function get($name, $default, $type)
        {
            return $this->values[$name] ?? $default;
        }

        public function exists($name): bool
        {
            return array_key_exists($name, $this->values);
        }
    }

    final class FilterTestApp
    {
        public FilterTestInput $input;
        public array $state = [];

        public function __construct()
        {
            $this->input = new FilterTestInput();
        }

        public function getInput(): FilterTestInput
        {
            return $this->input;
        }

        public function getUserState($name, $default)
        {
            return $this->state[$name] ?? $default;
        }

        public function setUserState($name, $value): void
        {
            $this->state[$name] = $value;
        }
    }

    // Isolate JSM's own filter normalization from Joomla's runtime bootstrap.
    class SportsManagementListModel
    {
        protected string $context = 'test';
        protected array $filter_fields = [];
        protected array $state = [];
        public FilterTestApp $app;

        public function __construct($config = [], $factory = null)
        {
            $this->filter_fields = $config['filter_fields'] ?? [];
            $this->app = new FilterTestApp();
        }

        protected function administratorApplication(): FilterTestApp
        {
            return $this->app;
        }

        protected function populateState($ordering = '', $direction = '')
        {
            $native = $this->app->input->get('filter', null, 'array');

            if (is_array($native)) {
                $this->app->setUserState('test.filter', $native);
            }

            $list = $this->app->input->get('list', null, 'array');
            if (is_array($list)) {
                $this->app->setUserState('test.list', $list);
            }

            $list = $this->app->getUserState('test.list', []);
            $parts = explode(' ', $list['fullordering'] ?? ($ordering . ' ' . $direction));
            $this->setState('list.ordering', $parts[0]);
            $this->setState('list.direction', $parts[1]);
            // Joomla's compatibility layer may apply historical sort fields
            // after reading fullordering. The component must reassert native values.
            if ($this->app->input->exists('filter_order')) {
                $this->setState('list.ordering', $this->app->input->get('filter_order', '', 'raw'));
            }
            if ($this->app->input->exists('filter_order_Dir')) {
                $this->setState('list.direction', $this->app->input->get('filter_order_Dir', '', 'raw'));
            }
            $this->setState('list.start', $this->app->getUserState('test.limitstart', 25));
        }

        public function setState($name, $value): void
        {
            $this->state[$name] = $value;
        }

        public function getState($name, $default = null)
        {
            return $this->state[$name] ?? $default;
        }

        protected function getStoreId($id = '')
        {
            return hash('sha256', $id);
        }

        public function reload(array $values): void
        {
            $this->app->input->values = $values;
            $this->populateState();
        }

        public function cacheKey(): string
        {
            return $this->getStoreId();
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\AgegroupsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\SportstypesModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\EventtypesModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\PositionsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\StatisticsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\LeaguesModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\PlaygroundsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ClubnamesModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ExtrafieldsModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\RosterpositionsModel;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/AdministratorListFilterState.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/EventtypesModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/PositionsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/StatisticsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/AgegroupsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/SportstypesModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/LeaguesModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/PlaygroundsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/ClubnamesModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/ExtrafieldsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/RosterpositionsModel.php';

    function same($expected, $actual, string $reason): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($reason . ': ' . var_export($actual, true));
        }
    }

    $cases = [
        [new AgegroupsModel(), 'obj', ['search_nation' => 'DEU', 'sports_type' => '2']],
        [new SportstypesModel(), 's', []],
        [new EventtypesModel(), 'obj', ['sports_type' => '2']],
        [new PositionsModel(), 'po', ['sports_type' => '2', 'persontype' => '3']],
        [new StatisticsModel(), 'obj', ['sports_type' => '2']],
        [new LeaguesModel(), 'obj', [
            'search_nation' => 'DEU',
            'search_agegroup' => '3',
            'search_league_level' => '4',
            'search_champions_complete' => '0',
            'search_associations_leagues' => '6',
            'search_federation' => '5',
        ]],
        [new PlaygroundsModel(), 'v', ['search_nation' => 'DEU']],
        [new ClubnamesModel(), 'obj', ['search_nation' => 'DEU']],
        [new ExtrafieldsModel(), 'obj', []],
        [new RosterpositionsModel(), 'obj', []],
    ];

    foreach ($cases as [$model, $prefix, $additionalFilters]) {
        $column = $prefix . '.id';
        $filter = ['search' => 'native', 'state' => '0'] + $additionalFilters;

        $model->reload([
            'filter' => $filter,
            'filter_search_nation' => 'FRA',
            'filter_search_federation' => '9',
            'filter_search_champions_complete' => '1',
            'filter_search' => 'old',
            'filter_state' => '1',
            'list' => ['fullordering' => $column . ' DESC'],
            'filter_order' => $prefix . '.name',
            'filter_order_Dir' => 'ASC',
        ]);
        same('native', $model->getState('filter.search'), 'Native search wins');
        same('0', $model->getState('filter.state'), 'Zero is a valid status');
        same($column, $model->getState('list.ordering'), 'Native ordering wins');
        same('DESC', $model->getState('list.direction'), 'Native order direction wins');
        if ($model instanceof LeaguesModel) {
            same('DEU', $model->app->getUserState('com_sportsmanagement.leaguenation', ''), 'Dependent league country remains native');
            same('5', $model->app->getUserState('com_sportsmanagement.leaguefederation', ''), 'Dependent league federation remains native');
            same('0', $model->getState('filter.search_champions_complete'), 'Zero is a valid champions-complete choice');
        }

        $filtered = $model->cacheKey();

        $model->reload([]);
        same('native', $model->getState('filter.search'), 'Search survives next request');
        same('0', $model->getState('filter.state'), 'Status survives next request');
        foreach ($filter as $key => $value) {
            same($value, $model->getState('filter.' . $key), 'Filter survives next request: ' . $key);
            $model->setState('filter.' . $key, 'different');
            if ($filtered === $model->cacheKey()) {
                throw new \RuntimeException('Different filters must not share a list cache key: ' . $key);
            }
            $model->setState('filter.' . $key, $value);
        }

        $model->reload([
            'filter' => array_fill_keys(array_keys($filter), ''),
            'filter_search' => 'old', 'filter_search_nation' => 'FRA', 'filter_search_federation' => '9',
        ]);
        same('', $model->getState('filter.search'), 'Native reset overrides legacy search');
        same('', $model->getState('filter.state'), 'Native reset clears status');
        foreach (array_keys($additionalFilters) as $key) {
            same('', $model->getState('filter.' . $key), 'Native reset clears ' . $key);
        }

        if ($model instanceof LeaguesModel) {
            same('', $model->app->getUserState('com_sportsmanagement.leaguenation', 'old'), 'Dependent league country is cleared');
            same('', $model->app->getUserState('com_sportsmanagement.leaguefederation', 'old'), 'Dependent league federation is cleared');
        }
        if ($filtered === $model->cacheKey()) {
            throw new \RuntimeException('Different filters must not share a list cache key');
        }

        $model->reload(['filter_search' => 'legacy', 'filter_state' => '1', 'filter_order' => $column, 'filter_order_Dir' => 'ASC']);
        same('legacy', $model->getState('filter.search'), 'Flat legacy searches still work');
        same('1', $model->getState('filter.state'), 'Flat legacy status still works');
        same(0, $model->getState('list.start'), 'Changed legacy filter resets pagination');
        same($column, $model->getState('list.ordering'), 'Flat legacy sort still works');
        same(0, $model->app->getUserState('test.limitstart', -1), 'Correct Joomla pagination session key is reset');
        $model->reload([]);
        same($column, $model->getState('list.ordering'), 'Legacy sort survives next request');
        same('1', $model->getState('filter.state'), 'Legacy status survives next request');

        if ($model instanceof StatisticsModel || $model instanceof RosterpositionsModel) {
            $model->reload(['filter_published' => '0']);
            same('0', $model->getState('filter.state'), 'Historic publication selector remains supported');
            $model->reload(['filter' => ['state' => ''], 'filter_published' => '1']);
            same('', $model->getState('filter.state'), 'Native status reset wins over historic publication selector');
        }

        $model->reload(['list' => ['fullordering' => 'invalid SQL DESC'], 'filter_order' => $column]);
        same($prefix . '.name', $model->getState('list.ordering'), 'Invalid native order safely falls back to default');

        $model->reload(['filter' => ['search' => ['malformed'], 'state' => '0']]);
        same('', $model->getState('filter.search'), 'Structured search values rejected');
        same('0', $model->getState('filter.state'), 'Other filters remain usable');
    }

    echo "Ten native administrator list models: filter, sorting, pagination and cache regression checks passed.\n";
}
