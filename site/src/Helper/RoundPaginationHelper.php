<?php
/**
 * Joomla 5/6 matchday navigation helper for results-style views.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\ResultsDataModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/**
 * Joomla 5/6 matchday navigation used by results-style views.
 */
final class RoundPaginationHelper
{
    /**
     * Resolve the active Joomla frontend application for matchday navigation.
     *
     * Uses the shared site application resolver instead of relying on the
     * legacy global application; callers use its request input to preserve
     * the currently selected project, division and menu item.
     *
     * @return CMSApplicationInterface Verified site application.
     */
    private static function siteApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    public static string $nextlink = '';
    public static string $prevlink = '';

    /**
     * Render previous, next, first, last and nearby matchday links.
     *
     * Loads ordered project rounds via the native results data model, selects
     * the current round from Joomla request input and builds SEF links while
     * retaining the database, season and division context. Clears the public
     * link cache before every call, including empty or invalid projects.
     * Rejects malformed project IDs and external database settings before
     * loading a model. Skips imported rounds with invalid positive sequence
     * codes instead of loosely casting them into visible matchday labels.
     * Rejects non-array model results and non-object round records.
     * Deduplicates corrupted round records by ID so navigation never links
     * a round back to a duplicate of itself. Parses imported current-round
     * defaults strictly rather than accepting partial numeric strings.
     *
     * @param object|null $project Project record with its ID and current round.
     * @param int|string $cfgWhichDatabase Selected SportsManagement database.
     * @param mixed $seasonId Requested season or the project's season.
     * @return string Escaped HTML navigation, or an empty string without rounds.
     */
    public static function pagenav($project, $cfgWhichDatabase = 0, $seasonId = 0): string
    {
        // Public static navigation values are shared between render calls.
        // An invalid project must never leave the previous project's links.
        self::$prevlink = '';
        self::$nextlink = '';

        $databaseSelector = self::databaseSelector($cfgWhichDatabase);

        if (!is_object($project) || self::positiveProjectId($project->id ?? null) === 0
            || $databaseSelector === null) {
            return '';
        }

        $model = self::createResultsDataModel($project, $databaseSelector);
        $rounds = $model->getRounds('ASC', true);

        if (!is_array($rounds) || !$rounds) {
            self::$prevlink = '';
            self::$nextlink = '';
            return '';
        }

        $app = self::siteApplication();
        $input = $app->getInput();
        $option = $input->getCmd('option', 'com_sportsmanagement');
        $fallbackRoundId = self::positiveProjectId($project->current_round ?? null);
        $currentRoundId = $input->getInt('r', $fallbackRoundId);
        if ($currentRoundId <= 0) {
            $currentRoundId = $fallbackRoundId;
        }

        $normalised = [];
        $seenRoundIds = [];
        foreach ($rounds as $round) {
            if (!is_object($round)) {
                continue;
            }

            $value = self::roundIdAndSlug($round->id ?? null);
            $roundCode = self::positiveProjectId($round->roundcode ?? null);

            // Ignore corrupted/duplicated legacy rows so a repeated round
            // cannot become its own next or previous navigation target.
            if ($value === null || $roundCode === 0 || isset($seenRoundIds[$value['id']])) {
                continue;
            }

            $seenRoundIds[$value['id']] = true;
            $normalised[] = (object) [
                'id' => $value['id'],
                'slug' => $value['slug'],
                'roundcode' => $roundCode,
            ];
        }

        if (!$normalised) {
            return '';
        }

        $currentIndex = 0;
        foreach ($normalised as $index => $round) {
            if ($round->id === $currentRoundId) {
                $currentIndex = $index;
                break;
            }
        }

        $current = $normalised[$currentIndex];
        $first = $normalised[0];
        $last = $normalised[array_key_last($normalised)];
        $previous = $normalised[max(0, $currentIndex - 1)];
        $next = $normalised[min(count($normalised) - 1, $currentIndex + 1)];
        $division = $input->getInt('division', 0);
        $params = self::buildBaseParams($project, $databaseSelector, self::nonNegativeSeasonId($seasonId));

        $spacer2 = '&nbsp;&nbsp;';
        $spacer4 = '&nbsp;&nbsp;&nbsp;&nbsp;';
        $anchor = '#' . $option . '_top';
        $firstLink = Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PAGINATION_START') . $spacer4;
        $previousLink = Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PREV');
        $nextLink = $spacer4 . Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NEXT');
        $lastLink = $spacer4 . Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PAGINATION_END');
        self::$prevlink = '';
        self::$nextlink = '';

        if ($current->id !== $first->id) {
            $previousUrl = self::roundUrl($params, $previous->slug, $division, $anchor);
            self::$prevlink = $previousUrl;
            $previousLink = HTMLHelper::link($previousUrl, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PREV'));

            $firstUrl = self::roundUrl($params, $first->slug, $division, $anchor);
            $firstLink = HTMLHelper::link($firstUrl, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PAGINATION_START')) . $spacer4;
        }

        if ($current->id !== $last->id) {
            $nextUrl = self::roundUrl($params, $next->slug, $division, $anchor);
            self::$nextlink = $nextUrl;
            $nextLink = $spacer4 . HTMLHelper::link($nextUrl, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NEXT'));

            $lastUrl = self::roundUrl($params, $last->slug, $division, $anchor);
            $lastLink = $spacer4 . HTMLHelper::link($lastUrl, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PAGINATION_END'));
        }

        $pageNavigation = '';
        $low = $current->roundcode - 3;
        $high = $current->roundcode + 3;

        foreach ($normalised as $round) {
            if ($round->roundcode < $low || $round->roundcode > $high) {
                continue;
            }

            $pageNumber = str_pad((string) $round->roundcode, 2, '0', STR_PAD_LEFT);
            if ($round->id === $current->id) {
                $pageNavigation .= $spacer4 . $pageNumber;
                continue;
            }

            $url = self::roundUrl($params, $round->slug, $division, $anchor);
            $pageNavigation .= $spacer4 . HTMLHelper::link($url, $pageNumber);
        }

        return '<span class="pageNav">&laquo;'
            . $spacer2 . $firstLink . $previousLink . $pageNavigation
            . $nextLink . $lastLink . $spacer2 . '&raquo;</span>';
    }

    /**
     * Build the matchday dropdown for legacy result-editing layouts.
     *
     * Retrieves round options through the native results model, preserves
     * division, sorting and current menu context in routed option URLs, and
     * selects the option matching the current request round. Invalid or
     * non-scalar imported round labels fall back to the canonical slug.
     * Non-array model results and non-object rows are ignored.
     * Repeated imported IDs are included only once in the dropdown.
     * Malformed default current-round IDs cannot select another matchday.
     * Missing or deleted current rounds select the first valid option instead
     * of constructing a broken synthetic round URL.
     * Returns no markup when the project ID or database selector is invalid,
     * or no usable
     * rounds are available.
     *
     * @param object|null $project Project containing an ID and season metadata.
     * @param int $cfgWhichDatabase Selected SportsManagement database.
     * @param int $seasonId Explicit season or zero for the project season.
     * @param string $layout Joomla results layout to include in option URLs.
     * @param array|null $roundOptions Already loaded project round options, or null to query them.
     * @param int|null $selectedRound Explicit effective round from the native view.
     * @param bool $nativeAssets Use the native change-listener asset instead of the legacy inline handler.
     * @return string Joomla select-list markup or an empty string.
     */
    public static function selectNavigation(
        $project,
        int $cfgWhichDatabase = 0,
        int $seasonId = 0,
        string $layout = 'form',
        ?array $roundOptions = null,
        ?int $selectedRound = null,
        bool $nativeAssets = false
    ): string {
        if (!is_object($project) || self::positiveProjectId($project->id ?? null) === 0
            || self::databaseSelector($cfgWhichDatabase) === null) {
            return '';
        }

        // Native views have already fetched the options from the selected database.
        $rounds = $roundOptions;
        if ($rounds === null) {
            $model = self::createResultsDataModel($project, $cfgWhichDatabase);
            $rounds = $model->getRoundOptions('ASC');
        }
        if (!is_array($rounds) || !$rounds) {
            return '';
        }

        $input = self::siteApplication()->getInput();
        $params = self::buildBaseParams($project, $cfgWhichDatabase, $seasonId);
        $params['view'] = 'results';
        $params['layout'] = $layout;
        $params['division'] = $input->getInt('division', 0);
        $params['mode'] = $input->getInt('mode', 0);
        $params['order'] = $input->getInt('order', 0);

        $currentRound = $selectedRound ?? $input->getInt(
            'r',
            self::positiveProjectId($project->current_round ?? null)
        );
        // The requested round may no longer be present after an import.
        // Prefer the first actual option over a synthetic r=0 or stale ID.
        $currentUrl = null;
        $options = [];
        $seenRoundIds = [];

        foreach ($rounds as $round) {
            if (!is_object($round)) {
                continue;
            }

            $value = self::roundIdAndSlug($round->slug ?? $round->value ?? null);
            if ($value === null || isset($seenRoundIds[$value['id']])) {
                continue;
            }

            $seenRoundIds[$value['id']] = true;
            $url = self::roundUrl($params, $value['slug'], $params['division'], '', false);
            $currentUrl ??= $url;
            $rawLabel = $round->text ?? null;
            $label = is_string($rawLabel) && $rawLabel !== ''
                && strlen($rawLabel) <= 256
                && preg_match('/[\\x00-\\x1F\\x7F]/', $rawLabel) !== 1
                ? $rawLabel
                : $value['slug'];
            $options[] = HTMLHelper::_('select.option', $url, $label);

            if ($value['id'] === $currentRound) {
                $currentUrl = $url;
            }
        }

        if ($options === []) {
            return '';
        }

        return HTMLHelper::_(
            'select.genericlist',
            $options,
            'select-round',
            $nativeAssets
                ? 'class="form-select w-auto ms-auto" data-jsm-selectround'
                : 'onchange="top.location.href=this.options[this.selectedIndex].value;"',
            'value',
            'text',
            $currentUrl
        );
    }

    /**
     * Find the selected round in the view's already loaded project-scoped rows.
     * Supports the native model's canonical ID:alias fields without a global model.
     * @param array $rounds Prepared round records for the current project.
     * @param int $roundId Effective selected round identifier.
     * @return object|null Matching round row or null for a stale selection.
     */
    public static function findRound(array $rounds, int $roundId): ?object
    {
        if ($roundId <= 0) {
            return null;
        }
        foreach ($rounds as $round) {
            if (!is_object($round)) {
                continue;
            }
            $value = self::roundIdAndSlug($round->id ?? $round->slug ?? null);
            if ($value !== null && $value['id'] === $roundId) {
                return $round;
            }
        }

        return null;
    }

    /**
     * Render an escaped results heading with optional names and dates.
     * Uses only the selected round from the native view, not a second database read.
     * @param string $title Translated section title.
     * @param int $roundId Effective selected round identifier.
     * @param object|null $round Prepared matching round data.
     * @param array $config Section heading and date display settings.
     * @return string Safely escaped heading HTML.
     */
    public static function heading(string $title, int $roundId, ?object $round, array $config): string
    {
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $output = $escape($title);
        if ($roundId <= 0) {
            return $output;
        }

        $name = $round->name ?? '';
        $label = (int) ($config['type_section_heading'] ?? 0) === 1
            && (is_string($name) || is_int($name)) && trim((string) $name) !== ''
            ? (string) $name
            : $roundId . '. ' . Text::_('COM_SPORTSMANAGEMENT_RESULTS_MATCHDAY');
        $output .= ($output !== '' ? ' - ' : '') . $escape($label);

        if ($round !== null && !empty($config['show_rounds_dates'])) {
            $dates = [];
            foreach ([$round->round_date_first ?? '', $round->round_date_last ?? ''] as $date) {
                if (!is_string($date) || $date === '' || str_starts_with($date, '0000-00-00')
                    || strtotime($date) === false) {
                    continue;
                }
                $dates[$date] = $escape((string) HTMLHelper::date(
                    $date, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_CALENDAR_DATE')
                ));
            }
            if ($dates !== []) {
                $output .= ' (' . implode(' - ', $dates) . ')';
            }
        }

        return $output;
    }

    /**
     * Read the most recently generated next-round link.
     *
     * Exposes the backward-compatible static navigation cache to legacy
     * templates without generating new database queries or URLs.
     *
     * @return string Routed next-round URL, or an empty string at the last round.
     */
    public function getnextlink(): string
    {
        return self::$nextlink;
    }

    /**
     * Read the most recently generated previous-round link.
     *
     * Provides compatibility for legacy result views using the shared
     * navigation cache populated by pagenav().
     *
     * @return string Routed previous-round URL, or an empty string at the first round.
     */
    public function getprevlink(): string
    {
        return self::$prevlink;
    }

    /**
     * Joomla round selectors can contain ID:alias values, but leading
     * numbers followed by arbitrary text must never turn into valid links.
     *
     * Rejects non-numeric or overflowing IDs, malformed aliases and
     * oversized imported selectors (more than 256 bytes) before they can
     * be added to generated matchday routes.
     *
     * @param mixed $raw Raw ID or ID:alias value from Joomla round records.
     * @return array{id:int,slug:string}|null Canonical positive ID and slug, or null.
     */
    private static function roundIdAndSlug(mixed $raw): ?array
    {
        if (!is_int($raw) && !is_string($raw)) {
            return null;
        }

        $value = (string) $raw;

        // Legacy imports may carry extremely long aliases or decimal
        // prefixes. Limit the entire selector before Unicode matching or
        // routing so corrupted rows cannot create oversized HTML links.
        if ($value === '' || strlen($value) > 256) {
            return null;
        }

        // Historical imports often have an empty alias (e.g. 7:). Route
        // these rows by their validated numeric ID instead of dropping them.
        if (!preg_match('/^([0-9]+)(?::([\pL\pN._-]*))?$/Du', $value, $matches)) {
            return null;
        }

        $digits = ltrim($matches[1], '0');
        if ($digits === '') {
            return null;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }

        return [
            'id' => $id,
            'slug' => $id . (($matches[2] ?? '') !== '' ? ':' . $matches[2] : ''),
        ];
    }

    /**
     * Parse a positive project identifier without PHP's loose integer casts.
     *
     * Accepts project IDs stored as integers or zero-padded decimal strings,
     * including older import records. Rejects arrays, objects, booleans,
     * decimal fractions, negative numbers and values exceeding PHP_INT_MAX
     * before querying rounds for a potentially different project.
     *
     * @param mixed $raw Raw project ID from an imported project record.
     * @return int Valid positive ID or zero when invalid.
     */
    private static function positiveProjectId(mixed $raw): int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : 0;
        }

        if (!is_string($raw) || $raw === '' || strlen($raw) > 128
            || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            return 0;
        }

        $digits = ltrim($raw, '0');

        if ($digits === '') {
            return 0;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Validate a non-negative SportsManagement season identifier.
     *
     * Permits the legacy zero sentinel and positive decimal IDs, including
     * zero-padded imported strings. Rejects partial numeric casts, arrays,
     * boolean values and integer overflows so malformed season metadata
     * cannot silently select an unrelated season in generated URLs.
     *
     * @param mixed $raw Explicit or project-derived season identifier.
     * @return int Verified season ID or zero for invalid/missing settings.
     */
    private static function nonNegativeSeasonId(mixed $raw): int
    {
        if (is_int($raw)) {
            return $raw >= 0 ? $raw : 0;
        }

        if (!is_string($raw) || $raw === '' || strlen($raw) > 128
            || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            return 0;
        }

        $digits = ltrim($raw, '0');
        if ($digits === '') {
            return 0;
        }

        $season = filter_var($digits, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $season === false ? 0 : $season;
    }

    /**
     * Validate the legacy SportsManagement database selection.
     *
     * Accepts the two supported database identifiers, either as integers or
     * as zero-padded decimal strings preserved by older module settings.
     * Rejects booleans, arrays, negative numbers, other values and partial
     * numeric casts so invalid input cannot silently change databases.
     *
     * @param mixed $value Database identifier from a legacy view or module.
     * @return int|null Validated Joomla (0) or external (1) selector, or null.
     */
    private static function databaseSelector(mixed $value): ?int
    {
        if ($value === 0 || $value === 1) {
            return $value;
        }

        if (!is_string($value) || $value === '' || strlen($value) > 64
            || preg_match('/^0*[01]$/D', $value) !== 1) {
            return null;
        }

        return str_ends_with($value, '1') ? 1 : 0;
    }

    /**
     * Create a native results model scoped to the requested project.
     *
     * Loads the model dependencies when Joomla's legacy class loader has
     * not registered them, then applies the selected database and project ID
     * before the caller requests round records.
     *
     * @param object $project Project record supplying the numeric ID.
     * @param int $databaseSelector SportsManagement database configuration.
     * @return ResultsDataModel Configured Joomla 5/6 results data model.
     */
    private static function createResultsDataModel($project, int $databaseSelector): ResultsDataModel
    {
        if (!class_exists(ResultsDataModel::class)) {
            require_once JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php';
            require_once JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php';
            require_once JPATH_SITE . '/components/com_sportsmanagement/src/Model/ResultsDataModel.php';
        }

        $model = new ResultsDataModel();
        $model->setDatabaseSelector($databaseSelector);
        $model->setProjectId(self::positiveProjectId($project->id ?? null));
        return $model;
    }

    /**
     * Assemble the query parameters shared by all matchday navigation links.
     *
     * Keeps the active project, season, database choice and requested view
     * while copying validated task, division-depth, prediction and menu
     * selectors from Joomla input. Validates the project slug against the
     * project ID and falls back to the canonical numeric ID for corrupt
     * imported slugs. The season is parsed strictly before it reaches
     * SEF routing, avoiding partial numeric IDs from imported records.
     *
     * @param object $project Current project record with slug and season.
     * @param int $databaseSelector Requested Joomla or external database.
     * @param int $seasonId Explicit season ID or zero to use the project season.
     * @return array<string,int|string> Query parameters for roundUrl().
     */
    private static function buildBaseParams($project, int $databaseSelector, int $seasonId): array
    {
        $input = self::siteApplication()->getInput();
        $projectId = self::positiveProjectId($project->id ?? null);
        $slug = self::roundIdAndSlug($project->slug ?? null);
        $projectSlug = $slug !== null && $slug['id'] === $projectId
            ? $slug['slug']
            : (string) $projectId;

        $params = [
            'option' => $input->getCmd('option', 'com_sportsmanagement'),
            'cfg_which_database' => $databaseSelector === 1 ? 1 : 0,
            's' => $seasonId > 0 ? $seasonId : self::nonNegativeSeasonId($project->season_id ?? 0),
            'p' => $projectSlug,
        ];

        foreach (['view', 'layout', 'controller', 'task'] as $name) {
            $value = $input->getCmd($name, '');
            if ($value !== '') {
                $params[$name] = $value;
            }
        }

        $divisionLevel = $input->getInt('divLevel', 0);
        if ($divisionLevel > 0) {
            $params['divLevel'] = $divisionLevel;
        }

        $predictionId = $input->getInt('prediction_id', 0);
        if ($predictionId > 0) {
            $params['prediction_id'] = $predictionId;
        }

        $itemId = $input->getInt('Itemid', 0);
        if ($itemId > 0) {
            $params['Itemid'] = $itemId;
        }

        return $params;
    }

    /**
     * Generate a Joomla-routed URL for a particular project matchday.
     *
     * Adds the canonical round slug and division to the preserved context,
     * supplies legacy mode and order defaults, and appends the requested
     * page anchor after Joomla's routing step.
     *
     * @param array<string,mixed> $params Existing project and display context.
     * @param string $roundSlug Validated round ID with optional alias.
     * @param int $division Selected project division.
     * @param string $anchor Optional in-page anchor such as the view top.
     * @param bool $xhtml Whether the route is used directly as HTML rather than as a select option.
     * @return string Routed matchday URL with its optional anchor.
     */
    private static function roundUrl(array $params, string $roundSlug, int $division, string $anchor, bool $xhtml = true): string
    {
        $params['r'] = $roundSlug;
        $params['division'] = $division;
        $params['mode'] = $params['mode'] ?? 0;
        $params['order'] = $params['order'] ?? 0;

        return Route::_('index.php?' . Uri::buildQuery($params), $xhtml) . $anchor;
    }
}
