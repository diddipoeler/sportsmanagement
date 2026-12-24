<?php
/**
 * Verify namespaced module compatibility classes and retired global aliases.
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

    $nativeByAlias = [];
    foreach ($modules as $module => [$namespace, $class, $aliases]) {
        $base = $root . '/modules/mod_sportsmanagement_' . $module;
        $native = 'Diddipoeler\\Module\\SportsManagement' . $namespace . '\\Site\\Helper\\' . $class;
        $file = $base . '/src/Helper/' . $class . '.php';
        require_once $file;
        require_once $file;
        if ((new \ReflectionClass($native))->getName() !== $native || is_file($base . '/helper.php')) {
            throw new \RuntimeException('Native module helper retirement contract failed: ' . $module);
        }
        foreach ($aliases as $alias) {
            if (class_exists($alias, false)) {
                throw new \RuntimeException('Retired global module alias reappeared: ' . $alias);
            }
            $nativeByAlias[$alias] = $native;
        }
    }

    require_once $root . '/modules/mod_sportsmanagement_birthday/src/Helper/BirthdayDataCompatibilityHelper.php';
    require_once $root . '/modules/mod_sportsmanagement_birthday/src/Helper/BirthdayHelper.php';
    require_once $root . '/modules/mod_sportsmanagement_google_calendar/src/Helper/GoogleCalendarHelper.php';
    $birthdayNative = \Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayDataCompatibilityHelper::class;
    if ((new \ReflectionClass($birthdayNative))->getName() !== $birthdayNative
        || class_exists('modSportsmanagementBirthdayDataHelper', false)
        || function_exists('jsm_birthday_sort')) {
        throw new \RuntimeException('Birthday native data helper or global retirement contract failed.');
    }
    $nativeByAlias['modSportsmanagementBirthdayDataHelper'] = $birthdayNative;
    $rows = [['age' => 5, 'days_to_birthday' => 1], ['age' => 9, 'days_to_birthday' => 1],
        ['age' => 10, 'days_to_birthday' => 3]];
    $sorted = \Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayHelper::sortPersons($rows);
    if (array_column($sorted, 'age') !== [9, 5, 10]) {
        throw new \RuntimeException('Native Birthday sort contract changed.');
    }
    if (!is_subclass_of($nativeByAlias['modJSMRankingHelper'], \stdClass::class)) {
        throw new \RuntimeException('Native Ranking compatibility helper no longer extends stdClass.');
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

    $calendar = new \Diddipoeler\Module\SportsManagementGoogleCalendar\Site\Helper\GoogleCalendarCompatibilityHelper(['api_key' => ['invalid'], 'calendar_id' => 'example']);
    if ($calendar->nextEvents(5) !== []) {
        throw new \RuntimeException('Malformed credentials reached the native Google Calendar transport.');
    }
    if (!(new \ReflectionMethod($nativeByAlias['sportsmanagementModGCalendarHelper'], 'getCalendars'))->isStatic()
        || !(new \ReflectionMethod($nativeByAlias['modRquotesHelper'], 'getRandomRquote'))->isStatic()) {
        throw new \RuntimeException('Historical static module API changed.');
    }

    echo "Native module compatibility contracts and global alias retirement passed.\n";
}
