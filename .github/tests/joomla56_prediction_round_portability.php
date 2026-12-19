<?php
/**
 * Joomla 5/6 prediction round selection regression with isolated query fixtures.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    final class ParameterType { public const INTEGER = 1; }
}
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    /** Isolated constructor and database seam for real prediction models. */
    abstract class SportsManagementModel {
        public static array $connections = [];
        private int $selector = 0;
        public function __construct($config = [], $factory = null) {}
        protected function siteApplication(): object {
            return new class {
                public function getInput(): object {
                    return new class {
                        public function getInt(string $name, int $default = 0): int { return $default; }
                    };
                }
            };
        }
        public function setDatabaseSelector(int $selector): void { $this->selector = $selector; }
        public function getDatabase(): object { return self::$connections[$this->selector]; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\PredictionentryModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\PredictionModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\PredictionrankingModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\PredictionresultsModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementModel;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['SportsManagementPredictionModel', 'SportsManagementPredictionReadModel', 'PredictionentryModel', 'PredictionModel', 'PredictionrankingModel', 'PredictionresultsModel'] as $name) {
        require_once $root . '/site/src/Model/' . $name . '.php';
    }
    /** Query recorder rejecting database-specific slug expressions. */
    final class PredictionQueryFixture {
        public array $selects = [], $params = [], $orders = [], $joins = [], $filters = [], $where = [];
        public function select(array|string $columns): self {
            foreach ((array) $columns as $column) {
                if (str_contains($column, 'CONCAT_WS(')) {
                    throw new \RuntimeException('MySQL-only slug expression in prediction query.');
                }
                $this->selects[] = $column;
            }
            return $this;
        }
        public function from(string $table): self { return $this; }
        public function where(string $expression): self { $this->where[] = $expression; return $this; }
        public function bind(string $key, mixed $value, int $type): self { $this->params[$key] = $value; return $this; }
        public function order(string $order): self { $this->orders[] = $order; return $this; }
        public function whereIn(string $field, array $values, int $type): self { $this->filters[$field] = $values; return $this; }
        public function join(string $type, string $on): self { $this->joins[] = $on; return $this; }
    }
    /** Database fixture consumes explicitly provided read results. */
    final class PredictionDatabaseFixture {
        public array $queries = [], $results = [];
        public function createQuery(): PredictionQueryFixture { return new PredictionQueryFixture(); }
        public function quoteName(string $name, ?string $alias = null): string {
            return $name . ($alias === null ? '' : ' AS ' . $alias);
        }
        public function setQuery(PredictionQueryFixture $query, int $offset = 0, int $limit = 0): void { $this->queries[] = $query; }
        private function take(): mixed {
            if (!$this->results) { throw new \RuntimeException('Unexpected prediction query.'); }
            return array_shift($this->results);
        }
        public function loadObjectList(): array { return $this->take(); }
        public function loadObject(): ?object { return $this->take(); }
        public function loadResult(): mixed { return $this->take(); }
    }
    /** Throw a descriptive failure without relying on PHP assertion settings. */
    function expectPrediction(bool $condition, string $message): void {
        if (!$condition) { throw new \RuntimeException($message); }
    }

    $db = new PredictionDatabaseFixture();
    $alternate = new PredictionDatabaseFixture();
    SportsManagementModel::$connections = [$db, $alternate];
    $model = new PredictionentryModel();
    $model->setLegacyContext(4, 0, 7);
    $db->results[] = [(object) ['id' => 11, 'alias' => 'round-one', 'text' => 'First'], (object) ['id' => 12, 'alias' => '', 'text' => 'Second']];
    $options = $model->getRoundNames(0, 'DESC', [11, '12', 11]);
    $query = end($db->queries);
    expectPrediction($query->params[':predictionRoundOptionsProjectId'] === 7 && $query->orders === ['id DESC'] && $query->filters === ['id' => [11, 12]], 'Native round scope, ordering or filter changed.');
    expectPrediction((array) $options[0] === ['value' => '11:round-one', 'text' => 'First'] && (array) $options[1] === ['value' => '12', 'text' => 'Second'], 'Native round options changed shape or alias handling.');
    $count = count($db->queries);
    expectPrediction($model->getPredictionRoundOptions(7, 'ASC', [0, -4, ['9'], '8-invalid']) === [] && count($db->queries) === $count, 'Malformed filter incorrectly widened query.');
    expectPrediction($model->getPredictionRoundOptions(0) === [], 'Missing project incorrectly widened query.');

    $db->results[] = (object) ['id' => 12, 'alias' => null];
    expectPrediction($model->getProjectCurrentRoundSlug(7) === '12', 'Aliasless current round not usable.');
    $query = end($db->queries);
    expectPrediction(str_contains($query->joins[0], 'p.id = r.project_id'), 'Current round can escape project ownership.');
    $db->results = [null, (object) ['id' => 11, 'alias' => 'round-one']];
    expectPrediction($model->getProjectCurrentRoundSlug(7) === '11:round-one', 'Missing or foreign current round must fall back locally.');
    $query = end($db->queries);
    expectPrediction($query->params[':fallbackRoundProjectId'] === 7 && $query->orders === ['r.id ASC'], 'Fallback project scope or order changed.');
    $db->results[] = 12;
    expectPrediction($model->resolveLegacyRoundSlug(7, 12) === null && end($db->queries)->selects === ['id'], 'Existing round with zero round code must remain selected.');
    $db->results = [null, null, null];
    expectPrediction($model->resolveLegacyRoundSlug(7, 99) === null, 'Project without rounds returned a reference.');

    // Historical static callers must refresh when project, ordering, filter or database changes.
    $db->results[] = [(object) ['id' => 11, 'alias' => 'one', 'text' => 'First']];
    expectPrediction(PredictionModel::getRoundNames(7)[0]->value === '11:one', 'Initial legacy round lookup failed.');
    $db->results[] = [(object) ['id' => 51, 'alias' => '', 'text' => 'Other']];
    expectPrediction(PredictionModel::getRoundNames(8, 'DESC', [51])[0]->value === '51', 'Static cache reused options from another project.');
    $query = end($db->queries);
    expectPrediction($query->params[':predictionRoundOptionsProjectId'] === 8 && $query->orders === ['id DESC'] && $query->filters === ['id' => [51]], 'Legacy query did not retain selection arguments.');
    PredictionModel::$cfg_which_database = 1;
    $alternate->results[] = [(object) ['id' => 66, 'alias' => null, 'text' => 'Alternate']];
    expectPrediction(PredictionModel::getRoundNames(8)[0]->value === '66', 'Legacy options must not be cached across database selectors.');

    $db->results[] = (object) ['id' => 4, 'alias' => '', 'name' => 'Game'];
    expectPrediction($model->getPredictionGame()->slug === '4', 'Prediction game aliasless route failed.');
    $db->results[] = [(object) ['id' => 20, 'prediction_id' => 7, 'pjName' => 'Project', 'jsm_route_alias' => '']];
    $options = $model->getPredictionProjectNameOptions(4, 'DESC');
    expectPrediction((array) $options[0] === ['id' => 20, 'prediction_id' => 7, 'pjName' => 'Project', 'slug' => '7'], 'Prediction project options changed historical fields.');
    // Membership references must retain the actual joined user ID, not an orphaned foreign key.
    $model->setLegacyContext(4, 17, 7);
    $db->results[] = (object) ['id' => 17, 'user_id' => 9, 'username' => 'player', 'jsm_route_user_id' => 9];
    $member = $model->getPredictionMember();
    expectPrediction($member->pmID === '17:player' && $member->joomuserID === '9:player' && !property_exists($member, 'jsm_route_user_id'), 'Member route contract changed.');
    expectPrediction(end($db->queries)->params === [':predictionMemberGameId' => 4, ':predictionMemberId' => 17], 'Member query lost its game scope.');
    $db->results[] = (object) ['id' => 17, 'user_id' => 9, 'username' => null, 'jsm_route_user_id' => null];
    $member = $model->getPredictionMember();
    expectPrediction($member->pmID === '17' && $member->joomuserID === '', 'Missing joined user must not acquire an account route.');
    $db->results[] = null;
    expectPrediction($model->getPredictionMember()->pmID === 0, 'Missing member must still return an empty identity.');

    $db->results[] = [
        (object) ['project_id' => 7, 'start_date' => '2026-01-01', 'jsm_route_project_id' => 7, 'jsm_route_alias' => ''],
        (object) ['project_id' => 98, 'start_date' => null, 'jsm_route_project_id' => null, 'jsm_route_alias' => null],
    ];
    $projects = $model->getPredictionProjects();
    expectPrediction($projects[0]->project_slug === '7' && $projects[1]->project_slug === '', 'Project list must preserve aliasless and missing joins.');
    expectPrediction(!property_exists($projects[0], 'jsm_route_alias') && !property_exists($projects[0], 'jsm_route_project_id'), 'Internal project routing columns leaked into the public object.');
    $db->results[] = (object) ['team_id' => 21, 'alias' => ''];
    expectPrediction($model->getProjectTeamInfo(44)->team_slug === '21', 'Aliasless team route failed.');
    $db->results[] = null;
    expectPrediction($model->getProjectTeamInfo(44) === null, 'Missing team must stay null.');

    // Exercise both public project-model entry points, not only the common helper.
    foreach ([PredictionrankingModel::class => 'getRankingProject', PredictionresultsModel::class => 'getResultsProject'] as $class => $method) {
        $reader = new $class();
        $reader->setLegacyContext(4, 0, 7);
        $db->results[] = [(object) ['project_id' => 7, 'start_date' => '2026-01-01', 'jsm_route_project_id' => 7, 'jsm_route_alias' => '']];
        $db->results[] = (object) ['project_id' => 7, 'projectAlias' => '', 'start_date' => '0000-00-00', 'master_template' => 5];
        $db->results[] = '2026-01-01';
        $project = $reader->$method();
        expectPrediction($project->project_slug === '7' && $project->start_date === '2026-01-01' && $project->master_template === 5, 'Shared published-project metadata or zero-date fallback changed.');
        $query = $db->queries[count($db->queries) - 2];
        expectPrediction($query->params === [':publishedPredictionId' => 4, ':publishedProjectId' => 7] && in_array('pp.published = 1', $query->where, true), 'Shared project lookup must require the published game/project assignment.');
        $db->results = [null, (object) ['id' => 11, 'alias' => 'round-one']];
        expectPrediction($reader->getProjectCurrentRoundId(7) === 11, 'Ranking/results round must fall back locally, as a numeric ID.');
        $db->results = [null, null];
        expectPrediction($reader->getProjectCurrentRoundId(7) === 0, 'Project without rounds must return zero.');
    }
    expectPrediction(!$db->results && !$alternate->results, 'Not all regression read fixtures were consumed.');
    echo "Joomla 5/6 prediction round portability passed.\n";
}
