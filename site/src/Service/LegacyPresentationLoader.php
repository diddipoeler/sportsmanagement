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
     * Maps a bounded set of historical helper names to native classes (or
     * retained compatibility paths where initialization is still required) and registers the SPL loader only once. The registered
     * flag is set after a successful SPL call so failures remain retryable.
     *
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        $classes = [
            'sportsmanagementHelper' => JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/helpers/sportsmanagement.php',
            'JSMCountries' => JPATH_SITE . '/components/com_sportsmanagement/helpers/countries.php',
        ];

        $native = [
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
        $classes = array_change_key_case($classes, CASE_LOWER);

        spl_autoload_register(
            static function (string $class) use ($classes, $native): void {
                $key = strtolower($class);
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

                $path = $classes[$key] ?? null;

                if ($path === null) {
                    return;
                }

                if (is_file($path)) {
                    require_once $path;
                }
            }
        );

        // Only mark the compatibility loader as registered after SPL accepted
        // the callback; failed registrations can then be retried safely.
        self::$registered = true;
    }
}
