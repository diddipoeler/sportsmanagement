<?php
/**
 * Shared loader for reviewed native site controller aliases.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

final class LegacySiteControllerAliases
{
    private const CONTROLLERS = [
        'allpersons' => 'AllpersonsController',
        'editmatch' => 'EditmatchController',
        'editperson' => 'EditpersonController',
        'eventsranking' => 'EventsrankingController',
        'imagehandler' => 'ImagehandlerController',
        'jlxmlexports' => 'JlxmlexportsController',
        'predictionentry' => 'PredictionentryController',
        'predictiongame' => 'PredictiongameController',
        'predictionranking' => 'PredictionrankingController',
        'predictionresults' => 'PredictionresultsController',
        'predictionuser' => 'PredictionusersController',
        'predictionusers' => 'PredictionusersController',
        'results' => 'ResultsController',
        'treetonode' => 'TreetonodeController',
        'uefawertung' => 'UefawertungController',
        'updsportsmanagement' => 'UpdsportsmanagementController',
    ];

    /**
     * Resolve reviewed controller fallbacks without an individual bridge file.
     * @param string $name Registered site controller identifier.
     * @return bool Whether a reviewed controller was loaded.
     */
    public static function loadReviewed(string $name): bool
    {
        if (!in_array($name, ['allpersons', 'eventsranking', 'jlxmlexports', 'predictionentry', 'predictionranking', 'predictionresults', 'predictionusers', 'treetonode', 'uefawertung',
                'editmatch', 'editperson', 'imagehandler', 'predictiongame', 'results', 'updsportsmanagement', 'predictionuser'], true)) {
            return false;
        }
        self::load($name);
        return true;
    }

    /**
     * Load the native controller and retain its historical global class name.
     * @param string $name Registered site controller identifier.
     * @return void
     */
    public static function load(string $name): void
    {
        $target = self::CONTROLLERS[$name] ?? null;
        if ($target === null) {
            throw new \InvalidArgumentException('Unknown site controller bridge.');
        }
        $native = 'Diddipoeler\\Component\\SportsManagement\\Site\\Controller\\' . $target;
        if (!class_exists($native)) {
            $file = dirname(__DIR__) . '/Controller/' . $target . '.php';
            if (!is_file($file)) {
                throw new \RuntimeException('SportsManagement native controller file is missing: ' . $target, 500);
            }
            require_once $file;
        }
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native controller could not be loaded: ' . $target, 500);
        }
        // Both historical predictionuser entry points expose the plural alias.
        $legacy = 'sportsmanagementController' . ($name === 'predictionuser' ? 'predictionusers' : $name);
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
