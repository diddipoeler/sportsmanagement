<?php
/**
 * Shared loader for reviewed native site model aliases.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

final class LegacySiteModelAliases
{
    private const MODELS = [
        'about' => 'AboutModel',
        'allclubs' => 'AllclubsModel',
        'allleagues' => 'AllleaguesModel',
        'allpersons' => 'AllpersonsModel',
        'allplaygrounds' => 'AllplaygroundsModel',
        'allprojects' => 'AllprojectsModel',
        'allteams' => 'AllteamsModel',
        'allprojectrounds' => 'AllprojectroundsModel',
        'clubs' => 'ClubsModel',
        'teams' => 'TeamsModel',
        'referees' => 'RefereesModel',
        'event' => 'EventModel',
        'playground' => 'PlaygroundModel',
        'hitlist' => 'HitlistModel',
        'eventsranking' => 'EventsrankingModel',
        'clubplan' => 'ClubplanModel',
        'curve' => 'CurveModel',
        'matrix' => 'MatrixModel',
        'resultsranking' => 'ResultsrankingModel',
        'results' => 'ResultsModel',
        'clubinfo' => 'ClubinfoModel',
        'teaminfo' => 'TeaminfoModel',
        'teamplan' => 'TeamplanModel',
        'nextmatch' => 'NextmatchModel',
        'player' => 'PlayerLegacyModel',
        'person' => 'PersonModel',
        'roster' => 'RosterModel',
        'rankingalltime' => 'RankingalltimeCalculatorModel',
        'rosteralltime' => 'RosteralltimeModel',
        'stats' => 'StatsModel',
        'statsranking' => 'StatsrankingModel',
        'statsrankingteams' => 'StatsrankingteamsModel',
        'staff' => 'StaffModel',
        'referee' => 'RefereeModel',
        'teamstats' => 'TeamstatsModel',
        'teamstree' => 'TeamstreeModel',
        'rivals' => 'RivalsModel',
        'sishandball' => 'SishandballModel',
        'tournamentbracket' => 'TournamentbracketModel',
        'jltournamenttree' => 'JltournamenttreeModel',
        'ical' => 'IcalModel',
        'jsonfeed' => 'JsonfeedModel',
        'leaguechampionoverview' => 'LeaguechampionoverviewModel',
        'prediction' => 'PredictionModel',
        'predictionentry' => 'PredictionentryModel',
        'predictionranking' => 'PredictionrankingModel',
        'predictionresults' => 'PredictionresultsModel',
        'predictionrules' => 'PredictionrulesModel',
        'predictionusers' => 'PredictionusersModel',
        'predictionuser' => 'PredictionuserModel',
        'scoresheet' => 'ScoresheetModel',
        'treetonode' => 'TreetonodeModel',
        'uefawertung' => 'UefawertungModel',
        'updsportsmanagement' => 'UpdsportsmanagementModel',
        'project' => 'ProjectLegacyModel',
        'ranking' => 'RankingLegacyModel',
        'matchreport' => 'MatchreportLegacyModel',
        'editclub' => 'EditclubModel',
        'editperson' => 'EditpersonModel',
        'editprojectteam' => 'EditprojectteamModel',
        'editteam' => 'EditteamModel',
        'imagehandler' => 'ImagehandlerModel',
        'sportsmanagement' => 'SportsmanagementLegacyModel',
    ];

    private static bool $registered = false;

    /** Register only unambiguous site aliases in the site client. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        spl_autoload_register(static function (string $class): void {
            $prefix = 'sportsmanagementmodel';
            $class = strtolower($class);
            if ($class === 'sportsmanagement\\site\\model\\jsmsportsmanagementpagination') {
                self::loadPagination();
                return;
            }
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $name = substr($class, strlen($prefix));
            if (in_array($name, ['about', 'allclubs', 'allleagues', 'allpersons',
                'allplaygrounds', 'allprojects', 'allteams',
                'allprojectrounds', 'event', 'hitlist', 'eventsranking', 'clubplan', 'curve', 'matrix',
                'resultsranking', 'clubinfo', 'teaminfo', 'teamplan', 'nextmatch', 'person', 'roster',
                'rankingalltime', 'rosteralltime', 'stats', 'statsranking', 'statsrankingteams',
                'staff', 'referee', 'teamstats', 'teamstree', 'rivals', 'sishandball',
                'tournamentbracket', 'jltournamenttree', 'ical', 'jsonfeed', 'leaguechampionoverview',
                'predictionentry', 'predictionranking', 'predictionresults', 'predictionrules',
                'predictionusers', 'predictionuser', 'scoresheet', 'uefawertung', 'updsportsmanagement',
                'clubs', 'teams', 'referees', 'playground', 'treetonode',
                'editclub', 'editperson', 'editprojectteam', 'editteam', 'imagehandler',
                'prediction', 'results'], true)) {
                self::load($name);
            }
        });
    }

    /** Resolve explicit site imports without depending on an old model file. */
    public static function loadReviewed(string $name): bool
    {
        if ($name === "pagination") {
            self::loadPagination();
            return true;
        }
        if (!isset(self::MODELS[$name])) {
            return false;
        }
        self::load($name);
        return true;
    }

    /**
     * Load the native site model and register its historical global class alias.
     * @param string $name Registered site model identifier.
     * @return void
     */
    public static function load(string $name): void
    {
        $target = self::MODELS[$name] ?? null;
        if ($target === null) {
            throw new \InvalidArgumentException('Unknown site model bridge.');
        }
        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $target;
        if (!class_exists($native)) {
            $bases = match ($name) {
                'about', 'event', 'hitlist', 'rankingalltime', 'jsonfeed' => ['SportsManagementModel'],
                'predictionentry', 'predictionranking', 'predictionresults', 'predictionuser', 'predictionusers' => ['SportsManagementModel', 'SportsManagementPredictionModel', 'SportsManagementPredictionReadModel'],
                'predictionrules' => ['SportsManagementModel', 'SportsManagementPredictionModel'],
                'prediction', 'updsportsmanagement', 'project', 'ranking', 'matchreport', 'sportsmanagement' => [],
                'sishandball' => [],
                'editclub', 'editperson', 'editprojectteam', 'editteam', 'imagehandler' => [],
                'allclubs', 'allleagues', 'allpersons', 'allplaygrounds', 'allprojects', 'allteams', 'results' => ['SportsManagementListModel'],
                default => ['SportsManagementModel', 'SportsManagementProjectModel'],
            };
            $editorTable = match ($name) {
                'editclub' => 'ClubTable',
                'editperson' => 'PersonTable',
                'editprojectteam' => 'ProjectteamTable',
                'editteam' => 'TeamTable',
                default => null,
            };
            if ($editorTable !== null) {
                foreach ([
                    'Helper/SportsManagementDatabaseResolver.php',
                    'Table/SportsManagementTable.php',
                    'Table/' . $editorTable . '.php',
                ] as $dependency) {
                    $file = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/' . $dependency;
                    if (is_file($file)) {
                        require_once $file;
                    }
                }
            }
            $dependencies = match ($name) {
                'jsonfeed' => ['Service/GoogleCalendarReadService.php'],
                'prediction', 'predictionentry', 'predictionranking', 'predictionresults', 'predictionuser', 'predictionusers', 'predictionrules' => ['Service/PredictionScoringService.php'],
                'rankingalltime' => ['Model/RankingalltimeModel.php'],
                'results' => ['Model/SportsManagementModel.php', 'Model/SportsManagementProjectModel.php',
                    'Model/ResultsDataModel.php', 'Model/ResultsAccessModel.php', 'Model/ResultsEditModel.php',
                    'Pagination/JSMSportsmanagementPagination.php'],
                'ranking' => ['Helper/RankingPresentationHelper.php'],
                'project' => ['Service/RankingColorRules.php'],
                'statsranking', 'statsrankingteams' => ['Model/SportsManagementStatsRankingModel.php'],
                'staff', 'referee' => ['Model/PersonModel.php'],
                'tournamentbracket' => ['Model/TournamentbracketResultNormalizer.php', 'Helper/CountriesHelper.php'],
                'jltournamenttree' => ['Model/TreetonodeModel.php', 'Helper/CountriesHelper.php'],
                'teamplan' => ['Model/TeamplanEventDataTrait.php'],
                'nextmatch' => ['Legacy/LegacyBootstrap.php'],
                'player' => ['Model/PlayerModel.php', 'Model/PlayerMatchDataModel.php',
                    'Model/PlayerStatisticsModel.php', 'Model/PlayerTimeModel.php'],
                default => [],
            };
            foreach ([
                ...(in_array($name, ['sishandball', 'updsportsmanagement'], true) ? [] : ['Service/SportsManagementDatabaseResolver.php']),
                'Service/SportsManagementSiteApplicationResolver.php',
                ...(in_array($name, ['player', 'person', 'teaminfo', 'project', 'ranking', 'matchreport', 'jltournamenttree', 'rankingalltime', 'playground', 'results'], true) ? ['Service/SiteModelFactory.php'] : []),
                ...array_map(static fn (string $base): string => 'Model/' . $base . '.php', $bases),
                ...$dependencies,
                'Model/' . $target . '.php',
            ] as $file) {
                $path = dirname(__DIR__) . '/' . $file;
                if (is_file($path)) {
                    require_once $path;
                }
            }
        }
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native site model could not be loaded: ' . $target, 500);
        }
        if ($name === 'project') {
            $native::initialiseLegacyConstants();
        }
        $legacy = 'sportsmanagementModel' . $name;
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }

    /** Resolve the native pagination class for historical site templates. */
    private static function loadPagination(): void
    {
        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Pagination\\JSMSportsmanagementPagination';
        if (!class_exists($native)) {
            foreach (['Service/SportsManagementSiteApplicationResolver.php', 'Pagination/JSMSportsmanagementPagination.php'] as $dependency) {
                $file = dirname(__DIR__) . '/' . $dependency;
                if (is_file($file)) {
                    require_once $file;
                }
            }
        }
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native pagination class could not be loaded.', 500);
        }
        $legacy = 'sportsmanagement\\Site\\Model\\JSMSportsmanagementPagination';
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }

}
