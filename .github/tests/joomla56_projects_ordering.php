<?php
/**
 * Project-list ordering persistence regression for Joomla 5/6.
 *
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    final class ProjectSortFixtureInput
    {
        public object $post;

        /** Create the request and its POST group. */
        public function __construct(private array $values, bool $isPost = false)
        {
            $this->post = $isPost ? $this : new class {
                /** Return the default for an empty POST group. */
                public function get($name, $default = null, $type = 'raw') { return $default; }
            };
        }

        /** Read a fixture request value. */
        public function get($name, $default = null, $type = 'raw') { return $this->values[$name] ?? $default; }
        /** Check for a submitted field. */
        public function exists($name): bool { return array_key_exists($name, $this->values); }
        /** Write a fixture request value. */
        public function set($name, $value): void { $this->values[$name] = $value; }
    }

    final class ProjectSortFixtureApplication
    {
        private array $session = [];
        private ProjectSortFixtureInput $input;

        /** Switch requests while preserving the logged-in user's session. */
        public function request(array $values = [], bool $isPost = false): void
        {
            $this->input = new ProjectSortFixtureInput($values, $isPost);
        }

        /** Return the current request. */
        public function getInput(): ProjectSortFixtureInput { return $this->input; }
        /** Read the fixture session. */
        public function getUserState($name, $default = null) { return $this->session[$name] ?? $default; }
        /** Update the fixture session. */
        public function setUserState($name, $value): void { $this->session[$name] = $value; }
        /** Supply the configured page size. */
        public function get($name, $default = null) { return $name === 'list_limit' ? 25 : $default; }
        /** Reproduce the Joomla session/request precedence. */
        public function getUserStateFromRequest($key, $field, $default = null)
        {
            if ($this->input->exists($field)) {
                $this->setUserState($key, $this->input->get($field));
            }
            return $this->getUserState($key, $default);
        }
    }

    final class ProjectSortFixtureRegistry
    {
        private array $values = [];
        /** Return a state value. */
        public function get($name, $default = null) { return $this->values[$name] ?? $default; }
        /** Set a state value. */
        public function set($name, $value): void { $this->values[$name] = $value; }
    }

    // Model the relevant Joomla ListModel behaviour: native list state is
    // stored in the session, while legacy grid.sort overrides only the
    // current model state when a native list group also exists.
    abstract class SportsManagementListModel
    {
        public static ProjectSortFixtureApplication $app;
        protected string $context = 'com_sportsmanagement.projects';
        protected array $filter_fields;
        protected ProjectSortFixtureRegistry $state;

        /** Initialise the model fixture. */
        public function __construct($config = [], $factory = null)
        {
            $this->filter_fields = $config['filter_fields'];
            $this->state = new ProjectSortFixtureRegistry();
        }

        /** Return the shared administrator session. */
        protected function administratorApplication(): ProjectSortFixtureApplication { return self::$app; }
        /** Set list state. */
        public function setState($name, $value): void { $this->state->set($name, $value); }
        /** Expose the real ProjectsModel population for a new request. */
        public function loadFixture(): ProjectSortFixtureRegistry
        {
            $this->populateState();
            return $this->state;
        }

        /** Reproduce Joomla's modern and legacy ordering paths. */
        protected function populateState($ordering = null, $direction = null)
        {
            $app = $this->administratorApplication();
            $in = $app->getInput();
            $app->getUserStateFromRequest($this->context . '.filter', 'filter', []);
            $list = $app->getUserStateFromRequest($this->context . '.list', 'list', []);
            if ($list) {
                foreach ($list as $key => $value) {
                    if ($key === 'fullordering') {
                        [$column, $dir] = explode(' ', $value, 2);
                        $this->setState('list.ordering', in_array($column, $this->filter_fields, true) ? $column : $ordering);
                        $this->setState('list.direction', in_array(strtoupper($dir), ['ASC', 'DESC'], true) ? $dir : $direction);
                    } elseif ($key === 'ordering') {
                        $value = in_array($value, $this->filter_fields, true) ? $value : $ordering;
                    } elseif ($key === 'direction') {
                        $value = in_array(strtoupper($value), ['ASC', 'DESC'], true) ? $value : $direction;
                    }
                    $this->setState('list.' . $key, $value);
                }
            } else {
                $this->setState('list.limit', $app->get('list_limit'));
                $this->setState('list.ordering', $app->getUserStateFromRequest($this->context . '.ordercol', 'filter_order', $ordering));
                $this->setState('list.direction', $app->getUserStateFromRequest($this->context . '.orderdirn', 'filter_order_Dir', $direction));
            }

            $oldColumn = $in->get('filter_order');
            $oldDirection = $in->get('filter_order_Dir');
            if ($oldColumn && in_array($oldColumn, $this->filter_fields, true)) {
                $this->setState('list.ordering', $oldColumn);
            }
            if ($oldDirection && in_array(strtoupper($oldDirection), ['ASC', 'DESC'], true)) {
                $this->setState('list.direction', $oldDirection);
            }
            $this->setState('list.start', 0);
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Model/ProjectsModel.php';

    use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectSortFixtureApplication;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementListModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectsModel;

    /** Assert the real model's ordering, direction and page size. */
    function checkProjectSort(array $request, bool $post, string $column, string $direction, int $limit): void
    {
        SportsManagementListModel::$app->request($request, $post);
        $state = (new ProjectsModel())->loadFixture();
        $actual = [$state->get('list.ordering'), $state->get('list.direction'), (int) $state->get('list.limit')];
        if ($actual !== [$column, $direction, $limit]) {
            throw new \RuntimeException('Expected ' . json_encode([$column, $direction, $limit]) . '; got ' . json_encode($actual));
        }
    }

    SportsManagementListModel::$app = new ProjectSortFixtureApplication();
    checkProjectSort([], false, 'p.name', 'ASC', 25);
    checkProjectSort(['list' => ['limit' => 50], 'filter_order' => 's.name', 'filter_order_Dir' => 'DESC'], true, 's.name', 'DESC', 50);
    // Return from an individual project: no list or sort values in the URL.
    checkProjectSort([], false, 's.name', 'DESC', 50);
    checkProjectSort(['list' => ['limit' => 50], 'filter_order' => 's.name', 'filter_order_Dir' => 'ASC'], true, 's.name', 'ASC', 50);
    checkProjectSort([], false, 's.name', 'ASC', 50);
    // Change the visible filters or page size without submitting sort fields.
    checkProjectSort(['list' => ['limit' => 100], 'filter' => ['search' => 'Example']], true, 's.name', 'ASC', 100);
    checkProjectSort([], false, 's.name', 'ASC', 100);
    // Native list sorting and legacy table-header sorting must both work.
    checkProjectSort(['list' => ['fullordering' => 'l.name DESC', 'limit' => 100]], true, 'l.name', 'DESC', 100);
    checkProjectSort([], false, 'l.name', 'DESC', 100);
    checkProjectSort(['list' => ['limit' => 100], 'filter_order' => 'p.name', 'filter_order_Dir' => 'ASC'], true, 'p.name', 'ASC', 100);
    checkProjectSort([], false, 'p.name', 'ASC', 100);

    // Independent administrator sessions must not share this preference.
    SportsManagementListModel::$app = new ProjectSortFixtureApplication();
    checkProjectSort([], false, 'p.name', 'ASC', 25);
    echo "Project list sort column, direction and limit survive returning from an individual project.\n";
}
