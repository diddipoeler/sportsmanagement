<?php
/**
 * Verify the native Teamplan referee reader's project scope and strict IDs.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    class ParameterType { public const INTEGER = 1; }
}
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryInterface {}
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementProjectModel
    {
        public static object $db;
        public int $project = 0;
        /** Accept optional native model configuration without loading Joomla. */
        public function __construct($config = [], ?\Joomla\CMS\MVC\Factory\MVCFactoryInterface $factory = null) {}
        /** Return the selected project from the model fixture. */
        public function getProjectId(): int { return $this->project; }
        /** Supply the in-memory database to the production reader. */
        protected function getDatabase(): object { return self::$db; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementProjectModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\TeamplanViewDataModel;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Service/MatchPresentationReader.php';
    require dirname(__DIR__, 2) . '/site/src/Model/TeamplanViewDataModel.php';

    final class RefereeQuery
    {
        public array $joins = [], $where = [], $bindings = [], $ids = [], $orders = [];
        /** Record the native query builder calls without executing SQL. */
        public function __call(string $name, array $args): self
        {
            switch ($name) {
                case 'join': $this->joins[] = $args[1]; break;
                case 'where': $this->where[] = $args[0]; break;
                case 'bind': $this->bindings[$args[0]] = $args[1]; break;
                case 'whereIn': $this->ids[$args[0]] = $args[1]; break;
                case 'order': $this->orders = $args[0]; break;
            }
            return $this;
        }
    }

    final class RefereeDatabase
    {
        public array $queries = [];
        /** Return a fresh query rather than supporting the historical API. */
        public function createQuery(): RefereeQuery { return new RefereeQuery(); }
        /** Preserve the requested source or field name in the query fixture. */
        public function quoteName(string $name, ?string $alias = null): string
        {
            return $name . ($alias === null ? '' : ' AS ' . $alias);
        }
        /** Record a prepared query so the test can inspect bindings. */
        public function setQuery(RefereeQuery $query): void { $this->queries[] = $query; }
        /** Return assignments including a deliberately unexpected match ID. */
        public function loadObjectList(): array
        {
            return [(object) ['match_id' => 21, 'value' => 9], (object) ['match_id' => 99, 'value' => 8]];
        }
    }

    $db = new RefereeDatabase();
    SportsManagementProjectModel::$db = $db;
    $model = new TeamplanViewDataModel();
    if ($model->getMatchReferees([21], false) !== [] || $db->queries !== []) {
        throw new RuntimeException('An absent project must not query referee assignments.');
    }
    $model->project = 37;
    if ($model->getMatchReferees(['21junk', [], true, -1], false) !== [] || $db->queries !== []) {
        throw new RuntimeException('Malformed match identifiers created a referee query.');
    }
    foreach ([true => 'mr', false => 'link'] as $teams => $alias) {
        $rows = $model->getMatchReferees([21, '021', '21junk'], (bool) $teams);
        $query = end($db->queries);
        if (array_keys($rows) !== [21] || $query->ids !== [$alias . '.match_id' => [21]]
            || $query->bindings !== [':refereeProjectId' => 37]
            || !in_array('r.project_id = :refereeProjectId', $query->where, true)
            || !str_contains(implode(' ', $query->joins), 'r.id = m.round_id')
            || !str_contains(implode(' ', $query->joins), 'm.id = ' . $alias . '.match_id')) {
            throw new RuntimeException('Teamplan referee read lost its project or match boundary.');
        }
    }
    echo "Native Teamplan referee scope passed.\n";
}
