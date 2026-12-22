<?php
/**
 * Regressions for native frontend diagnostics and administrator statistic parameters.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    class ParameterType { public const INTEGER = 'integer'; }
}
namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\HTML {
    class HTMLHelper {
        public static function link(string $url, string $label): string {
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    class RouteHelper {
        public static function getSportsmanagementRoute(string $view, array $parameters): string {
            return $view . '?' . http_build_query($parameters);
        }
    }
    class SiteRouteHelper {
        public static function view(string $view, array $parameters): string {
            return 'native-' . $view . '?' . http_build_query($parameters);
        }
    }
}
namespace Joomla\CMS\Component {
    class ComponentHelper
    {
        public static bool $debug = false;

        /** Return the configuration without a legacy component bootstrap. */
        public static function getParams(string $option): object
        {
            return new class {
                /** Read the requested component parameter. */
                public function get(string $key, mixed $default = null): mixed
                {
                    return $key === 'show_debug_info' ? ComponentHelper::$debug : $default;
                }
            };
        }
    }
}
namespace Joomla\CMS {
    class Factory
    {
        /** Expose the local fixture database but no administrator application. */
        public static function getContainer(): object
        {
            return new class {
                /** Reject service lookups unrelated to the frontend database. */
                public function get(string $name): object
                {
                    if ($name !== \Joomla\Database\DatabaseInterface::class) {
                        throw new \RuntimeException('Unexpected service lookup: ' . $name);
                    }
                    return new \PresentationDatabase();
                }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    class SportsManagementDatabaseResolver
    {
        public static array $modes = [];
        /** Record the requested mode and simulate the two authorised connections. */
        public static function resolve(\Joomla\Database\DatabaseInterface $database, int $mode): \Joomla\Database\DatabaseInterface
        {
            self::$modes[] = $mode;
            return $mode === 1 ? new \PresentationDatabase('alternate') : $database;
        }
    }
    class SportsManagementSiteApplicationResolver
    {
        public static mixed $project = '37:fixture';
        public static mixed $mode = 0;
        /** Supply only the site request needed by the native presentation helper. */
        public static function resolve(): \Joomla\CMS\Application\CMSApplicationInterface
        {
            return new class implements \Joomla\CMS\Application\CMSApplicationInterface {
                public function isClient(string $client): bool { return $client === 'site'; }
                /** Return a frontend request with a selected project. */
                public function getInput(): object
                {
                    return new class {
                        /** Return the raw request default. */
                        public function get(string $key, mixed $default, string $filter): mixed
                        {
                            if ($filter !== 'raw') { throw new \RuntimeException('Expected raw request input.'); }
                            return match ($key) {
                                'p' => SportsManagementSiteApplicationResolver::$project,
                                'cfg_which_database' => SportsManagementSiteApplicationResolver::$mode,
                                default => $default,
                            };
                        }
                        /** Reject integer-filtered project or database selections. */
                        public function getInt(string $key, int $default = 0): int
                        {
                            if (in_array($key, ['p', 'cfg_which_database'], true)) {
                                throw new \RuntimeException('Presentation input was coerced.');
                            }
                            return $default;
                        }
                    };
                }
            };
        }
    }
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {}
}
namespace Joomla\Registry {
    class Registry
    {
        private array $data = [];

        /** Store supplied decoded parameter values. */
        public function loadArray(array $data): void { $this->data = $data; }

        /** Simulate the legacy registry format reader. */
        public function loadString(string $data): void { $this->data = parse_ini_string($data) ?: []; }

        /** Expose the values that the form would receive. */
        public function toArray(): array { return $this->data; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
    use Diddipoeler\Component\SportsManagement\Administrator\View\Statistic\HtmlView as StatisticView;
    use Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    // Warnings, including undefined variables and array-to-string casts, are test failures.
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    final class PresentationQuery
    {
        public string $table = '';
        public array $bindings = [];
        public array $conditions = [];

        /** Record the table selected by the native matchday title query. */
        public function __call(string $method, array $arguments): self
        {
            if ($method === 'from') {
                $this->table = explode(' ', $arguments[0], 2)[0];
            } elseif ($method === 'bind') {
                $this->bindings[$arguments[0]] = $arguments[1];
            } elseif ($method === 'where') {
                $this->conditions[] = $arguments[0];
            }
            return $this;
        }
    }

    final class PresentationDatabase implements \Joomla\Database\DatabaseInterface
    {
        public static bool $roundExists = true;
        public static array $reads = [];
        public function __construct(private string $source = 'primary') {}
        private PresentationQuery $query;

        /** Provide the fluent query recorder expected by the native helper. */
        public function createQuery(): PresentationQuery { return new PresentationQuery(); }

        /** Retain the query for the requested fixture read. */
        public function quoteName(string $name, ?string $alias = null): string {
            return $alias === null ? $name : $name . ' ' . $alias;
        }
        public function setQuery(PresentationQuery $query, int $offset = 0, int $limit = 0): void {
            $this->query = $query;
            self::$reads[] = [$query->table, $query->bindings, $this->source, $query->conditions];
        }

        /** Return a project or round and support a stale round selection. */
        public function loadObject(): ?object
        {
            $id = $this->query->bindings[':presentationId'] ?? 0;
            $project = $this->query->bindings[':presentationProject'] ?? 0;
            return match ($this->query->table) {
                '#__sportsmanagement_round' => self::$roundExists && $id === 82 && $project === 37
                    ? (object) ['id' => 82, 'alias' => 'round-82', 'name' => 'Round 82'] : null,
                '#__sportsmanagement_division' => $id === 7 && $project === 37
                    ? (object) ['id' => 7, 'alias' => 'division', 'name' => 'A & B', 'shortname' => 'AB'] : null,
                '#__sportsmanagement_project_team' => $id === 21 && $project === 37
                    ? (object) ['project_playground' => $this->source === 'alternate' ? 9 : 0, 'club_playground' => 10] : null,
                '#__sportsmanagement_playground' => in_array($id, [9, 10], true)
                    ? (object) ['id' => $id, 'alias' => 'venue-' . $id, 'name' => '<Venue ' . $id . '>', 'short_name' => 'V', 'address' => "O'Neil", 'zipcode' => '37', 'city' => 'City'] : null,
                default => $id === 37 ? (object) ['id' => 37, 'alias' => 'fixture'] : null,
            };
        }
    }

    $root = dirname(__DIR__, 2);
    require $root . '/admin/src/Helper/SportsManagementHelper.php';
    require $root . '/site/src/Service/SiteModelFactory.php';
    require $root . '/site/src/Service/MatchPresentationReader.php';
    require $root . '/site/src/Helper/HtmlPresentationHelper.php';
    require $root . '/site/src/Legacy/TeamplanHtmlFacade.php';
    require $root . '/site/src/Legacy/TeamplanPresentationFacade.php';
    require $root . '/admin/src/View/Statistic/HtmlView.php';

    if (defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO') || class_exists('sportsmanagementHelper', false)) {
        throw new RuntimeException('Fixture must run without the legacy bootstrap.');
    }

    $config = ['type_section_heading' => 1, 'show_rounds_dates' => 0];
    foreach ([false, true] as $debug) {
        ComponentHelper::$debug = $debug;
        SportsManagementHelper::$_success_text = [];
        ob_start();
        HtmlPresentationHelper::showMatchdaysTitle('Results', 82, $config);
        $rendered = ob_get_clean();
        $messages = SportsManagementHelper::$_success_text[HtmlPresentationHelper::class] ?? [];
        if ($rendered !== 'Results - Round 82'
            || count($messages) !== (int) $debug
            || ($debug && $messages[0]->text !== 'Project 37, round 82')) {
            throw new RuntimeException('Native matchday title or optional debug collection failed.');
        }
    }

    PresentationDatabase::$roundExists = false;
    ob_start();
    HtmlPresentationHelper::showMatchdaysTitle('Results', 99, $config);
    if (ob_get_clean() !== 'Results - ') {
        throw new RuntimeException('Stale round must not raise a null-property warning.');
    }

    $resolver = \Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver::class;
    $legacy = \Diddipoeler\Component\SportsManagement\Site\Legacy\TeamplanHtmlFacade::class;
    $reader = \Diddipoeler\Component\SportsManagement\Site\Service\MatchPresentationReader::class;
    foreach (['7junk', '7:bad<script>', true, [], str_repeat('9', 40)] as $invalid) {
        if ($reader::id($invalid, true) !== 0) { throw new RuntimeException('Malformed presentation key accepted.'); }
    }
    if ($reader::id('0007:', true) !== 7 || $reader::id('7:division', true) !== 7) {
        throw new RuntimeException('Valid historical division routes changed.');
    }

    $home = (object) ['id' => 1];
    $guest = (object) ['id' => 2];
    $divisionConfig = ['switch_home_guest' => 1, 'show_division_name' => 'name', 'show_division_link' => 0];
    $resolver::$mode = '0001';
    if (HtmlPresentationHelper::showDivisonRemark($home, $guest, $divisionConfig, '7:division') !== 'A &amp; B'
        || $home->id !== 1 || $guest->id !== 2 || $home->division_id !== 7 || $guest->division_id !== 7
        || end(PresentationDatabase::$reads)[2] !== 'alternate') {
        throw new RuntimeException('Division presentation lost its team identities, label or authorised database.');
    }
    $resolver::$project = '99:other';
    if (HtmlPresentationHelper::showDivisonRemark($home, $guest, $divisionConfig, 7) !== '&nbsp;'
        || $home->division_id !== 0) {
        throw new RuntimeException('Foreign project division was displayed.');
    }
    $count = count(PresentationDatabase::$reads);
    if (HtmlPresentationHelper::showDivisonRemark($home, $guest, $divisionConfig, '7junk') !== '&nbsp;'
        || count(PresentationDatabase::$reads) !== $count) {
        throw new RuntimeException('Malformed division triggered a lookup.');
    }
    $legacy::$project = (object) ['id' => 37, 'slug' => '37:fixture', 'round_slug' => '82:round-82'];
    $divisionConfig['show_division_link'] = 1;
    if (!str_contains($legacy::showDivisonRemark($home, $guest, $divisionConfig, '7:division'), 'native-ranking?')
        || $home->division_id !== 7) {
        throw new RuntimeException('Legacy team-plan facade did not preserve its explicit project.');
    }

    foreach ([['0001', 9, 'alternate'], ['1junk', 10, 'primary']] as [$raw, $venueId, $source]) {
        $resolver::$mode = $raw;
        $game = (object) ['project_id' => 37, 'project_slug' => '37:fixture', 'projectteam1_id' => 21,
            'playground_id' => 0, 'playground_slug' => '99:stale'];
        ob_start();
        $legacy::showMatchPlayground($game, ['show_playground' => 1, 'show_playground_name' => 'name']);
        $html = ob_get_clean();
        if ($game->playground_id !== $venueId
            || !str_contains($html, 'pgid=' . $venueId . '%3Avenue-' . $venueId)
            || !str_contains($html, '&lt;Venue ' . $venueId . '&gt;')
            || str_contains($html, '<Venue') || end(PresentationDatabase::$reads)[2] !== $source) {
            throw new RuntimeException('Venue fallback leaked a stale source, route or unsafe name.');
        }
    }
    $before = count(PresentationDatabase::$reads);
    $game->playground_id = '9junk';
    ob_start();
    HtmlPresentationHelper::showMatchPlayground($game, ['show_playground' => 1]);
    if (ob_get_clean() !== '' || count(PresentationDatabase::$reads) !== $before) {
        throw new RuntimeException('Invalid explicit venue triggered a fallback.');
    }

    // The second historical team-plan surface keeps explicit view context
    // and team-label formatting, but must share the authorised native reads.
    $teamplan = \Diddipoeler\Component\SportsManagement\Site\Legacy\TeamplanPresentationFacade::class;
    $teamplan::$project = (object) ['id' => 37, 'slug' => '37:fixture', 'round_slug' => '82:round-82'];
    $teamplan::$seasonId = 5;
    $teamplan::$databaseSelector = 1;
    $resolver::$mode = 0;
    $divisionConfig['show_division_link'] = 1;
    $html = $teamplan::showDivisonRemark($home, $guest, $divisionConfig, 7);
    if (!str_contains($html, 'A &amp; B') || !str_contains($html, 'cfg_which_database=1')
        || !str_contains($html, 's=5') || end(PresentationDatabase::$reads)[2] !== 'alternate') {
        throw new RuntimeException('Teamplan division ignored the authorised explicit view context.');
    }
    $teamplan::$project = (object) ['id' => 99, 'slug' => '99:other'];
    if ($teamplan::showDivisonRemark($home, $guest, $divisionConfig, 7) !== '&nbsp;') {
        throw new RuntimeException('Teamplan displayed a division from another project.');
    }
    $teamplan::$project = (object) ['id' => 37, 'slug' => '37:fixture'];
    $before = count(PresentationDatabase::$reads);
    if ($teamplan::showDivisonRemark($home, $guest, $divisionConfig, '7junk') !== '&nbsp;'
        || count(PresentationDatabase::$reads) !== $before) {
        throw new RuntimeException('Teamplan looked up a malformed division identifier.');
    }
    // Existing division labels are still rendered when no explicit division was selected.
    if (!str_contains($teamplan::showDivisonRemark($home, $guest, $divisionConfig, 0), 'A &amp; B')) {
        throw new RuntimeException('Teamplan lost preloaded division labels.');
    }
    $teamplan::$teams = [21 => (object) ['standard_playground' => 99, 'club_id' => 99]];
    foreach ([[1, 9, 'alternate'], [0, 10, 'primary']] as [$mode, $venueId, $source]) {
        $teamplan::$databaseSelector = $mode;
        $game = (object) ['project_id' => 37, 'project_slug' => '37:fixture', 'projectteam1_id' => 21,
            'playground_id' => '0', 'playground_slug' => '99:stale'];
        ob_start();
        $teamplan::showMatchPlayground($game, ['show_playground' => 1, 'show_playground_name' => 'name']);
        $html = ob_get_clean();
        if (!str_contains($html, 'pgid=' . $venueId . '%3Avenue-' . $venueId)
            || !str_contains($html, '&lt;Venue ' . $venueId . '&gt;')
            || str_contains($html, '99%3Astale') || end(PresentationDatabase::$reads)[2] !== $source) {
            throw new RuntimeException('Teamplan reused a stale venue or ignored the selected connection.');
        }
    }
    $before = count(PresentationDatabase::$reads);
    $game->playground_id = '9junk';
    ob_start();
    $teamplan::showMatchPlayground($game, ['show_playground' => 1]);
    if (ob_get_clean() !== '-' || count(PresentationDatabase::$reads) !== $before) {
        throw new RuntimeException('Teamplan queried an invalid explicit venue.');
    }

    $decode = new ReflectionMethod(StatisticView::class, 'decodeStatisticParameters');
    $saved = ['mode' => '2', 'label' => 'Example'];
    $registry = new Registry();
    $registry->loadArray($saved);
    foreach ([$saved, json_encode($saved), "mode=2\nlabel=Example", $registry] as $value) {
        $result = $decode->invoke(null, $value);
        if ($result->toArray() !== $saved || $result === $registry) {
            throw new RuntimeException('Statistic parameter format was not retained.');
        }
    }
    if ($decode->invoke(null, '')->toArray() !== []) {
        throw new RuntimeException('Empty statistic parameters must remain empty.');
    }

    echo "Native presentation, debug and statistic parameter regressions passed.\n";
}
