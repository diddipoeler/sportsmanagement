<?php
/**
 * Joomla 5/6 JEvents connector for the SportsManagement calendar module.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementCalendar\Site\Connector;

\defined('_JEXEC') or die;

use Diddipoeler\Module\SportsManagementCalendar\Site\Runtime\CalendarRuntime;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Router\Route;
use Joomla\Registry\Registry;

if (!class_exists(SportsManagementSiteApplicationResolver::class)) {
    $resolverFile = JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php';

    if (is_file($resolverFile)) {
        require_once $resolverFile;
    }
}

if (!class_exists(SportsManagementSiteApplicationResolver::class)) {
    throw new \RuntimeException('SportsManagement site application resolver could not be loaded.', 500);
}

if (!class_exists(CalendarRuntime::class)) {
    require_once dirname(__DIR__) . '/Runtime/CalendarRuntime.php';
}

final class JEventsConnector extends CalendarRuntime
{
    /**
     * Resolve the Joomla frontend application for calendar connector diagnostics.
     * Reuses the component's site application resolver, avoiding removed global Joomla application accessors.
     *
     * @return CMSApplicationInterface Active Joomla site application.
     */
    private static function siteApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    public static Registry $xparams;
    private static $jevent;

    /**
     * Load JEvents calendar entries for the month requested by the module.
     * Checks that JEvents is installed, validates the calendar's starting
     * date without accepting rollover dates, requests the relevant month
     * from JEventsDataModel and appends normalised events to the match array.
     * Invalid dates are rejected before loading the optional integration;
     * external API failures are logged privately and return no events.
     *
     * @param array $caldates Date and time boundaries selected by the calendar.
     * @param Registry $params Module settings, retained for event headings.
     * @param array $matches Shared calendar rows populated by reference.
     * @return array<int,array> JEvents records formatted for the module.
     */
    public static function getEntries(array $caldates, Registry $params, array &$matches): array
    {
        // Reject invalid boundaries before loading an optional third-party
        // extension or invoking its data model.
        $start = $caldates['start'] ?? null;

        if (!is_string($start)) {
            return [];
        }

        $start = trim($start);
        $format = match (strlen($start)) {
            10 => 'Y-m-d',
            19 => 'Y-m-d H:i:s',
            default => null,
        };

        if ($format === null) {
            return [];
        }

        $date = \DateTimeImmutable::createFromFormat('!' . $format, $start);
        $errors = \DateTimeImmutable::getLastErrors();

        if (!$date instanceof \DateTimeImmutable || $date->format($format) !== $start
            || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return [];
        }

        if (!self::checkJEvents()) {
            return [];
        }

        self::$xparams = $params;

        try {
            $data = self::$jevent->getCalendarData((int) $date->format('Y'), (int) $date->format('m'), 1);
        } catch (\Throwable $exception) {
            // Optional provider failures must not take down the host page.
            \Joomla\CMS\Log\Log::add(
                'SportsManagement JEvents calendar lookup failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::WARNING,
                'com_sportsmanagement'
            );

            return [];
        }

        return self::formatEntries(is_array($data) && isset($data['dates']) && is_array($data['dates'])
            ? $data['dates']
            : [], $matches);
    }

    /**
     * Verify that the JEvents adapter and its data-model entry point are available.
     * Lazily loads the optional JEvents PHP files, validates the external
     * model API and catches incompatible provider initialization errors.
     * Missing or broken optional integrations generate frontend warnings
     * rather than preventing the calendar module from rendering.
     *
     * @return bool Whether the JEvents model is ready for calendar data retrieval.
     */
    private static function checkJEvents(): bool
    {
        $base = JPATH_SITE . '/components/com_jevents';
        $defines = $base . '/mod.defines.php';
        $model = $base . '/libraries/datamodel.php';

        if (!is_file($defines) || !is_file($model)) {
            self::raiseError('JEvents connector disabled: required JEvents files were not found.');
            return false;
        }

        try {
            require_once $defines;
            require_once $model;

            if (!class_exists('JEventsDataModel')) {
                self::raiseError('JEvents connector disabled: JEventsDataModel is unavailable.');
                return false;
            }

            $provider = new \JEventsDataModel();

            if (!is_callable([$provider, 'getCalendarData'])) {
                self::raiseError('JEvents connector disabled: getCalendarData() is unavailable.');
                return false;
            }

            self::$jevent = $provider;

            return true;
        } catch (\Throwable $exception) {
            // An incompatible optional extension must not abort the host page.
            \Joomla\CMS\Log\Log::add(
                'SportsManagement JEvents provider initialization failed (' . get_class($exception) . ').',
                \Joomla\CMS\Log\Log::WARNING,
                'com_sportsmanagement'
            );
            self::raiseError('JEvents connector disabled: calendar provider could not be initialized.');

            return false;
        }
    }

    /**
     * Display a nonfatal calendar connector warning in the Joomla frontend.
     * Rejects unsupported Joomla clients and forwards missing-extension diagnostics through the application's notification queue.
     *
     * @param string $message Safe, user-visible warning text.
     * @return void
     */
    private static function raiseError(string $message): void
    {
        $app = self::siteApplication();

        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement Calendar JEvents connector requires the Joomla site application.', 500);
        }

        $app->enqueueMessage($message, 'warning');
    }

    /**
     * Convert JEvents day and event records into SportsManagement calendar rows.
     * Normalises titles, locations, date/time ranges and event metadata, and appends every formatted event to the shared cross-connector collection.
     *
     * Invalid day records and event entries are ignored rather than causing
     * property-access warnings when optional provider data is malformed.
     * Validate timestamps and text before formatting: third-party JEvents
     * providers may return nested or missing values that PHP 8 cannot cast.
     *
     * @param array $rows Date-grouped JEvents data returned by the provider.
     * @param array $matches Shared calendar rows extended in-place.
     * @return array<int,array> Newly formatted event records.
     */
    private static function formatEntries(array $rows, array &$matches): array
    {
        $newRows = [];

        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['events']) || !is_iterable($row['events'])) {
                continue;
            }

            foreach ($row['events'] as $event) {
                if (!is_object($event)) {
                    continue;
                }

                $cellDate = self::integerValue($row['cellDate'] ?? null);
                $start = self::integerValue($event->_dtstart ?? null);
                $end = self::integerValue($event->_dtend ?? null);

                // A missing date must not turn a provider error into a
                // seemingly real match from 1 January 1970.
                if ($cellDate === null) {
                    continue;
                }

                $formatted = [
                    'link' => self::buildLink(
                        $event,
                        self::integerValue($row['year'] ?? null) ?? 0,
                        self::integerValue($row['month'] ?? null) ?? 0
                    ),
                    'date' => date('Y-m-d', $cellDate) . ' ' . date('H:i', $start ?? $cellDate),
                    'type' => 'jevents',
                    'time' => '',
                    'headingtitle' => self::legacyText(self::$xparams->get('jevents_text', 'JEvents')),
                    'name' => '',
                    'title' => self::legacyText($event->_title ?? ''),
                    'location' => self::legacyText($event->_location ?? ''),
                    'color' => self::legacyText($event->_color_bar ?? ''),
                    'matchcode' => 0,
                    'project_id' => 0,
                ];

                if ((self::integerValue($event->_alldayevent ?? null) ?? 0) !== 1 && $start !== null) {
                    $formatted['time'] = date('H:i', $start);
                    if ($end !== null && $start !== $end
                        && (self::integerValue($event->_noendtime ?? null) ?? 0) === 0) {
                        $formatted['time'] .= '-' . date('H:i', $end);
                    }
                }

                $newRows[] = $formatted;
                $matches[] = $formatted;
            }
        }

        return $newRows;
    }

    /**
     * Safely convert a third-party event field into bounded display text.
     *
     * Arrays and objects are not valid scalar calendar metadata. Ignore them
     * rather than causing PHP 8 conversion warnings; also reject malformed
     * UTF-8 and control characters before they reach the module layout.
     *
     * @param mixed $value External JEvents text value or module heading.
     * @return string Printable UTF-8 text or empty text when unsupported.
     */
    private static function legacyText(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }

        $text = (string) $value;

        return strlen($text) <= 4096 && preg_match('//u', $text) === 1
            && preg_match('/[\\x00-\\x1F\\x7F]/', $text) !== 1
                ? $text
                : '';
    }

    /**
     * Parse a native integer or complete decimal timestamp from JEvents.
     *
     * Prevents arrays, floats, arbitrary text and integer overflow from
     * silently becoming zero timestamps or incorrect event identifiers.
     *
     * @param mixed $value JEvents day, timestamp or identifier.
     * @return int|null Parsed signed integer, or null when malformed.
     */
    private static function integerValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (!is_string($value) || strlen($value) > 24
            || preg_match('/^-?[0-9]+$/D', $value) !== 1) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }

    /**
     * Route a JEvents occurrence to its detail page.
     * Preserves occurrence, year, month and UID information and uses Joomla's routing service so the result fits the active site configuration.
     *
     * @param object $event JEvents event occurrence metadata.
     * @param int $year Event year.
     * @param int $month Event month.
     * Rejects missing/invalid event IDs and date parts rather than routing
     * an accidental event 0. URL-encodes the bounded external occurrence UID.
     *
     * @return string Joomla-routed JEvents event URL, or empty when invalid.
     */
    private static function buildLink(object $event, int $year, int $month): string
    {
        $eventId = self::integerValue($event->_eventdetail_id ?? null);
        $day = self::integerValue($event->_dup ?? 0) ?? 0;

        if ($eventId === null || $eventId <= 0
            || $year < 1 || $year > 9999 || $month < 1 || $month > 12
            || $day < 0 || $day > 31) {
            return '';
        }

        $router = JPATH_SITE . '/components/com_jevents/router.php';

        if (is_file($router)) {
            require_once $router;
        }

        $link = 'index.php?option=com_jevents&task=icalrepeat.detail&evid=' . $eventId
            . '&year=' . $year . '&month=' . $month . '&day=' . $day
            . '&uid=' . rawurlencode(self::legacyText($event->_uid ?? ''));

        return Route::_($link);
    }
}
