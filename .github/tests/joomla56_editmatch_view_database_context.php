<?php
/**
 * Verify the native frontend edit view authorises and reads one match database.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\CMS\MVC\Factory { interface MVCFactoryServiceInterface {} }
namespace Joomla\CMS\Language {
    class Text { public static function _($message) { return $message; } }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType { public const INTEGER = 'integer'; }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementModel {
        public int $mode = -1;
        public function setDatabaseSelector(int $mode): void { $this->mode = $mode; }
    }

    class ResultsAccessModel extends SportsManagementModel {
        public bool $allow = true;
        public int $project = 0;
        public array $matches = [];
        public ?\Joomla\Database\DatabaseInterface $database = null;
        public function setProjectId(int $project): void { $this->project = $project; }
        public function useWriterDatabase(\Joomla\Database\DatabaseInterface $database): void { $this->database = $database; }
        public function canEditMatches(array $matches): bool { $this->matches = $matches; return $this->allow; }
    }

    class EditmatchModel {
        public ?\Joomla\Database\DatabaseInterface $authorised = null;
        public function __construct(public \Joomla\Database\DatabaseInterface $db) {}
        public function getSportsManagementDatabase(): \Joomla\Database\DatabaseInterface { return $this->db; }
        public function useAuthorizedDatabase(\Joomla\Database\DatabaseInterface $db): void { $this->authorised = $db; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\View {
    class SportsManagementHtmlView {
        public static \Joomla\Database\DatabaseInterface $primary;
        public \Joomla\CMS\Application\CMSApplicationInterface $app;
        public object $input;
        public int $databaseSelector = 0;
        protected static function joomlaDatabase(): \Joomla\Database\DatabaseInterface { return self::$primary; }
        public function __construct($config = []) {}
        public function display($tpl = null) {}
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\EditmatchModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\ResultsAccessModel;
    use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
    use Diddipoeler\Component\SportsManagement\Site\View\Editmatch\HtmlView;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['SiteModelFactory', 'EditmatchViewDataService', 'EditmatchEventViewDataService',
        'EditmatchLineupViewDataService', 'EditmatchStatsViewDataService'] as $name) {
        require_once $root . '/site/src/Service/' . $name . '.php';
    }
    foreach (['EditmatchEventViewTrait', 'EditmatchLineupViewTrait', 'EditmatchStatsViewTrait', 'HtmlView'] as $name) {
        require_once $root . '/site/src/View/Editmatch/' . $name . '.php';
    }

    class QueryFixture {
        public function __call($method, $arguments) { return $this; }
    }
    class DatabaseFixture implements DatabaseInterface {
        public int $queries = 0;
        public function createQuery() { return new QueryFixture(); }
        public function quoteName($name, $alias = null) { return $name . ($alias === null ? '' : ' AS ' . $alias); }
        public function setQuery($query, ...$args) { ++$this->queries; }
        public function loadObject() { return null; }
        public function loadObjectList($key = '') { return []; }
    }
    class InputFixture {
        public array $values = ['p' => '007', 'matchid' => '041', 'cfg_which_database' => '0001'];
        public function get($name, $default, $filter) { return $this->values[$name] ?? $default; }
    }
    class ApplicationFixture implements CMSApplicationInterface, MVCFactoryServiceInterface {
        public int $created = 0;
        public function __construct(public ResultsAccessModel $access) {}
        public function isClient($name) { return $name === 'site'; }
        public function bootComponent($option) { return $this; }
        public function getMVCFactory() { return $this; }
        public function createModel($name, $client, $config) { ++$this->created; return $this->access; }
    }

    function check($condition, $message): void
    {
        if (!$condition) {
            throw new \LogicException($message);
        }
    }

    $primary = new DatabaseFixture();
    $external = new DatabaseFixture();
    $other = new DatabaseFixture();
    SportsManagementHtmlView::$primary = $primary;
    $access = new ResultsAccessModel();
    $input = new InputFixture();
    $app = new ApplicationFixture($access);
    $view = new HtmlView();
    $view->app = $app;
    $view->input = $input;
    $model = new EditmatchModel($external);
    $view->model = $model;
    $authorize = new \ReflectionMethod(HtmlView::class, 'authorizeMatchContext');
    $authorize->invoke($view, $model);
    check($model->authorised === $external && $access->database === $external, 'Authorisation must bind the exact connection');
    check($access->mode === 1 && $access->project === 7 && $access->matches === [41], 'Wrong ACL project/match or database mode');
    check($view->project_id === 7 && $view->databaseSelector === 1, 'Wrong outgoing editor context');

    // Every native reader uses this same connection, not Joomla's default DB.
    $general = (new \ReflectionMethod(HtmlView::class, 'viewDataService'))->invoke($view);
    $events = (new \ReflectionMethod(HtmlView::class, 'eventViewDataService'))->invoke($view);
    $lineup = (new \ReflectionMethod(HtmlView::class, 'lineupViewDataService'))->invoke($view);
    $stats = (new \ReflectionMethod(HtmlView::class, 'statsViewDataService'))->invoke($view);
    $general->getProjectContext(7);
    $general->getMatchRelationsOptions(7);
    $general->getProjectReferees([], 7);
    $events->getMatchTeams(41);
    $events->getEventsOptions(7);
    $events->getMatchCommentary(41);
    $events->getMatchEvents(41);
    $lineup->getMatchTeams(41);
    $stats->getMatchTeams(41);
    $stats->getInputStatistics(7);
    check($external->queries === 10 && $primary->queries === 0, 'Native edit data mixed database sources');

    // Existing callers with the historical split constructors still select one database.
    $generalClass = get_class($general);
    $eventClass = get_class($events);
    (new $generalClass($primary, $external))->getMatchRelationsOptions(7);
    (new $eventClass($primary, $external, $other))->getMatchEvents(41);
    check($external->queries === 12 && $primary->queries === 0 && $other->queries === 0, 'Legacy constructor mixed data sources');

    $valid = $input->values;
    foreach (['1junk', [], true, -1, 2] as $invalid) {
        $input->values = array_replace($valid, ['cfg_which_database' => $invalid]);
        try {
            $authorize->invoke($view, $model);
            throw new \LogicException('Malformed database mode accepted');
        } catch (\RuntimeException $error) {
            check($error->getCode() === 400, 'Invalid database mode status');
        }
    }
    foreach ([true, [], '41junk', '0', '-1', PHP_INT_MAX . '0'] as $invalid) {
        $input->values = array_replace($valid, ['matchid' => $invalid]);
        try {
            $authorize->invoke($view, $model);
            throw new \LogicException('Malformed match ID accepted');
        } catch (\RuntimeException $error) {
            check($error->getCode() === 400, 'Invalid match ID status');
        }
    }
    check($app->created === 1, 'Invalid request reached ACL factory');
    $input->values = $valid;
    $fallback = new EditmatchModel($primary);
    try {
        $authorize->invoke($view, $fallback);
        throw new \LogicException('Explicit external request accepted primary fallback');
    } catch (\RuntimeException $error) {
        check($error->getCode() === 403 && $fallback->authorised === null, 'Unexpected external fallback');
    }
    $access->allow = false;
    $blocked = new EditmatchModel($external);
    try {
        $authorize->invoke($view, $blocked);
        throw new \LogicException('Unauthorised fixture accepted');
    } catch (\RuntimeException $error) {
        check($error->getCode() === 403 && $blocked->authorised === null, 'Access denied too late');
    }
    $access->allow = true;
    $input->values['cfg_which_database'] = 0;
    $authorize->invoke($view, $fallback);
    check($fallback->authorised === $primary && $view->databaseSelector === 0, 'Primary mode did not authorise');
    echo "Native editmatch view database and access context OK.\n";
}
