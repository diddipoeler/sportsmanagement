<?php
/**
 * Lazy compatibility aliases for reviewed native administrator MVC classes.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyAdministratorMvcAliases
{
    private static bool $registered = false;

    /**
     * Register only reviewed administrator aliases.
     * Call exclusively in the administrator client, never in the frontend.
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        $aliases = [];
        foreach ([
            'Agegroup', 'Agegroups', 'Club', 'Clubs', 'League', 'Leagues',
            'Position', 'Positions', 'Playground', 'Playgrounds',
            'Player', 'Players', 'Team', 'Teams', 'Sportstype', 'Sportstypes',
            'Season', 'Seasons', 'Division', 'Divisions', 'Eventtype', 'Eventtypes',
            'Clubname', 'Clubnames', 'Rosterposition', 'Rosterpositions',
            'Extrafield', 'Extrafields', 'Statistic', 'Statistics',
            'Round', 'Rounds', 'Predictiongame', 'Predictiongames',
            'Jlextcountry', 'Jlextcountries', 'Projectreferee', 'Projectreferees',
            'Jlextassociation', 'Jlextassociations',
            'Jlextfederation', 'Jlextfederations', 'Predictiongroup', 'Predictiongroups',
            'Predictionmember', 'Predictionmembers', 'Projectposition', 'Projectpositions',
            'Template', 'Templates', 'Smquote', 'Smquotes', 'Teamplayer', 'Teamplayers',
            'Predictionrounds', 'Predictiontemplates',
            'Smimageimport', 'Smimageimports', 'Treeto', 'Treetos', 'Treetonode',
            'Sportsmanagement', 'Sportsmanagements', 'Jsmgcalendars',
        ] as $name) {
            $aliases['sportsmanagementmodel' . strtolower($name)] = 'Model\\' . $name . 'Model';
            $aliases['sportsmanagementcontroller' . strtolower($name)] = 'Controller\\' . $name . 'Controller';
        }

        // Specialist MVC aliases verified on Joomla 5 and 6.
        foreach ([
            'Cpanel', 'Github', 'Githubinstall', 'Imagehandler', 'Installhelper',
            'Jlextdbbimport', 'Jlextdfbkeyimport', 'Jlextdfbnetplayerimport', 'Jlexthandballnet', 'Jlextlmoimports',
            'Jlextprofleagimport', 'Jlextsisimport', 'Jlxmlexports', 'Jlxmlimport', 'Joomleagueimport',
            'Joomleagueimports', 'Jsmgcalendar', 'Predictionproject', 'Predictionround', 'Predictiontemplate',
            'Smextxmleditor', 'Smextxmleditors', 'Smquotetxt', 'Transifex', 'Update',
            'Currentseason', 'Databasetool', 'Databasetools', 'Jlextindividualsport', 'Jlextindividualsportes',
            'Jsmgcalendarimport', 'Teamtrainingsdata', 'Teamtrainingsdatas', 'Treetomatch',
        ] as $name) {
            $aliases['sportsmanagementcontroller' . strtolower($name)] = 'Controller\\' . $name . 'Controller';
        }
        foreach ([
            'Cpanel', 'Github', 'Githubinstall', 'Imagehandler', 'Imagelist',
            'Installhelper', 'Jlextdbbimport', 'Jlextdfbkeyimport', 'Jlextdfbnetplayerimport', 'Jlexthandballnet',
            'Jlextlmoimports', 'Jlextprofleagimport', 'Jlextsisimport', 'Jlxmlimports', 'Smextxmleditor',
            'Smextxmleditors', 'Smquotestxt', 'Smquotetxt', 'Specialextensions', 'Updates',
            'Currentseasons', 'Databasetools', 'Jlextindividualsportes', 'Jsmgcalendarimport', 'Matchevent',
            'Matchplayer', 'Matchreferee', 'Matchstaff', 'Matchstaffstatistic', 'Matchstatistic',
            'Positioneventtype', 'Positionstatistic', 'Quickadd', 'Seasonperson', 'Seasonteam',
            'Seasonteamperson', 'Teamstaff', 'Teamstaffs', 'Trainingdata', 'Trainingsdata',
            'Treetomatch', 'Treetomatchs', 'Treetonodes',
        ] as $name) {
            $aliases['sportsmanagementmodel' . strtolower($name)] = 'Model\\' . $name . 'Model';
        }

        // Native controllers can also satisfy the last reviewed match/project aliases.
        foreach (['Match', 'Matches', 'Project', 'Projects'] as $name) {
            $aliases['sportsmanagementcontroller' . strtolower($name)] = 'Controller\\' . $name . 'Controller';
        }

        // Project-team list model retains its specialist compatibility loader.
        $aliases['sportsmanagementcontrollerprojectteam'] = 'Controller\\ProjectteamController';
        $aliases['sportsmanagementcontrollerprojectteams'] = 'Controller\\ProjectteamsController';
        $aliases['sportsmanagementmodelprojectteam'] = 'Model\\ProjectteamModel';

        // Native HTML views replace the reviewed individual legacy view entry points.
        foreach ([
            'Agegroup', 'Agegroups', 'Close', 'Club', 'Clubname', 'Clubnames',
            'Clubs', 'Cpanel', 'Currentseasons', 'Databasetool', 'Databasetools', 'Division',
            'Divisions', 'Eventtype', 'Eventtypes', 'Extensions', 'Extrafield', 'Extrafields',
            'Fieldsets', 'Footer', 'Github', 'Githubinstall', 'Imagehandler', 'Imagelist',
            'Installhelper', 'Jlextassociation', 'Jlextassociations', 'Jlextcountries', 'Jlextcountry', 'Jlextdbbimport',
            'Jlextdfbkeyimport', 'Jlextdfbnetplayerimport', 'Jlextfederation', 'Jlextfederations', 'Jlexthandballnet', 'Jlextindividualsportes',
            'Jlextlmoimports', 'Jlextprofleagimport', 'Jlextsisimport', 'Jlxmlexports', 'Jlxmlimport', 'Jlxmlimports',
            'Joomleagueimport', 'Joomleagueimports', 'Jsmgcalendar', 'Jsmgcalendarimport', 'Jsmgcalendars', 'Jsmgooglecalendar',
            'League', 'Leagues', 'Listheader', 'Matches', 'Player', 'Players',
            'Playground', 'Playgrounds', 'Position', 'Positions', 'Predictiongame', 'Predictiongames',
            'Predictiongroup', 'Predictiongroups', 'Predictionmember', 'Predictionmembers', 'Predictionproject', 'Predictionrounds',
            'Predictions', 'Predictiontemplate', 'Predictiontemplates', 'Project', 'Projectpositions', 'Projectreferee',
            'Projectreferees', 'Projects', 'Projectteam', 'Projectteams', 'Rosterposition', 'Rosterpositions',
            'Round', 'Rounds', 'Season', 'Seasons', 'Smextxmleditor', 'Smextxmleditors',
            'Smimageimports', 'Smquote', 'Smquotes', 'Smquotestxt', 'Smquotetxt', 'Specialextensions',
            'Sportsmanagement', 'Sportsmanagements', 'Sportstype', 'Sportstypes', 'Statistic', 'Statistics',
            'Team', 'Teamplayer', 'Teamplayers', 'Teams', 'Template', 'Templates',
            'Transifex', 'Treeto', 'Treetomatchs', 'Treetonode', 'Treetonodes', 'Treetos',
            'Update', 'Updates',
        ] as $name) {
            $aliases['sportsmanagementview' . strtolower($name)] = 'View\\' . $name . '\\HtmlView';
        }

        $specialModels = [
            'sportsmanagementmodelprojectteams' => 'ProjectteamsModel',
            'sportsmanagementmodelpredictionround' => 'PredictionroundModel',
            'sportsmanagementmodelpredictiontemplate' => 'PredictiontemplateModel',
            'sportsmanagementmodelpredictionproject' => 'PredictionprojectModel',
            'sportsmanagementmodeljsmgcalendar' => 'JsmgcalendarModel',
            'sportsmanagementmodeljlxmlexports' => 'JlxmlexportsModel',
            'sportsmanagementmodeljlxmlimport' => 'JlxmlimportModel',
            'sportsmanagementmodeljoomleagueimport' => 'JoomleagueimportModel',
            'sportsmanagementmodeljoomleagueimports' => 'JoomLeagueConversionEngine',
        ];
        spl_autoload_register(static function (string $class) use ($aliases, $specialModels): void {
            $special = $specialModels[strtolower($class)] ?? null;
            if ($special !== null && !class_exists($class, false)) {
                require_once __DIR__ . '/LegacyModelAliases.php';
                LegacyModelAliases::loadSpecialBridge($special, $class);
                return;
            }
            $target = $aliases[strtolower($class)] ?? null;
            if ($target === null || class_exists($class, false)) {
                return;
            }

            $native = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\' . $target;
            if (class_exists($native)) {
                class_alias($native, $class);
            }
        });
        self::$registered = true;
    }
}
