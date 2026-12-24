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
    require_once $root . '/site/src/Helper/PersonNameFormatter.php';
    require_once $root . '/site/src/Helper/CountryPresentationHelper.php';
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
        'act_season' => ['ActSeason', 'ActSeasonCompatibilityHelper', ['modJSMActSeasonHelper', 'ModSportsmanagementActSeasonHelper']],
        'birthday' => ['Birthday', 'BirthdayCompatibilityHelper', ['modSportsmanagementBirthdayHelper']],
        'firstleagueoverview' => ['FirstLeagueOverview', 'FirstLeagueOverviewCompatibilityHelper', ['modjsmfirstleagueoverview']],
        'playgroundplan' => ['PlaygroundPlan', 'PlaygroundPlanCompatibilityHelper', ['modSportsmanagementPlaygroundplanHelper']],
        'projectmap' => ['ProjectMap', 'ProjectMapCompatibilityHelper', ['modJSMprojectmaphelper']],
        'ranking' => ['Ranking', 'RankingCompatibilityHelper', ['modJSMRankingHelper']],
        'sports_type_statistics' => ['SportsTypeStatistics', 'SportsTypeStatisticsCompatibilityHelper', ['modJSMSportsHelper']],
        'teamplayers' => ['TeamPlayers', 'TeamPlayersCompatibilityHelper', ['modSportsmanagementTeamPlayersHelper']],
        'teamstats_ranking' => ['TeamStatsRanking', 'TeamStatsRankingCompatibilityHelper', ['modSportsmanagementTeamStatHelper']],
    ];

    $retired = ['trainingsdata', 'uefawertung', 'teamstatistics_counter', 'new_project', 'playground_ticker', 'teamstats_ranking', 'projectmap'];
    $nativeByAlias = [];
    foreach ($modules as $module => [$namespace, $class, $aliases]) {
        $base = $root . '/modules/mod_sportsmanagement_' . $module;
        $native = 'Diddipoeler\\Module\\SportsManagement' . $namespace . '\\Site\\Helper\\' . $class;
        if (in_array($module, $retired, true)) {
            require_once $base . '/src/Helper/' . $class . '.php';
            require_once $base . '/src/Helper/' . $class . '.php';
            if ((new \ReflectionClass($native))->getName() !== $native || is_file($base . '/helper.php')) {
                throw new \RuntimeException('Native module helper retirement contract failed: ' . $module);
            }
            foreach ($aliases as $alias) {
                if (class_exists($alias, false)) {
                    throw new \RuntimeException('Retired global module alias reappeared: ' . $alias);
                }
                $nativeByAlias[$alias] = $native;
            }
            continue;
        }
        if (($argv[1] ?? '') === 'native-first') {
            require_once $base . '/src/Helper/' . $class . '.php';
            if ($module === 'birthday') {
                require_once $base . '/src/Helper/BirthdayDataCompatibilityHelper.php';
            }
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

    // Birthday has an additional historical instance facade and a global sort function.
    $birthdayNative = 'Diddipoeler\\Module\\SportsManagementBirthday\\Site\\Helper\\BirthdayDataCompatibilityHelper';
    if (!class_exists('modSportsmanagementBirthdayDataHelper', false)
        || (new \ReflectionClass('modSportsmanagementBirthdayDataHelper'))->getName() !== $birthdayNative
        || !function_exists('jsm_birthday_sort')) {
        throw new \RuntimeException('Historical Birthday facade or sort function is missing.');
    }
    if (!is_subclass_of('modJSMRankingHelper', \stdClass::class)) {
        throw new \RuntimeException('Historical Ranking helper no longer extends stdClass.');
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
        'modJSMActSeasonHelper' => ['getData' => [true, false], 'getDataFederation' => [true, false], 'getDataCcountryFederation' => [true, false]],
        'modSportsmanagementBirthdayHelper' => ['getData' => [true, false]],
        'modjsmfirstleagueoverview' => ['getData' => [true, false], 'getfederations' => [true, false]],
        'modSportsmanagementPlaygroundplanHelper' => ['getData' => [true, true], 'getTeams' => [true, false], 'getTeamLogo' => [true, false]],
        'modJSMprojectmaphelper' => ['getmain_settings' => [true, false], 'getData' => [true, false], 'createregions' => [true, false], 'createstate_specific' => [true, false]],
        'modJSMRankingHelper' => ['getData' => [true, true], 'getShrinkedDataAroundOneTeam' => [true, false], 'getCountGames' => [true, false], 'getColValue' => [true, false], 'getLogo' => [true, false], 'getTeamLink' => [true, false]],
        'modJSMSportsHelper' => ['getData' => [true, true]],
        'modSportsmanagementTeamPlayersHelper' => ['getData' => [true, true], 'getPlayerLink' => [true, false], 'getPlayerLinkAndFlag' => [true, false], 'getPlayerMinsPlayed' => [true, false]],
        'modSportsmanagementTeamStatHelper' => ['getData' => [true, true], 'getLogo' => [true, false], 'getTeamLink' => [true, false], 'getStatIcon' => [true, false]],
        'modSportsmanagementBirthdayDataHelper' => ['getData' => [false, false]],
    ];
    foreach ($publicContracts as $alias => $methods) {
        foreach ($methods as $method => [$static, $firstByReference]) {
            $reflection = new \ReflectionMethod($nativeByAlias[$alias] ?? $alias, $method);
            if (!$reflection->isPublic() || $reflection->isStatic() !== $static
                || (($reflection->getParameters()[0] ?? null)?->isPassedByReference() ?? false) !== $firstByReference) {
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

    echo "Native module compatibility contracts and remaining aliases passed.\n";
}
