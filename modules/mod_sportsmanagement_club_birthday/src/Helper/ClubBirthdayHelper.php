<?php
/**
 * Native Joomla 5/6 club birthday helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementClubBirthday\Site\Helper;

\defined('_JEXEC') or die;

use DateTimeImmutable;
use DateTimeZone;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementMediaResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Registry\Registry;
use Throwable;

final class ClubBirthdayHelper
{
    /**
     * Prepare club anniversaries for the native Joomla birthday module.
     * Validates mode and season settings, resolves the chosen database,
     * loads eligible clubs and formats anniversary information for the
     * frontend layout without expanding malformed season selections.
     * Invalid database selectors are rejected before opening a connection;
     * malformed numeric display limits use conservative defaults.
     * @param Registry $params Club birthday module options.
     * @param CMSApplicationInterface $app Current Joomla site application.
     * @param DatabaseInterface $fallbackDatabase Default Joomla database.
     * @return array Module presentation data and anniversary entries.
     */
    public function getData(
        Registry $params,
        CMSApplicationInterface $app,
        DatabaseInterface $fallbackDatabase
    ): array {
        $rawMode = $params->get('mode', 'L');
        $mode = is_string($rawMode) && strtoupper($rawMode) === 'BC' ? 'BC' : 'L';

        $seasonSelection = $params->get('s', []);

        // An explicitly configured but invalid season selection must not
        // silently become an unfiltered query across all clubs.
        if (self::hasSeasonSelection($seasonSelection) && self::normaliseIds($seasonSelection) === []) {
            return ['clubs' => [], 'mode' => $mode];
        }

        $databaseSelector = self::databaseSelector($params->get('cfg_which_database', 0));

        if ($databaseSelector === null) {
            return ['clubs' => [], 'mode' => $mode];
        }

        try {
            $timezone = self::timezone($app);
            $database = SportsManagementDatabaseResolver::resolve(
                $fallbackDatabase,
                $databaseSelector
            );
            $clubs = $this->getClubs(
                self::nonNegativeOption($params->get('limit', 0)),
                self::nonNegativeOption($params->get('maxdays', 0)),
                $seasonSelection,
                $database,
                $timezone,
                self::sortOrder($params->get('sort_order', -1)),
                SportsManagementMediaResolver::forConnection($database, $fallbackDatabase),
                $database !== $fallbackDatabase
            );

            foreach ($clubs as $club) {
                $club->birthday_text = self::birthdayText($club, $params, $timezone);
            }
        } catch (Throwable $e) {
            // Optional external databases and missing Joomla tables must not
            // interrupt site rendering or reveal credentials to visitors.
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::ERROR, 'com_sportsmanagement');
            $clubs = [];
        }

        return [
            'clubs' => $clubs,
            'mode' => $mode,
        ];
    }

    /**
     * Validate the configured external database selector without coercion.
     *
     * Accepts only the supported modes zero and one, including zero-padded
     * decimal string values.
     * Invalid or overflowing selections return null instead of silently
     * selecting the default database and exposing unrelated club records.
     *
     * @param mixed $raw Raw Joomla module database parameter.
     * @return int|null Valid selector, or null for invalid configuration.
     */
    private static function databaseSelector(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw === 0 || $raw === 1 ? $raw : null;
        }

        if (!is_string($raw) || strlen($raw) > 64
            || preg_match('/^0*([01])$/D', $raw, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * Validate a nonnegative module count or days-limit setting.
     *
     * Rejects arrays, signs, non-decimal text and integer overflows; an
     * invalid parameter falls back to zero without PHP 8 conversion warnings.
     * Normalises zero-padded decimal settings before range validation so
     * legacy saved limits such as 0030 continue to mean thirty days.
     *
     * @param mixed $raw Raw Joomla limit or day-count setting.
     * @return int Nonnegative validated value, or zero by default.
     */
    private static function nonNegativeOption(mixed $raw): int
    {
        if (!is_int($raw) && (!is_string($raw) || strlen($raw) > 64
            || !preg_match('/^[0-9]+$/D', $raw))) {
            return 0;
        }

        if (is_string($raw)) {
            $digits = ltrim($raw, '0');
            $raw = $digits === '' ? '0' : $digits;
        }

        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $value === false ? 0 : $value;
    }

    /**
     * Validate the signed age sorting direction configured for club entries.
     *
     * Preserves legacy negative or nonnegative integer values while
     * replacing malformed array or text settings with descending age order.
     *
     * @param mixed $raw Raw configured age-sort direction.
     * @return int Valid sorting option, or minus one by default.
     */
    private static function sortOrder(mixed $raw): int
    {
        $value = filter_var($raw, FILTER_VALIDATE_INT);

        return $value === false ? -1 : $value;
    }

    /**
     * Order upcoming club anniversaries by date and configured age rule.
     * Uses the number of days until the next anniversary as the primary
     * sort key, with age ordering to break otherwise equivalent entries.
     * @param array<int,object> $clubs Anniversary records to sort.
     * @param int $sort Signed ordering option for club age.
     * @return array<int,object> Sorted club anniversaries.
     */
    public static function sortClubs(array $clubs, int $sort): array
    {
        $ageDirection = $sort < 0 ? -1 : 1;

        usort(
            $clubs,
            /**
             * Compare two club anniversaries by remaining days and then age.
             * @param object $a First club anniversary record.
             * @param object $b Second club anniversary record.
             * @return int Ordering result in the configured age direction.
             */
            static function (object $a, object $b) use ($ageDirection): int {
                $days = (int) ($a->days_to_birthday ?? 0) <=> (int) ($b->days_to_birthday ?? 0);

                if ($days !== 0) {
                    return $days;
                }

                return (((int) ($a->age ?? 0) <=> (int) ($b->age ?? 0)) * $ageDirection);
            }
        );

        return $clubs;
    }

    /**
     * Retrieve eligible clubs and calculate upcoming anniversaries.
     * Filters by configured seasons, computes date differences in the
     * site timezone and limits results before returning display records.
     * Skips malformed rows, invalid identifiers and future founding dates.
     * @param int $limit Maximum number of clubs to return.
     * @param int $maxDays Maximum days until the next anniversary.
     * @param mixed $seasonIds Requested season IDs.
     * @param DatabaseInterface $db Selected SportsManagement database.
     * @param DateTimeZone $timezone Joomla site timezone.
     * @param int $sortOrder Configured anniversary ordering.
     * @param string|null $pictureServer Validated media base for club pictures.
     * @param bool $external Whether the resolved database is external.
     * @return array<int,object> Club records with computed anniversary data.
     */
    private function getClubs(
        int $limit,
        int $maxDays,
        mixed $seasonIds,
        DatabaseInterface $db,
        DateTimeZone $timezone,
        int $sortOrder,
        ?string $pictureServer = null,
        bool $external = false
    ): array {
        $seasonIds = self::normaliseIds($seasonIds);
        $query = $db->createQuery()
            ->select([
                $db->quoteName('c.id'),
                $db->quoteName('c.country'),
                $db->quoteName('c.founded'),
                $db->quoteName('c.name'),
                $db->quoteName('c.alias'),
                $db->quoteName('c.founded_year'),
                $db->quoteName('c.logo_big', 'picture'),
                $db->quoteName('c.founded_timestamp'),
                $db->quoteName('pt.project_id'),
                $db->quoteName('co.alpha2', 'country_alpha2'),
                $db->quoteName('co.picture', 'country_picture'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt')
                . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'pro')
                . ' ON ' . $db->quoteName('pro.id') . ' = ' . $db->quoteName('pt.project_id')
                . ' AND ' . $db->quoteName('pro.season_id') . ' = ' . $db->quoteName('st.season_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_countries', 'co')
                . ' ON ' . $db->quoteName('co.alpha3') . ' = ' . $db->quoteName('c.country')
            )
            ->where('c.published = 1')
            ->where('t.published = 1')
            ->where('pt.published = 1')
            ->where('pro.published = 1')
            ->where($db->quoteName('c.founded') . ' <> ' . $db->quote('0000-00-00'))
            ->where($db->quoteName('c.founded_year') . ' <> ' . $db->quote('0000'))
            ->where($db->quoteName('c.founded_year') . ' <> ' . $db->quote(''))
            ->order($db->quoteName('c.name') . ' ASC');

        if ($seasonIds !== []) {
            $query->whereIn($db->quoteName('st.season_id'), $seasonIds, ParameterType::INTEGER);
        }

        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];
        $today = new DateTimeImmutable('today', $timezone);
        $componentParams = ComponentHelper::getParams('com_sportsmanagement');
        $clubs = [];

        foreach ($rows as $row) {
            if (!is_object($row) || !is_string($row->founded ?? null)
                || str_contains($row->founded, "\0")) {
                continue;
            }

            $rawId = $row->id ?? null;
            $id = is_int($rawId) || is_string($rawId)
                ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;

            if ($id === false || isset($clubs[$id])) {
                continue;
            }

            $birth = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row->founded, $timezone);

            // DateTimeImmutable normalises impossible dates instead of rejecting them.
            if (!$birth instanceof DateTimeImmutable
                || $birth->format('Y-m-d') !== (string) $row->founded
                || $birth > $today
                || (int) $birth->format('Y') <= 0) {
                continue;
            }

            $year = (int) $today->format('Y');
            $month = (int) $birth->format('m');
            $day = (int) $birth->format('d');

            // PHP normalises 29 February into March in non-leap years.
            // Find the next actual anniversary without changing its day/month.
            while (!checkdate($month, $day, $year)
                || ($birthday = $today->setDate($year, $month, $day)) < $today) {
                ++$year;
            }

            $daysToBirthday = (int) $today->diff($birthday)->format('%a');

            if ($maxDays > 0 && $daysToBirthday > $maxDays) {
                continue;
            }

            $row->date_of_birth = $birth->format('Y-m-d');
            $row->daymonth = $birth->format('m-d');
            $row->year = $birthday->format('Y');
            $row->days_to_birthday = $daysToBirthday;
            $row->age = (int) $birthday->format('Y') - (int) $birth->format('Y');
            $row->age_year = (int) $today->format('Y') - (int) $row->founded_year;
            $row->club_link = self::clubLink((int) $row->project_id, $id);
            $row->picture_url = self::pictureUrl(is_string($row->picture ?? null) ? $row->picture : '', $componentParams, $pictureServer, $external);
            $row->flag_html = self::flagHtml($row, $componentParams);
            $clubs[$id] = $row;
        }

        $clubs = self::sortClubs(array_values($clubs), $sortOrder);
        $limit = max(0, $limit);

        return $limit > 0 ? array_slice($clubs, 0, $limit) : $clubs;
    }

    /**
     * Format the message displayed for a club's next anniversary.
     * Uses today, tomorrow or days-remaining messages and applies the
     * module's language and date-format preferences.
     * @param object $club Club with computed remaining days.
     * @param Registry $params Module text and formatting options.
     * @param DateTimeZone $timezone Site date timezone.
     * @return string Display-ready anniversary label.
     */
    private static function birthdayText(object $club, Registry $params, DateTimeZone $timezone): string
    {
        $when = match ((int) $club->days_to_birthday) {
            0 => (string) $params->get('todaymessage', ''),
            1 => (string) $params->get('tomorrowmessage', ''),
            default => str_replace(
                '%DAYS_TO%',
                (string) $club->days_to_birthday,
                trim((string) $params->get('futuremessage', ''))
            ),
        };
        $text = htmlspecialchars(
            trim(Text::_((string) $params->get('birthdaytext', ''))),
            ENT_QUOTES,
            'UTF-8'
        );
        $birth = new DateTimeImmutable((string) $club->date_of_birth, $timezone);
        $next = new DateTimeImmutable((string) $club->year . '-' . (string) $club->daymonth, $timezone);

        return strtr($text, [
            '%WHEN%' => htmlspecialchars($when, ENT_QUOTES, 'UTF-8'),
            '%AGE%' => (string) $club->age,
            '%DATE%' => $next->format((string) $params->get('dayformat', 'd.m.Y')),
            '%DATE_OF_BIRTH%' => $birth->format((string) $params->get('birthdayformat', 'd.m.Y')),
            '%BR%' => '<br />',
            '%BOLD%' => '<strong>',
            '%BOLDEND%' => '</strong>',
        ]);
    }

    /**
     * Create a Joomla frontend URL for a club in a project.
     * Builds a routed club information link using the project and club
     * identifiers instead of manually concatenating template parameters.
     * @param int $projectId Context project identifier.
     * @param int $clubId Club to display.
     * @return string Joomla-routed club information URL.
     */
    private static function clubLink(int $projectId, int $clubId): string
    {
        return Route::_(SiteRouteHelper::view('clubinfo', [
            'p' => $projectId,
            'cid' => $clubId,
        ]));
    }

    /**
     * Resolve the club picture or configured fallback logo safely.
     * Validates external relative logos against the resolved media base.
     * Local logos and configured placeholders must exist beneath Joomla's root.
     * Nested malformed placeholders are ignored without PHP 8 casting
     * warnings before checking the local filesystem.
     * @param string $picture Club's configured logo or picture path.
     * @param Registry $params Module placeholder and presentation settings.
     * @param string|null $pictureServer Validated media base for club logos.
     * @param bool $external Whether the logo comes from external storage.
     * @return string Safe browser image URL or an empty string.
     */
    private static function pictureUrl(string $picture, Registry $params, ?string $pictureServer = null, bool $external = false): string
    {
        if ($external) {
            $path = self::localImagePath($picture);
            if ($pictureServer !== null && $pictureServer !== '' && $path !== ''
                && !str_ends_with($path, '/') && strpbrk($path, '%:') === false) {
                return rtrim($pictureServer, '/') . '/'
                    . implode('/', array_map('rawurlencode', explode('/', $path)));
            }

            // Only the configured local placeholder is eligible after a remote failure.
            $picture = '';
        }

        $root = realpath(JPATH_ROOT);

        if ($root === false) {
            return '';
        }

        $rawFallback = $params->get('ph_clublogo', '');
        $fallback = is_string($rawFallback) ? $rawFallback : '';

        foreach ([$picture, $fallback] as $candidate) {
            $path = self::localImagePath($candidate);

            if ($path === '') {
                continue;
            }

            // A configured image must resolve to a regular file inside Joomla's
            // document root, never to a parent path or an external symlink.
            $absolute = realpath($root . DIRECTORY_SEPARATOR . $path);

            if ($absolute !== false
                && str_starts_with($absolute, $root . DIRECTORY_SEPARATOR)
                && File::exists($absolute)
            ) {
                return Uri::root() . $path;
            }
        }

        return '';
    }

    /**
     * Validate a local club image path before using it in HTML.
     * Rejects schemes, protocol-relative paths, path traversal and
     * control characters in untrusted picture fields. Checks original
     * values before trimming, and rejects encoded traversal across
     * repeated URL decoding passes.
     * @param string $candidate Raw local media path.
     * @return string Valid relative path, or an empty string.
     */
    private static function localImagePath(string $candidate): string
    {
        if (strlen($candidate) > 4096
            || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1
            || preg_match('//u', $candidate) !== 1) {
            return '';
        }

        $candidate = trim($candidate);

        if ($candidate === ''
            || preg_match('/[\x00-\x1F\x7F]/', $candidate)
            || str_contains($candidate, '\\')
            || str_starts_with($candidate, '//')
            || preg_match('~^[a-z][a-z0-9+.-]*:~i', $candidate)
            || preg_match('~(?:^|/)\.\.(?:/|$)~', $candidate)
        ) {
            return '';
        }

        $path = ltrim($candidate, '/');
        $decoded = $path;

        // Web servers may decode path segments more often than PHP code.
        // Reject every decoded layer, including a still-encoded final layer.
        for ($depth = 0; $depth < 8; ++$depth) {
            if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded)
                || preg_match('/[\x00-\x1F\x7F]/', $decoded)
                || str_contains($decoded, '\\')
                || str_contains($decoded, '?')
                || str_contains($decoded, '#')) {
                return '';
            }

            $next = rawurldecode($decoded);

            if ($next === $decoded) {
                break;
            }

            $decoded = $next;
        }

        if (preg_match('/%[0-9a-f]{2}/i', $decoded)
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded)
            || preg_match('/[\x00-\x1F\x7F]/', $decoded)
            || str_contains($decoded, '\\')
            || str_contains($decoded, '?')
            || str_contains($decoded, '#')) {
            return '';
        }

        return $path;
    }

    /**
     * Create an escaped country flag marker for a club anniversary.
     * Normalises country codes, respects the flag display setting and
     * keeps untrusted country names safe when rendered as HTML.
     * Rejects nested ISO codes, image paths and malformed flag settings
     * instead of casting arrays or objects into PHP 8 template output.
     * @param object $row Club and country data from the database.
     * @param Registry $params Module flag presentation preferences.
     * @return string Safe country flag HTML fragment.
     */
    private static function flagHtml(object $row, Registry $params): string
    {
        $country = $row->country ?? '';
        $countryAlpha2 = $row->country_alpha2 ?? '';
        $alpha3 = is_string($country) && strlen($country) === 3
            ? strtoupper($country) : '';
        $alpha2 = is_string($countryAlpha2) && strlen($countryAlpha2) === 2
            ? strtolower($countryAlpha2) : '';
        $alpha3 = preg_match('/^[A-Z]{3}$/D', $alpha3) ? $alpha3 : '';
        $alpha2 = preg_match('/^[a-z]{2}$/D', $alpha2) ? $alpha2 : '';
        $label = htmlspecialchars($alpha3, ENT_QUOTES, 'UTF-8');
        $flagStyle = $params->get('cfg_flags_css', 0);

        if ($flagStyle === 1 || $flagStyle === '1') {
            $css = match ($alpha3) {
                'WAL' => 'gb-wls',
                'SCO' => 'gb-sct',
                'GBR' => 'gb-eng',
                default => $alpha2,
            };

            return $css !== ''
                ? '<span class="fi fi-' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8')
                    . '" title="' . $label . '"></span>'
                : '';
        }

        $rawPicture = $row->country_picture ?? $params->get('ph_flags', '');
        $path = $alpha2 !== ''
            ? 'images/com_sportsmanagement/database/flags/' . $alpha2 . '.png'
            : self::localImagePath(is_string($rawPicture) ? $rawPicture : '');

        return $path === ''
            ? ''
            : '<img src="' . htmlspecialchars(Uri::root() . $path, ENT_QUOTES, 'UTF-8')
                . '" alt="' . $label . '" />';
    }

    /**
     * Distinguish a genuinely empty legacy filter from a malformed, nonempty
     * selection. This prevents invalid input from widening a query.
     *
     * @param mixed $value Raw season-filter configuration.
     * @return bool Whether a nonempty filter has been explicitly configured.
     */
    private static function hasSeasonSelection(mixed $value): bool
    {
        foreach (is_array($value) ? $value : [$value] as $entry) {
            if (!is_string($entry) && !is_int($entry)) {
                return true;
            }

            $text = trim((string) $entry);

            if ($text !== '' && $text !== '0') {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse season identifiers from legacy module selector values.
     * Accepts numeric scalars and delimited lists, deduplicates valid
     * positive IDs and ignores malformed or overflowing inputs. Bounds the
     * number and length of incoming values to avoid huge database filters.
     * @param mixed $values Raw Joomla season selection.
     * @return array<int> Normalised positive season identifiers.
     */
    private static function normaliseIds(mixed $values): array
    {
        $values = is_array($values) ? $values : [$values];
        $ids = [];

        foreach (array_slice($values, 0, 200) as $value) {
            if ((!is_string($value) && !is_int($value))
                || (is_string($value) && strlen($value) > 4096)) {
                continue;
            }

            foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                // Accept positive IDs and Joomla's id:alias values only.
                if (!preg_match('/^(\d+)(?::[A-Za-z0-9_-]+)?$/', $part, $match)) {
                    continue;
                }

                // Reject decimal IDs exceeding PHP_INT_MAX rather than silently
                // saturating them to an unrelated database record identifier.
                $decimal = ltrim($match[1], '0');
                $id = $decimal === ''
                    ? false
                    : filter_var($decimal, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

                if ($id !== false) {
                    $ids[$id] = $id;

                    if (count($ids) >= 100) {
                        return array_values($ids);
                    }
                }
            }
        }

        return array_values($ids);
    }

    /**
     * Resolve the club-anniversary timezone from Joomla configuration.
     * Falls back to UTC if the configured timezone cannot be instantiated
     * so anniversary calculations remain available.
     * @param CMSApplicationInterface $app Joomla application with an offset.
     * @return DateTimeZone Effective module timezone.
     */
    private static function timezone(CMSApplicationInterface $app): DateTimeZone
    {
        try {
            return new DateTimeZone((string) $app->get('offset', 'UTC'));
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }
}
