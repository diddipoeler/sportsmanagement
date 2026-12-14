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
