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

namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key; }
        public static function sprintf(string $key, mixed ...$args): string { return $key . ':' . implode(':', $args); }
    }
}
namespace Joomla\Database {
    final class ParameterType { public const INTEGER = 1; }
}
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {
        /** Mimic Joomla's optional model options and MVC factory constructor. */
        public function __construct($config = [], $factory = null) {}
    }
}
namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS\MVC\Factory {
    interface MVCFactoryServiceInterface {
        public function getMVCFactory(): object;
    }
}
namespace Joomla\CMS\Log {
    final class Log {
        public const ERROR = 3;
        public static array $messages = [];

        /** Record sanitised diagnostics emitted by the compatibility facade. */
        public static function add(string $message, int $level, string $category): void {
            self::$messages[] = $message;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementSiteApplicationResolver {
        /** Resolve the isolated Joomla application used by native and historical callers. */
        public static function resolve(): \PredictionApplicationFixture {
            return \PredictionApplicationFixture::$instance;
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    /** Isolated constructor and database seam for real prediction models. */
    abstract class SportsManagementModel {
        public static array $connections = [];
        private int $selector = 0;
        public function __construct($config = [], $factory = null) {}
        protected function siteApplication(): object {
            return \PredictionApplicationFixture::$instance;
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
    require_once $root . '/site/src/Service/SiteModelFactory.php';
    require_once $root . '/site/src/Service/PredictionScoringService.php';
    require_once $root . '/site/src/Service/PredictionScheduleService.php';
    require_once $root . '/site/src/Service/PredictionResultReceiptService.php';
    foreach (['SportsManagementPredictionModel', 'SportsManagementPredictionReadModel', 'PredictionentryModel', 'PredictionModel', 'PredictionrankingModel', 'PredictionresultsModel'] as $name) {
        require_once $root . '/site/src/Model/' . $name . '.php';
    }
    /**
     * Joomla input seam which preserves raw values instead of applying an integer filter.
     */
    final class PredictionInputFixture {
        public array $values = [];

        /** Return the requested raw selector or its default. */
        public function get(string $name, mixed $default = null, string $filter = 'raw'): mixed {
            return $this->values[$name] ?? $default;
        }

        /** Read non-identifier display controls using the legacy integer semantics. */
        public function getInt(string $name, int $default = 0): int {
            return (int) ($this->values[$name] ?? $default);
        }
    }

    /** Assertion seam for the installed component's native MVC factory. */
    final class PredictionFactoryFixture {
        public array $requests = [];
        public bool $missing = false;

        /** Create the selected native model and record the Joomla factory arguments. */
        public function createModel(string $name, string $client, array $config): ?object {
            $this->requests[] = [$name, $client, $config];
            return $this->missing ? null : new PredictionentryModel();
        }
    }

    /** Minimal installed Joomla component with the standard MVC factory contract. */
    final class PredictionComponentFixture implements \Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface {
        /** Preserve the factory supplied by the test application. */
        public function __construct(private PredictionFactoryFixture $factory) {}

        /** Return the native model factory for this installed component. */
        public function getMVCFactory(): object { return $this->factory; }
    }

    /** Provide the site application seam for static compatibility and native models. */
    final class PredictionApplicationFixture implements \Joomla\CMS\Application\CMSApplicationInterface {
        public static self $instance;
        public PredictionInputFixture $input;
        public PredictionFactoryFixture $factory;
        public bool $missingComponent = false;
        public array $messages = [];

        /** Create an isolated input and MVC factory. */
        public function __construct() {
            $this->input = new PredictionInputFixture();
            $this->factory = new PredictionFactoryFixture();
        }

        /** Return the current request input without losing raw values. */
        public function getInput(): PredictionInputFixture { return $this->input; }

        /** Identify the fixture as the Joomla frontend application. */
        public function isClient($name): bool { return $name === 'site'; }

        /** Resolve the installed SportsManagement component, never an arbitrary component. */
        public function bootComponent(string $component): object {
            if ($component !== 'com_sportsmanagement') {
                throw new \RuntimeException('Unexpected component boot.');
            }
            return $this->missingComponent ? new \stdClass() : new PredictionComponentFixture($this->factory);
        }

        /** Capture generic error messages exposed to frontend callers. */
        public function enqueueMessage(string $message, string $type): void {
            $this->messages[] = [$message, $type];
        }
    }

    PredictionApplicationFixture::$instance = new PredictionApplicationFixture();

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
        public function order(string|array $order): self { $this->orders[] = $order; return $this; }
        public function group(array|string $fields): self { return $this; }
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

    // Native model construction and the compatibility facade share strict raw request IDs.
    $app = PredictionApplicationFixture::$instance;
    $app->input->values = [
        'prediction_id' => '4junk', 'uid' => true, 'pj' => '007:project',
        'r' => '11:bad:slug', 'from' => '0012:round', 'to' => [13],
        'juid' => 3.5, 'cfg_which_database' => '1:external',
    ];
    $rawReader = new class extends \Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementPredictionModel {};
    expectPrediction($rawReader->getPredictionGameId() === 0 && $rawReader->getPredictionMemberId() === 0
        && $rawReader->getProjectId() === 7 && $rawReader->getRoundId() === 0
        && $rawReader->getFromRoundId() === 12 && $rawReader->getToRoundId() === 0
        && $rawReader->getJoomlaUserId() === 0 && $rawReader->getDatabaseSelector() === 0,
        'Native prediction construction partially converted malformed request identifiers.');
    new PredictionModel();
    expectPrediction(PredictionModel::$predictionGameID === 0 && PredictionModel::$predictionMemberID === 0
        && PredictionModel::$pjID === 7 && PredictionModel::$roundID === 0
        && PredictionModel::$from === 12 && PredictionModel::$to === 0
        && PredictionModel::$joomlaUserID === 0 && PredictionModel::$cfg_which_database === 0,
        'Historical prediction constructor disagrees with native request validation.');
    $app->input->values = [];

    $nativeFactory = new \ReflectionMethod(PredictionModel::class, 'nativePredictionModel');
    PredictionModel::$predictionGameID = '004:game';
    PredictionModel::$predictionMemberID = '17:member';
    PredictionModel::$pjID = '7:project';
    PredictionModel::$roundID = '11:round';
    PredictionModel::$cfg_which_database = '01';
    $created = $nativeFactory->invoke(null);
    expectPrediction($created instanceof PredictionentryModel
        && $created->getPredictionGameId() === 4 && $created->getPredictionMemberId() === 17
        && $created->getDatabaseSelector() === 1
        && end($app->factory->requests) === ['Predictionentry', 'Site', ['ignore_request' => true]],
        'Historical prediction did not delegate to the native Joomla MVC factory with explicit context.');
    $app->factory->missing = true;
    try {
        $nativeFactory->invoke(null);
        throw new \LogicException('A missing factory model must not trigger direct construction.');
    } catch (\RuntimeException $error) {
        expectPrediction($error->getMessage() === 'SportsManagement related site model is unavailable.', 'Unexpected native factory error.');
    }
    $app->missingComponent = true;
    try {
        $nativeFactory->invoke(null);
        throw new \LogicException('A missing component factory must fail closed.');
    } catch (\RuntimeException $error) {
        expectPrediction($error->getMessage() === 'SportsManagement site MVC factory is unavailable.', 'Unexpected component factory error.');
    }
    $app->missingComponent = false;
    // The historical avatar error return is retained, but diagnostics stay private.
    expectPrediction(PredictionModel::getPredictionMemberAvatar(17, 'prediction') === false
        && end($app->messages) === ['JERROR_AN_ERROR_HAS_OCCURRED', 'error']
        && count(\Joomla\CMS\Log\Log::$messages) === 1,
        'Legacy avatar factory failures escaped the generic frontend error boundary.');
    $app->factory->missing = false;
    PredictionModel::$predictionGameID = 0;
    PredictionModel::$predictionMemberID = 0;
    PredictionModel::$pjID = 0;
    PredictionModel::$roundID = 0;
    PredictionModel::$cfg_which_database = 0;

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
    // Bonus scoring consumes the already loaded published project settings.
    $bonusProject = (object) ['project_id' => 7, 'champ' => 1, 'final4' => 1,
        'league_champ' => 44, 'points_tipp_champ' => 10,
        'league_final4' => '44,45,46,47', 'points_tipp_final4' => 3];
    $ranker = new PredictionrankingModel();
    $ranker->setLegacyContext(4, 0, 7, 11);
    $championMethod = new \ReflectionMethod($ranker, 'getChampionTipData');
    $final4Method = new \ReflectionMethod($ranker, 'getFinal4TipData');
    $db->results = [(object) ['team_id' => 21, 'alias' => 'first'],
        (object) ['team_id' => 22, 'alias' => 'second'], null];
    $queryCount = count($db->queries);
    $champion = $championMethod->invoke($ranker, $bonusProject, '7,44;8,99');
    $final4 = $final4Method->invoke($ranker, $bonusProject, '7,44;7,44;7,45junk;8,88;7,45;7,666');
    expectPrediction($champion['teamId'] === 44 && $champion['points'] === 10
        && array_column($final4, 'teamId') === [44, 45]
        && array_column($final4, 'points') === [3, 3], 'Bonus scoring awarded an invalid, foreign or duplicate team.');
    expectPrediction(count($db->queries) === $queryCount + 3, 'Bonus evaluation must not requery the prediction project for each member.');
    foreach (array_slice($db->queries, $queryCount) as $teamQuery) {
        expectPrediction($teamQuery->params[':projectTeamInfoProjectId'] === 7
            && in_array('pt.project_id = :projectTeamInfoProjectId', $teamQuery->where, true), 'Bonus team lookup omitted its project boundary.');
    }
    $final4Method->invoke($ranker, $bonusProject, '7,44;7,45;7,666');
    expectPrediction(count($db->queries) === $queryCount + 3, 'Repeated and missing bonus team lookups should be reused.');

    $scoring = new \Diddipoeler\Component\SportsManagement\Site\Service\PredictionScoringService();
    expectPrediction($scoring->championPoints(44, $bonusProject) === 10
        && $scoring->championPoints(45, $bonusProject) === 0
        && $scoring->championPoints(44, null) === false
        && $scoring->final4Points(44, (object) ['league_final4' => '44,44,45,46']) === false
        && $scoring->final4Points(44, (object) ['league_final4' => '44junk,45,46,47']) === false,
        'Bonus rules must distinguish incomplete evaluation from an incorrect prediction.');
    PredictionModel::$predictionGameID = 4;
    PredictionModel::$pjID = 7;
    PredictionModel::$cfg_which_database = 0;
    $db->results = [$bonusProject, $bonusProject, $bonusProject];
    expectPrediction(PredictionModel::getChampionPoints('7,45;7,44') === 10
        && PredictionModel::getFinal4Points('7,44;7,45') === 3
        && PredictionModel::getChampionPoints('7,44junk') === 0, 'Historical bonus callers no longer delegate to the shared rules.');

    // Reusing a model across a project/database switch must not retain old
    // ranking data, results data, round ranges or scoped team lookups.
    foreach ([PredictionrankingModel::class => ['rankingProject', 'rankingData'],
        PredictionresultsModel::class => ['resultsProject', 'resultsData']] as $type => [$projectProperty, $dataProperty]) {
        $reader = new $type();
        $reader->setLegacyContext(4, 0, 7, 11);
        (new \ReflectionProperty($type, $projectProperty))->setValue($reader, $bonusProject);
        (new \ReflectionProperty($type, $dataProperty))->setValue($reader, ['old' => true]);
        (new \ReflectionProperty($type, 'limit'))->setValue($reader, 20);
        $reader->setLegacyContext(5, 0, 8, 41, 1);
        expectPrediction((new \ReflectionProperty($type, $projectProperty))->getValue($reader) === null
            && (new \ReflectionProperty($type, $dataProperty))->getValue($reader) === null
            && (new \ReflectionProperty($type, 'limit'))->getValue($reader) === 0
            && (new \ReflectionProperty($type, 'fromRoundId'))->getValue($reader) === 41
            && (new \ReflectionProperty($type, 'toRoundId'))->getValue($reader) === 41
            && $reader->getDatabaseSelector() === 1,
            'Prediction context rebind retained old data, pagination or range.');
        $reader->setDatabaseSelector(9);
        expectPrediction($reader->getDatabaseSelector() === 0, 'Prediction model retained an unsupported database selector.');
    }
    // A direct rebind restores the requested IDs rather than carrying a fallback
    // resolved against the previously selected database into the new connection.
    $ranker->setLegacyContext(4, 17, 7, 11);
    $baseType = \Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementPredictionModel::class;
    foreach (['predictionMemberId' => 88, 'projectId' => 9, 'roundId' => 91,
        'fromRoundId' => 90, 'toRoundId' => 99] as $property => $value) {
        (new \ReflectionProperty($baseType, $property))->setValue($ranker, $value);
    }
    $ranker->setDatabaseSelector(1);
    foreach (['predictionMemberId' => 17, 'projectId' => 7, 'roundId' => 11,
        'fromRoundId' => 11, 'toRoundId' => 11] as $property => $value) {
        expectPrediction((new \ReflectionProperty($baseType, $property))->getValue($ranker) === $value,
            'Direct database rebind retained a previously resolved ' . $property . '.');
    }
    $resultsReader = new PredictionresultsModel();
    $parseResultIds = new \ReflectionMethod($resultsReader, 'parseIds');
    expectPrediction($parseResultIds->invoke($resultsReader, ['7:round', true, 3.5, ['008', '12:bad:slug', '9junk', '7']]) === [7, 8],
        'Results ID filters must share strict validation while retaining nested configurations.');
    $alternate->results[] = (object) ['team_id' => 121, 'alias' => 'alternate'];
    $alternateChampion = $championMethod->invoke($ranker, $bonusProject, '7,44');
    expectPrediction($alternateChampion['team']->team_id === 121, 'A direct database rebind reused a team from another connection.');

    // Real native and historical scoring must share rules without sharing another game's ratings.
    $project = (object) [
        'prediction_id' => 4, 'mode' => 0, 'points_tipp' => 1,
        'points_correct_result' => 5, 'points_correct_diff' => 3,
        'points_correct_draw' => 2, 'points_correct_tendence' => 1,
        'points_correct_result_joker' => 12,
    ];
    $result = $model->createResultObject(2, 1, 1, 2, 1, false, 0, 0, 11);
    $rating = static fn (int $exact): object => (object) [
        'round_id' => 11, 'points_correct_result' => $exact, 'points_tipp' => 1,
        'points_correct_diff' => 3, 'points_correct_draw' => 2, 'points_correct_tendence' => 1,
    ];
    $model->setLegacyContext(4, 17, 7);
    $db->results[] = [11 => $rating(8)];
    $queryCount = count($db->queries);
    expectPrediction($model->scorePredictionResult($project, $result) === 8
        && $model->scorePredictionResult($project, $result) === 8
        && count($db->queries) === $queryCount + 1, 'Round ratings must be reused within one native game.');
    expectPrediction(end($db->queries)->params[':ratingPredictionId'] === 4, 'Round rating query lost game scope.');
    $other = clone $project;
    $other->prediction_id = 5;
    $db->results[] = [11 => $rating(9)];
    expectPrediction($model->scorePredictionResult($other, $result) === 9, 'Native score reused another game rating.');
    $model->setLegacyContext(4, 17, 7, 0, 1);
    $alternate->results[] = [11 => $rating(10)];
    expectPrediction($model->scorePredictionResult($project, $result) === 10, 'Native score reused a different database rating.');
    $model->setLegacyContext(4, 17, 7);
    PredictionModel::$cfg_which_database = 0;
    $db->results[] = [11 => $rating(6)];
    expectPrediction(PredictionModel::getMemberPredictionPointsForSelectedMatch($project, $result) === 6, 'Historical standard scoring disagrees.');
    $db->results[] = [11 => $rating(7)];
    expectPrediction(PredictionModel::getMemberPredictionPointsForSelectedMatch($other, $result) === 7, 'Historical chart leaked across games.');
    PredictionModel::$cfg_which_database = 1;
    $alternate->results[] = [11 => $rating(13)];
    expectPrediction(PredictionModel::getMemberPredictionPointsForSelectedMatch($project, $result) === 13, 'Historical chart leaked across connections.');
    PredictionModel::$cfg_which_database = 0;

    $result->joker = true;
    $queryCount = count($db->queries);
    expectPrediction($model->scorePredictionResult($project, $result) === 12
        && PredictionModel::getMemberPredictionPointsForSelectedMatch($project, $result) === 12
        && count($db->queries) === $queryCount, 'Joker scoring must bypass round overrides.');
    $result->joker = false;
    $result->matchRoundId = 0;
    foreach ([[2,1,2,1,5],[2,1,3,2,3],[2,1,4,0,1],[1,1,2,2,2],[2,1,0,1,1]] as [$home,$away,$tipHome,$tipAway,$points]) {
        $result = $model->createResultObject($home, $away, 1, $tipHome, $tipAway, false);
        expectPrediction($model->scorePredictionResult($project, $result) === $points
            && PredictionModel::getMemberPredictionPointsForSelectedMatch($project, $result) === $points,
            'Native and historical score category differs.');
    }
    $result->tipp_home = null;
    expectPrediction($model->scorePredictionResult($project, $result) === 0
        && PredictionModel::getMemberPredictionPointsForSelectedMatch($project, $result) === 0,
        'A missing prediction must not be scored as zero goals.');
    $toto = clone $project;
    $toto->mode = 1;
    $toto->points_tipp = 4;
    $result->tipp = 1;
    expectPrediction($model->scorePredictionResult($toto, $result) === 4
        && PredictionModel::getMemberPredictionPointsForSelectedMatch($toto, $result) === 4,
        'Toto outcome scoring changed.');

    $rows = [11 => ['totalPoints' => 7, 'predictionsCount' => 2, 'membernameAtoZ' => 'Ada'],
        12 => ['totalPoints' => 7, 'predictionsCount' => 5, 'membernameAtoZ' => 'Zed'],
        13 => ['totalPoints' => 3, 'predictionsCount' => 9, 'membernameAtoZ' => 'Else']];
    $config = ['sort_order_1' => 'points', 'sort_order_2' => 'count_tips_p'];
    $ranked = $model->computeMembersRanking($rows, $config);
    expectPrediction(array_keys($ranked) === [12, 11, 13] && $ranked[11]['rank'] === '-'
        && PredictionModel::computeMembersRanking($rows, $config) === $ranked
        && PredictionModel::compare($rows[12], $rows[11]) < 0, 'Ranking count, keys or equal-point labels changed.');
    $config['sort_order_2'] = 'count_tips_m';
    expectPrediction(array_keys(PredictionModel::computeMembersRanking($rows, $config)) === [11, 12, 13], 'Ascending prediction counts must be respected.');

    // A member without an associated user must never inherit all game predictions.
    $members = [(object) ['pmID' => 17, 'user_id' => 8],
        (object) ['pmID' => 18, 'user_id' => 9], (object) ['pmID' => 19, 'user_id' => 0]];
    $db->results[] = [(object) ['pmID' => 17, 'matchID' => 101],
        (object) ['pmID' => 18, 'matchID' => 101], (object) ['pmID' => 19, 'matchID' => 102]];
    $queryCount = count($db->queries);
    $grouped = $model->getPredictionResultsByMember(7, 11, 12, $members);
    $query = end($db->queries);
    expectPrediction(array_keys($grouped) === [17, 18] && count($db->queries) === $queryCount + 1
        && $query->filters === ['pm.id' => [17, 18]]
        && $query->params[':resultsProjectId'] === 7 && $query->params[':resultsRoundTo'] === 12
        && $query->params[':resultsPredictionId'] === 4, 'Batched member results escaped game/project/member scope.');
    expectPrediction($model->getPredictionResultsByMember(7, 11, 12, [$members[2]]) === []
        && count($db->queries) === $queryCount + 1, 'Missing user triggered an unfiltered query.');

    // A real native entry model must discard all three context-specific caches.
    foreach (['entryConfig' => ['old' => true], 'entryMember' => (object) ['id' => 17], 'entryProject' => (object) ['project_id' => 7]] as $property => $value) {
        (new \ReflectionProperty(PredictionentryModel::class, $property))->setValue($model, $value);
    }
    $model->setLegacyContext(9, 21, 8, 41, 1);
    foreach (['entryConfig', 'entryMember', 'entryProject'] as $property) {
        expectPrediction((new \ReflectionProperty(PredictionentryModel::class, $property))->getValue($model) === null, 'Entry reused old ' . $property . ' cache.');
    }

    $entry = new class extends PredictionentryModel {
        public array $fixtureConfig = [];
        public object $fixtureProject;
        public object $fixtureMember;
        public bool $allow = true;
        public int $fixtureRound = 11;
        public bool $gamePublished = true;
        public function getPredictionGame(): ?object {
            return $this->gamePublished ? (object) ['id' => $this->getPredictionGameId()] : null;
        }
        public function getPredictionProjects(): array { return [$this->fixtureProject]; }
        public function getEntryMember(): object { return $this->fixtureMember; }
        public function getPredictionTemplateConfig(string $template): array {
            return $template === 'predictionentry' ? $this->fixtureConfig : [];
        }
        public function canActAsEntryMember(?object $member = null): bool { return $this->allow; }
        public function isAllowedAdmin(int $memberUserId = 0): bool { return false; }
        protected function isMatchEditable(object $match, object $project, object $member, array $config): bool { return false; }
    };
    $entry->fixtureProject = (object) ['project_id' => 7, 'projectName' => 'Project <one>', 'timezone' => 'UTC'];
    $entry->fixtureMember = (object) ['id' => 17, 'pmID' => '17:member', 'user_id' => 9, 'approved' => 1];
    $entry->fixtureConfig = ['use_pred_select_rounds' => 1, 'predictionroundid' => 'invalid'];
    $entry->setLegacyContext(4, 17, 7, 11);
    $queryCount = count($db->queries);
    expectPrediction($entry->getRoundOptions() === [] && $entry->getRoundId() === 0
        && count($db->queries) === $queryCount, 'An enabled empty round selection must not expose every round.');
    $entry->fixtureConfig = ['use_pred_select_rounds' => 1, 'predictionroundid' => '11:one,12', 'show_tipp_tendence' => 1, 'show_logo_small' => 'no_logo'];
    $entry->setLegacyContext(4, 17, 7, 11);
    $db->results[] = [(object) ['id' => 11, 'alias' => 'one', 'text' => 'First']];
    $entryOptions = $entry->getRoundOptions();
    expectPrediction((array) $entryOptions[0] === ['value' => 11, 'text' => 'First']
        && end($db->queries)->filters === ['id' => [11, 12]], 'Entry selector must retain numeric options while using the shared reader.');

    // Reject a foreign project or unpublished game before reading any member's tips.
    $count = count($db->queries);
    expectPrediction($entry->getResultReceiptContext(17, 9, 8, 11) === null
        && count($db->queries) === $count, 'Receipt silently changed the requested project.');
    $entry->gamePublished = false;
    expectPrediction($entry->getResultReceiptContext(17, 9, 7, 11) === null, 'Receipt accepted unpublished game.');
    $entry->gamePublished = true;
    $db->results[] = 11;
    expectPrediction($entry->getResultReceiptContext(17, 99, 7, 11) === null, 'Receipt accepted another Joomla user.');
    $entry->allow = false;
    $db->results[] = 11;
    expectPrediction($entry->getResultReceiptContext(17, 9, 7, 11) === null, 'Receipt accepted an unauthorised actor.');
    $entry->allow = true;

    // Run the actual fixture query and tendency aggregation with explicit project bindings.
    $entry->setLegacyContext(4, 17, 7, 11);
    $fixture = (object) ['id' => 101, 'round_id' => 11, 'match_date' => '2020-01-01 12:00:00',
        'home_name' => 'Home <team>', 'away_name' => 'Away & team', 'team1_result' => 2, 'team2_result' => 1,
        'tipp_home' => 2, 'tipp_away' => 1, 'tipp' => 1, 'joker' => 0];
    $db->results = [11, 11, [$fixture], [(object) ['match_id' => 101, 'tipp' => 1, 'total' => 2]], null];
    $context = $entry->getResultReceiptContext(17, 9, 7, 11);
    expectPrediction($context !== null && $context['matches'][0]->tendency === ['total' => 2, 'home' => 2, 'draw' => 0, 'away' => 0], 'Scoped receipt rows or tendency counts changed.');
    $fixtureQuery = $db->queries[count($db->queries) - 3];
    expectPrediction($fixtureQuery->params[':entryPredictionId'] === 4 && $fixtureQuery->params[':entryUserId'] === 9
        && $fixtureQuery->params[':entryProjectId'] === 7 && $fixtureQuery->params[':entryTipProjectId'] === 7,
        'Entry query must bind the membership join and project filter independently.');
    $tendencyQuery = $db->queries[count($db->queries) - 2];
    expectPrediction($tendencyQuery->params[':tendencyPredictionId'] === 4 && $tendencyQuery->params[':tendencyProjectId'] === 7
        && $tendencyQuery->filters === ['match_id' => [101]], 'Tendency query must retain both game and project scope.');

    $receipt = new \Diddipoeler\Component\SportsManagement\Site\Service\PredictionResultReceiptService();
    $mail = $receipt->render($context['project'], $context['matches'], array_merge($context['config'], ['show_help' => 1]),
        static function (object $project, object $match): int {
            expectPrediction($match->matchRoundId === 11, 'Receipt scoring lost the round identifier.');
            return 5;
        }, static fn(int $mode): string => '<p>Help</p>');
    expectPrediction(str_contains($mail, 'Project &lt;one&gt;') && str_contains($mail, 'Home &lt;team&gt;')
        && str_contains($mail, 'Away &amp; team') && str_contains($mail, '2:1')
        && str_contains($mail, '<p>Help</p>') && str_contains($mail, 'TOTAL_POINTS_COUNT:5') && str_contains($mail, 'PERCENT_HOME_WIN:100:2'),
        'Receipt lost its results, scores or HTML escaping.');

    $schedule = \Diddipoeler\Component\SportsManagement\Site\Service\PredictionScheduleService::class;
    $instant = $schedule::parse('2030-07-01 20:15:00', 'Europe/Berlin');
    expectPrediction($instant !== null && $instant->setTimezone(new \DateTimeZone('UTC'))->format('H:i') === '18:15',
        'Prediction dates must use the configured local timezone.');
    expectPrediction($schedule::closeBefore($instant, 90)?->getTimestamp() === $instant->getTimestamp() - 90,
        'Prediction closing interval changed.');
    foreach (['tomorrow', '2029-02-29 12:00:00', '0000-00-00 00:00:00', '2030-03-31 02:30:00', [], null] as $invalidDate) {
        expectPrediction($schedule::parse($invalidDate, 'Europe/Berlin') === null, 'Malformed prediction date accepted.');
    }
    expectPrediction($schedule::parse('2030-01-01', 'bad zone')?->format('T') === 'UTC',
        'Invalid configured timezone must fall back to UTC.');
    expectPrediction(PredictionModel::isProjectStarted((object) ['start_date' => '2000-01-01', 'start_time' => '00:00:00', 'timezone' => 'UTC']),
        'Legacy prediction timing still requires an administrator application.');

    $closingModel = new PredictionresultsModel();
    $closingModel->setLegacyContext(4, 17, 7, 11);
    $closingProject = (object) ['project_id' => 7, 'start_date' => '2030-07-01', 'start_time' => '20:15:00', 'timezone' => 'Europe/Berlin'];
    $db->results[] = [
        11 => (object) ['round_id' => 11, 'rien_ne_va_plus' => 'FIRSTMATCH_OF_TIPPROUND', 'first_match_date' => '2030-07-01 20:15:00'],
        12 => (object) ['round_id' => 12, 'rien_ne_va_plus' => 'FIRSTMATCH_OF_TIPPROUND', 'first_match_date' => '0000-00-00 00:00:00'],
    ];
    $closing = (new \ReflectionMethod(PredictionresultsModel::class, 'getRoundClosingTimes'))->invoke($closingModel, $closingProject);
    $query = end($db->queries);
    expectPrediction($query->params[':bettingRulesProjectId'] === 7
        && str_contains($query->joins[0], 'm.project_id = ptr.project_id') && str_contains($query->joins[0], 'm.cancel')
        && $closing[11]->latestTimeToBet === $instant->getTimestamp() && $closing[12]->latestTimeToBet === null,
        'Native prediction deadlines mixed projects, cancellations or malformed times.');
    $visibility = new \ReflectionMethod(PredictionresultsModel::class, 'mayShowTip');
    $hiddenTip = (object) ['matchRoundId' => 12, 'match_date' => '2000-01-01 00:00:00',
        'homeResult' => null, 'awayResult' => null, 'homeDecision' => null, 'awayDecision' => null];
    expectPrediction(!$visibility->invoke($closingModel, $hiddenTip, 17, 9, $closingProject, $closing)
        && $visibility->invoke($closingModel, $hiddenTip, 17, 17, $closingProject, $closing),
        'An invalid fixed prediction deadline disclosed another member’s tip or hid the owner’s tip.');

    expectPrediction(!$db->results && !$alternate->results, 'Not all regression read fixtures were consumed.');
    echo "Joomla 5/6 prediction round portability passed.\n";
}
