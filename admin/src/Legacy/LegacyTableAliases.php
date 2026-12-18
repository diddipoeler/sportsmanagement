<?php
/**
 * Lazy compatibility aliases for native Joomla 5/6 tables.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyTableAliases
{
    private static bool $registered = false;

    /**
     * Load a native table for a directly included historical bridge.
     * The bridge supplies fixed class names; validate both before resolving paths.
     * @param string $target Native table class basename.
     * @param string $legacy Historical global class name.
     * @return void
     */
    public static function loadBridge(string $target, string $legacy): void
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Table$/D', $target)
            || (!preg_match('/^sportsmanagementTable[A-Za-z0-9]+$/iD', $legacy)
                && !($legacy === 'GCalendarTableImport' && $target === 'JsmgcalendarTable'))) {
            throw new \InvalidArgumentException('Invalid table bridge name.');
        }

        $native = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Table\\' . $target;
        if (class_exists($legacy, false)) {
            return;
        }

        if (!class_exists($native)) {
            $files = match ($target) {
                'SmextxmleditorCompatibilityTable', 'SmquotestxtCompatibilityTable' => [],
                default => [
                    dirname(__DIR__) . '/Helper/SportsManagementDatabaseResolver.php',
                    dirname(__DIR__) . '/Table/SportsManagementTable.php',
                ],
            };
            $files[] = dirname(__DIR__) . '/Table/' . $target . '.php';
            foreach ($files as $file) {
                if (is_file($file)) {
                    require_once $file;
                }
            }
        }

        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native table could not be loaded: ' . $target, 500);
        }

        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }

    /** Register only known historical table names; never resolve arbitrary paths. */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        $aliases = [];
        foreach ([
            'Agegroup',
            'Club',
            'Clubname',
            'Confidential',
            'Division',
            'Eventtype',
            'Extrafield',
            'Jlextassociation',
            'Jlextcountry',
            'Jlextfederation',
            'Jsmgcalendar',
            'Jsmgcalendarap',
            'Jsmgcalendarcomment',
            'League',
            'MatchSingle',
            'Match',
            'Matchcommentary',
            'Matchevent',
            'Matchplayer',
            'Matchreferee',
            'Matchstaff',
            'Matchstaffstatistic',
            'Matchstatistic',
            'Pictures',
            'Playground',
            'Position',
            'Positioneventtype',
            'Positionstatistic',
            'Predictionadmin',
            'Predictionentry',
            'Predictiongame',
            'Predictiongroup',
            'Predictionmember',
            'Predictionproject',
            'Predictionresult',
            'Predictionround',
            'Predictiontemplate',
            'Project',
            'Projectposition',
            'Projectreferee',
            'Projectteam',
            'Rosterposition',
            'Round',
            'Season',
            'Seasonperson',
            'Seasonteam',
            'Seasonteamperson',
            'Smquote',
            'Sportstype',
            'Statistic',
            'Team',
            'TeamTrainingData',
            'Teamplayer',
            'Teamstaff',
            'Template',
            'Trainingdata',
            'Treeto',
            'Treetomatch',
            'Treetonode',
            'Userextrafieldsvalues',
        ] as $name) {
            $aliases['sportsmanagementtable' . strtolower($name)] = $name . 'Table';
        }
        $aliases['sportsmanagementtableplayer'] = 'PersonTable';
        $aliases['sportsmanagementtablesportsmanagement'] = 'LegacySportsmanagementTable';
        $aliases['gcalendartableimport'] = 'JsmgcalendarTable';

        spl_autoload_register(static function (string $class) use ($aliases): void {
            $target = $aliases[strtolower($class)] ?? null;
            if ($target === null || class_exists($class, false)) {
                return;
            }

            $native = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Table\\' . $target;
            if (class_exists($native)) {
                class_alias($native, $class);
            }
        });
        self::$registered = true;
    }
}
