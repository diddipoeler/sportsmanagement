<?php
/**
 * Verify the native Joomla 5/6 module compatibility classes and historical aliases.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\Registry {
    final class Registry
    {
        /** Store supplied compatibility settings. */
        public function __construct(private array $settings = []) {}

        /** Return the supplied setting, or the requested default. */
        public function get(string $key, mixed $default = null): mixed
        {
            return $this->settings[$key] ?? $default;
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    // These stand-ins isolate alias loading from Joomla MVC construction.
    // The full installation and dedicated module tests exercise the real models.
    class SportsManagementModel {}
    class SportsManagementProjectModel {}
    class TeamstatsModel {}
}

namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    define('JPATH_SITE', $root);
    require_once $root . '/site/src/Service/SportsManagementDatabaseResolver.php';
    require_once $root . '/site/src/Service/SportsManagementSiteApplicationResolver.php';

    require_once $root . '/site/src/Helper/SiteRouteHelper.php';
    require_once $root . '/site/src/Service/RankingEngine.php';

    $modules = [
        'google_calendar' => ['GoogleCalendar', 'GoogleCalendarCompatibilityHelper', ['ModJSMGoogleCalendarHelper', 'ModGoogleCalendarHelper']],
        'gcalendar' => ['Gcalendar', 'GcalendarCompatibilityHelper', ['sportsmanagementModGCalendarHelper']],
        'rquotes' => ['Rquotes', 'RquotesCompatibilityHelper', ['modRquotesHelper']],
        'clubicons' => ['Clubicons', 'ClubiconsCompatibilityHelper', ['modJSMClubiconsHelper']],
        'count_rekord' => ['CountRekord', 'CountRekordCompatibilityHelper', ['modJSMStatistikRekordHelper']],
        'new_project' => ['NewProject', 'NewProjectCompatibilityHelper', ['modJSMNewProjectHelper']],
        'randomplayer' => ['RandomPlayer', 'RandomPlayerCompatibilityHelper', ['modJSMRandomplayerHelper']],
        'trainingsdata' => ['TrainingsData', 'TrainingsDataCompatibilityHelper', ['modJSMTrainingsData']],
        'teamstatistics_counter' => ['TeamStatisticsCounter', 'TeamStatisticsCounterCompatibilityHelper', ['modJSMTeamStatisticsCounter']],
        'club_birthday' => ['ClubBirthday', 'ClubBirthdayCompatibilityHelper', ['modSportsmanagementClubBirthdayHelper']],
        'eventsranking' => ['EventsRanking', 'EventsRankingCompatibilityHelper', ['modSMEventsrankingHelper']],
        'playground_ticker' => ['PlaygroundTicker', 'PlaygroundTickerCompatibilityHelper', ['modJSMPlaygroundTicker', 'modJSMPlaygroundTickerHelper', 'ModSportsmanagementPlaygroundTickerHelper']],
        'uefawertung' => ['UefaWertung', 'UefaWertungCompatibilityHelper', ['modJSMUefaWERTUNG']],
    ];

    foreach ($modules as $module => [$namespace, $class, $aliases]) {
        $base = $root . '/modules/mod_sportsmanagement_' . $module;
        $native = 'Diddipoeler\\Module\\SportsManagement' . $namespace . '\\Site\\Helper\\' . $class;
        if (($argv[1] ?? '') === 'native-first') {
            require_once $base . '/src/Helper/' . $class . '.php';
        }
        // Direct historical includes must work even before Joomla's namespace map
        // is rebuilt, and repeated includes must not redeclare any class.
        require $base . '/helper.php';
        require $base . '/helper.php';

        foreach ($aliases as $alias) {
            if (!class_exists($alias, false) || (new \ReflectionClass($alias))->getName() !== $native) {
                throw new \RuntimeException('Historical module alias does not resolve to native class: ' . $alias);
            }
        }
    }

    // Ensure the historical public method shape, including static and reference parameters.
    $publicContracts = [
        'modJSMClubiconsHelper' => ['__construct' => [false, false]],
        'modJSMStatistikRekordHelper' => ['getData' => [true, false]],
        'modJSMNewProjectHelper' => ['getData' => [true, false]],
        'modJSMRandomplayerHelper' => ['getData' => [true, true]],
        'modJSMTrainingsData' => ['getData' => [true, false]],
        'modJSMTeamStatisticsCounter' => ['getData' => [true, false]],
        'modSportsmanagementClubBirthdayHelper' => ['getData' => [true, false], 'jsm_birthday_sort' => [true, false]],
        'modSMEventsrankingHelper' => ['getData' => [true, true], 'getLogo' => [true, false], 'getTeamLink' => [true, false], 'printName' => [true, false], 'getEventIcon' => [true, false]],
        'modJSMPlaygroundTicker' => ['getData' => [true, false], 'getEstadios_Proyecto' => [true, false]],
        'modJSMUefaWERTUNG' => ['getData' => [true, false], 'getSeasonNames' => [true, false]],
    ];
    foreach ($publicContracts as $alias => $methods) {
        foreach ($methods as $method => [$static, $firstByReference]) {
            $reflection = new \ReflectionMethod($alias, $method);
            if (!$reflection->isPublic() || $reflection->isStatic() !== $static
                || ($reflection->getParameters()[0]->isPassedByReference() ?? false) !== $firstByReference) {
                throw new \RuntimeException('Historical module method signature changed: ' . $alias . '::' . $method);
            }
        }
    }

    $calendar = new \ModGoogleCalendarHelper(['api_key' => ['invalid'], 'calendar_id' => 'example']);
    if ($calendar->nextEvents(5) !== []) {
        throw new \RuntimeException('Malformed credentials reached the native Google Calendar transport.');
    }
    if (!(new \ReflectionMethod('sportsmanagementModGCalendarHelper', 'getCalendars'))->isStatic()
        || !(new \ReflectionMethod('modRquotesHelper', 'getRandomRquote'))->isStatic()) {
        throw new \RuntimeException('Historical static module API changed.');
    }

    echo "Native module compatibility aliases passed.\n";
}
