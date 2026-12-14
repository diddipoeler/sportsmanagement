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
        'clubinfo' => 'ClubinfoModel',
        'teaminfo' => 'TeaminfoModel',
        'teamplan' => 'TeamplanModel',
        'nextmatch' => 'NextmatchModel',
        'player' => 'PlayerLegacyModel',
        'person' => 'PersonModel',
        'roster' => 'RosterModel',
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
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $name = substr($class, strlen($prefix));
            if (in_array($name, ['about', 'allclubs', 'allleagues', 'allpersons',
                'allplaygrounds', 'allprojects', 'allteams',
                'allprojectrounds', 'event', 'hitlist', 'eventsranking', 'clubplan', 'curve', 'matrix',
                'resultsranking', 'clubinfo', 'teaminfo', 'teamplan', 'nextmatch', 'person', 'roster'], true)) {
                self::load($name);
            }
        });
    }

    /** Resolve explicit site imports without depending on an old model file. */
    public static function loadReviewed(string $name): bool
    {
        if (!isset(self::MODELS[$name])) {
            return false;
        }
        self::load($name);
        return true;
    }

    public static function load(string $name): void
    {
        $target = self::MODELS[$name] ?? null;
        if ($target === null) {
            throw new \InvalidArgumentException('Unknown site model bridge.');
        }
        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Model\\' . $target;
        if (!class_exists($native)) {
            $bases = match ($name) {
                'about', 'event', 'hitlist' => ['SportsManagementModel'],
                'allclubs', 'allleagues', 'allpersons', 'allplaygrounds', 'allprojects', 'allteams' => ['SportsManagementListModel'],
                default => ['SportsManagementModel', 'SportsManagementProjectModel'],
            };
            $dependencies = match ($name) {
                'teamplan' => ['Model/TeamplanEventDataTrait.php'],
                'nextmatch' => ['Legacy/LegacyBootstrap.php'],
                'player' => ['Model/PlayerModel.php', 'Model/PlayerMatchDataModel.php',
                    'Model/PlayerStatisticsModel.php', 'Model/PlayerTimeModel.php'],
                default => [],
            };
            foreach ([
                'Service/SportsManagementDatabaseResolver.php',
                'Service/SportsManagementSiteApplicationResolver.php',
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
        $legacy = 'sportsmanagementModel' . $name;
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
