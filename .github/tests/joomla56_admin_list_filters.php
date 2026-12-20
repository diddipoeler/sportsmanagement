<?php
/**
 * Test age-group and sports-type filter precedence and independent list caches.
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
            $this->setState('list.start', 25);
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

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Model/AgegroupsModel.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/SportstypesModel.php';

    function same($expected, $actual, string $reason): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($reason . ': ' . var_export($actual, true));
        }
    }

    foreach ([new AgegroupsModel(), new SportstypesModel()] as $model) {
        $age = $model instanceof AgegroupsModel;
        $column = $age ? 'obj.id' : 's.id';
        $filter = ['search' => 'native', 'state' => '0'];
        if ($age) {
            $filter += ['search_nation' => 'DEU', 'sports_type' => '2'];
        }

        $model->reload([
            'filter' => $filter,
            'filter_search' => 'old',
            'filter_state' => '1',
            'list' => ['fullordering' => $column . ' DESC'],
            'filter_order' => $age ? 'obj.name' : 's.name',
            'filter_order_Dir' => 'ASC',
        ]);
        same('native', $model->getState('filter.search'), 'Native search wins');
        same('0', $model->getState('filter.state'), 'Zero is a valid status');
        same($column, $model->getState('list.ordering'), 'Native ordering wins');
        same('DESC', $model->getState('list.direction'), 'Native order direction wins');
        $filtered = $model->cacheKey();

        $model->reload([]);
        same('native', $model->getState('filter.search'), 'Search survives next request');
        same('0', $model->getState('filter.state'), 'Status survives next request');
        if ($age) {
            same('DEU', $model->getState('filter.search_nation'), 'Nation survives next request');
            same('2', $model->getState('filter.sports_type'), 'Sport survives next request');
            $model->setState('filter.sports_type', '3');
            if ($filtered === $model->cacheKey()) {
                throw new \RuntimeException('Different sports must not share a list cache key');
            }
        }

        $model->reload(['filter' => array_fill_keys(array_keys($filter), ''), 'filter_search' => 'old']);
        same('', $model->getState('filter.search'), 'Native reset overrides legacy search');
        same('', $model->getState('filter.state'), 'Native reset clears status');
        if ($filtered === $model->cacheKey()) {
            throw new \RuntimeException('Different filters must not share a list cache key');
        }

        $model->reload(['filter_search' => 'legacy', 'filter_state' => '1', 'filter_order' => $column, 'filter_order_Dir' => 'ASC']);
        same('legacy', $model->getState('filter.search'), 'Flat legacy searches still work');
        same('1', $model->getState('filter.state'), 'Flat legacy status still works');
        same(0, $model->getState('list.start'), 'Changed legacy filter resets pagination');
        same($column, $model->getState('list.ordering'), 'Flat legacy sort still works');

        $model->reload(['filter' => ['search' => ['malformed'], 'state' => '0']]);
        same('', $model->getState('filter.search'), 'Structured search values rejected');
        same('0', $model->getState('filter.state'), 'Other filters remain usable');
    }

    echo "Agegroups and Sportstypes native/legacy filter and cache regression checks passed.\n";
}
