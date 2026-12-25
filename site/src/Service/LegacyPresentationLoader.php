<?php
/**
 * Joomla 5/6 compatibility loader for remaining global SportsManagement presentation helpers.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

/**
 * Lazy compatibility autoloader for the remaining global presentation helpers.
 *
 * This keeps legacy templates working without registering new classes through
 * Joomla's deprecated JLoader API or eagerly executing the large helper files.
 */
final class LegacyPresentationLoader
{
    private static bool $registered = false;

    /**
     * Register a lazy autoloader for legacy global presentation helper classes.
     * Maps a bounded set of historical helper names to native classes and
     * registers the SPL loader only once. The registered
     * flag is set after a successful SPL call so failures remain retryable.
     *
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        $native = [
            'jsmcountries' => [\Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper::class, 'Helper/CountriesHelper.php'],
            'sportsmanagementhelperhtml' => [\Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper::class, 'Helper/HtmlPresentationHelper.php'],
            'sportsmanagementhelperroute' => [\Diddipoeler\Component\SportsManagement\Site\Helper\RouteHelper::class, 'Helper/RouteHelper.php'],
            'jsmpredictionhelperroute' => [\Diddipoeler\Component\SportsManagement\Site\Helper\PredictionRouteCompatibilityHelper::class, 'Helper/PredictionRouteCompatibilityHelper.php'],
            'jsmranking' => [\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking::class, 'Legacy/Ranking/JSMRanking.php'],
            'jsmrankingteamclass' => [\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRankingTeamClass::class, 'Legacy/Ranking/JSMRankingTeamClass.php'],
            'imageselectsm' => [\Diddipoeler\Component\SportsManagement\Site\Helper\ImageSelectHelper::class, 'Helper/ImageSelectHelper.php'],
            'sportsmanagementmodelpagination' => [\Diddipoeler\Component\SportsManagement\Site\Helper\RoundPaginationHelper::class, 'Helper/RoundPaginationHelper.php'],
            'jsmsimplegmapgeocoder' => [\Diddipoeler\Component\SportsManagement\Site\Legacy\Geocoding\JSMsimpleGMapGeocoder::class, 'Legacy/Geocoding/JSMsimpleGMapGeocoder.php'],
        ];

        // PHP class names are case-insensitive during SPL autoloading.

        spl_autoload_register(
            static function (string $class) use ($native): void {
                $key = strtolower($class);
                if ($key === 'sportsmanagementhelper') {
                    $target = \Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper::class;
                    if (!class_exists($target)) {
                        $source = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Helper/SportsManagementHelper.php';
                        if (is_file($source)) {
                            require_once $source;
                        }
                    }
                    if (class_exists($target, false) && !class_exists($class, false)) {
                        class_alias($target, $class, false);
                    }
                    return;
                }

                if ($key === 'jsmcountries') {
                    // Preserve the initialization performed by the former country wrapper.
                    if (!class_exists(SportsManagementDatabaseResolver::class)) {
                        $source = __DIR__ . '/SportsManagementDatabaseResolver.php';
                        if (is_file($source)) {
                            require_once $source;
                        }
                    }
                    if (!class_exists(SportsManagementDatabaseResolver::class)) {
                        throw new \RuntimeException('SportsManagement database resolver could not be loaded.', 500);
                    }
                    if ((int) ini_get('max_execution_time') < 480) {
                        @set_time_limit(480);
                    }
                }

                if (isset($native[$key])) {
                    // The old ranking bridge exposed both aliases together.
                    $aliases = in_array($key, ['jsmranking', 'jsmrankingteamclass'], true)
                        ? ['jsmrankingteamclass', 'jsmranking'] : [$key];
                    foreach ($aliases as $alias) {
                        [$target, $file] = $native[$alias];
                        if (!class_exists($target)) {
                            $source = dirname(__DIR__) . '/' . $file;
                            if (is_file($source)) {
                                require_once $source;
                            }
                        }
                        if (class_exists($target, false) && !class_exists($alias, false)) {
                            class_alias($target, $alias, false);
                        }
                    }
                    return;
                }
            }
        );

        // Only mark the compatibility loader as registered after SPL accepted
        // the callback; failed registrations can then be retried safely.
        self::$registered = true;
    }
}
