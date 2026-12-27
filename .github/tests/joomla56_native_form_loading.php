<?php
/**
 * Verify installed administrator and site XML forms and native custom field/rule resolution.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html/administrator');
require JPATH_BASE . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

$base = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement';
$prefix = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\';
$loader = new \Composer\Autoload\ClassLoader();
$loader->addPsr4($prefix, $base . '/src');
// The isolated bootstrap does not initialise Joomla's extension namespace map.
$loader->addPsr4('Joomla\\Component\\Contact\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_contact/src');
$loader->addPsr4('Joomla\\Component\\Categories\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_categories/src');
$loader->register(true);
$failures = [];
$site = JPATH_SITE . '/components/com_sportsmanagement';
// Exercise the menu metadata before registering historical JForm aliases.
$menuFiles = glob($site . '/tmpl/*/*.xml') ?: [];
if (count($menuFiles) < 57) {
    $failures[] = 'Native frontend menu XML files are missing.';
}
$coreTypes = ['radio', 'list', 'sql', 'text', 'textarea', 'spacer', 'calendar',
    'hidden', 'number', 'user', 'media', 'editor', 'checkbox', 'checkboxes',
    'url', 'email', 'color', 'integer', 'accesslevel', 'menuitem', 'modulelayout',
    'note', 'groupedlist', 'category', 'tag', 'language', 'componentlayout',
    'ordering', 'helpsite'];
foreach ($menuFiles as $menuFile) {
    try {
        $menu = simplexml_load_file($menuFile);
        if (!$menu || $menu->getName() !== 'metadata'
            || $menu->xpath('//*[@addfieldpath or @addrulepath]')) {
            throw new RuntimeException('Invalid native menu field path or XML.');
        }
        foreach ($menu->xpath('//fields') as $group) {
            $namespace = (string) $group['addfieldprefix'];
            if ($namespace !== '') {
                \Joomla\CMS\Form\FormHelper::addFieldPrefix($namespace);
            }

            foreach ($group->xpath('.//field') as $field) {
                $type = strtolower((string) $field['type']);
                if ($type === '' || in_array($type, $coreTypes, true)) {
                    continue;
                }

                if ($namespace !== $prefix . 'Field') {
                    throw new RuntimeException('Missing native namespace for ' . $type);
                }

                $expected = $namespace . '\\' . ucfirst($type) . 'Field';
                $resolved = \Joomla\CMS\Form\FormHelper::loadFieldClass($type);
                if (!class_exists($expected) || !$resolved
                    || !is_a($resolved, $expected, true)
                    || !is_a($expected, \Joomla\CMS\Form\FormField::class, true)) {
                    throw new RuntimeException('Unresolved native menu field ' . $type);
                }
            }
        }
        echo 'Checked native menu metadata: ' . basename(dirname($menuFile)) . '/' . basename($menuFile) . PHP_EOL;
    } catch (\Throwable $error) {
        $failures[] = $menuFile . ': ' . $error->getMessage();
    }
}
// Audit component configuration and all installed frontend defaults without aliases.
$settingsFiles = glob($site . '/settings/default/*.xml') ?: [];
if (count($settingsFiles) < 58) {
    $failures[] = 'Default frontend configuration XML files are missing.';
}
$settingsFiles[] = $base . '/config.xml';
$contactPrefix = 'Joomla\\Component\\Contact\\Administrator\\Field';
foreach ($settingsFiles as $settingsFile) {
    try {
        $settings = simplexml_load_file($settingsFile);
        if (!$settings || !in_array($settings->getName(), ['form', 'config'], true)
            || $settings->xpath('//*[@addfieldpath or @addrulepath]')) {
            throw new RuntimeException('Invalid native settings XML or legacy lookup.');
        }

        foreach ($settings->xpath('//*[@addfieldprefix]') as $node) {
            \Joomla\CMS\Form\FormHelper::addFieldPrefix((string) $node['addfieldprefix']);
        }
        foreach ($settings->xpath('//*[@addruleprefix]') as $node) {
            \Joomla\CMS\Form\FormHelper::addRulePrefix((string) $node['addruleprefix']);
        }

        foreach ($settings->xpath('//field') as $field) {
            $type = strtolower((string) $field['type']);
            if ($type === '') {
                continue;
            }

            $resolved = \Joomla\CMS\Form\FormHelper::loadFieldClass($type);
            if (!$resolved || !is_a($resolved, \Joomla\CMS\Form\FormField::class, true)) {
                throw new RuntimeException('Unresolved settings field ' . $type);
            }

            $expected = $prefix . 'Field\\' . ucfirst($type) . 'Field';
            if (is_file($base . '/src/Field/' . ucfirst($type) . 'Field.php')
                && ((string) $settings['addfieldprefix'] !== $prefix . 'Field'
                    || !is_a($resolved, $expected, true))) {
                throw new RuntimeException('Missing native settings namespace: ' . $type);
            }

            if ($type === 'modal_contact'
                && ((string) $field['addfieldprefix'] !== $contactPrefix
                    || !is_a($resolved, $contactPrefix . '\\Modal\\ContactField', true))) {
                throw new RuntimeException('Staff contact selector did not resolve natively.');
            }
        }
        echo 'Checked native settings: ' . basename($settingsFile) . PHP_EOL;
    } catch (\Throwable $error) {
        $failures[] = $settingsFile . ': ' . $error->getMessage();
    }
}
// Exercise installed module and plugin forms before historical aliases are registered.
$extensionForms = [];
// Use the declared modules, not arbitrary modules retained from older releases.
foreach ([
    'mod_sportsmanagement_quickicon' => JPATH_ADMINISTRATOR,
    'mod_sportsmanagement_rquotes' => JPATH_SITE,
    'mod_sportsmanagement_liveticker' => JPATH_SITE,
    'mod_sportsmanagement_count_rekord' => JPATH_SITE,
    'mod_sportsmanagement_ranking' => JPATH_SITE,
    'mod_sportsmanagement_birthday' => JPATH_SITE,
    'mod_sportsmanagement_club_birthday' => JPATH_SITE,
    'mod_sportsmanagement_clubicons' => JPATH_SITE,
    'mod_sportsmanagement_matches' => JPATH_SITE,
    'mod_sportsmanagement_matchesslider' => JPATH_SITE,
    'mod_sportsmanagement_eventsranking' => JPATH_SITE,
    'mod_sportsmanagement_new_project' => JPATH_SITE,
    'mod_sportsmanagement_act_season' => JPATH_SITE,
    'mod_sportsmanagement_playgroundplan' => JPATH_SITE,
    'mod_sportsmanagement_playground_ticker' => JPATH_SITE,
    'mod_sportsmanagement_randomplayer' => JPATH_SITE,
    'mod_sportsmanagement_teamplayers' => JPATH_SITE,
    'mod_sportsmanagement_teamstats_ranking' => JPATH_SITE,
    'mod_sportsmanagement_top_tipper' => JPATH_SITE,
    'mod_sportsmanagement_ajax_top_navigation_menu' => JPATH_SITE,
    'mod_sportsmanagement_navigation_menu' => JPATH_SITE,
    'mod_sportsmanagement_gcalendar' => JPATH_SITE,
    'mod_sportsmanagement_google_calendar' => JPATH_SITE,
    'mod_sportsmanagement_calendar' => JPATH_SITE,
    'mod_sportsmanagement_trainingsdata' => JPATH_SITE,
    'mod_sportsmanagement_sports_type_statistics' => JPATH_SITE,
    'mod_sportsmanagement_teamstatistics_counter' => JPATH_SITE,
    'mod_sportsmanagement_projectmap' => JPATH_SITE,
    'mod_sportsmanagement_uefawertung' => JPATH_SITE,
    'mod_sportsmanagement_firstleagueoverview' => JPATH_SITE,
] as $module => $client) {
    $extensionForms[] = $client . '/modules/' . $module . '/' . $module . '.xml';
}
foreach ([
    'content/sportsmanagement_comments', 'finder/jsm_search', 'user/jsmprofile',
    'system/jsm_bootstrap', 'system/jsm_ishupdate', 'system/jsm_siscron',
    'system/jsm_registercomp', 'extension/jsm_sportbootstrap',
] as $plugin) {
    $extensionForms[] = JPATH_ROOT . '/plugins/' . $plugin . '/' . basename($plugin) . '.xml';
}
$extensionForms[] = JPATH_ROOT . '/plugins/user/jsmprofile/profiles/profile.xml';
$extensionCoreTypes = array_merge($coreTypes, ['filelist', 'folderlist', 'accessiblemedia', 'timezone']);
foreach ($extensionForms as $file) {
    try {
        $xml = simplexml_load_file($file);
        if (!$xml || $xml->xpath('//*[@addfieldpath or @addrulepath]')) {
            throw new RuntimeException('Invalid extension XML or legacy lookup.');
        }
        foreach ($xml->xpath('//*[@addfieldprefix]') as $node) {
            \Joomla\CMS\Form\FormHelper::addFieldPrefix((string) $node['addfieldprefix']);
        }
        foreach ($xml->xpath('//config//field | /form//field') as $field) {
            $type = strtolower((string) $field['type']);
            if ($type === '') {
                continue;
            }
            $resolved = \Joomla\CMS\Form\FormHelper::loadFieldClass($type);
            if (!$resolved || !is_a($resolved, \Joomla\CMS\Form\FormField::class, true)) {
                throw new RuntimeException('Unresolved extension field: ' . $type);
            }
            if (!in_array($type, $extensionCoreTypes, true)) {
                $expected = $prefix . 'Field\\' . ucfirst($type) . 'Field';
                if (!is_a($resolved, $expected, true)) {
                    throw new RuntimeException('Extension field did not resolve natively: ' . $type);
                }
            }
        }
        echo 'Checked native extension fields: ' . $file . PHP_EOL;
    } catch (\Throwable $error) {
        $failures[] = $file . ': ' . $error->getMessage();
    }
}
// The final historical field bridges are not needed for namespaced forms.
\Joomla\CMS\Form\FormHelper::addFieldPrefix($prefix . 'Field');
foreach (['TitleField', 'ColorField', 'ImageSelectField', 'ImageselectField'] as $name) {
    $expected = $prefix . 'Field\\' . $name;
    if (!class_exists($expected) || !is_a($expected, \Joomla\CMS\Form\FormField::class, true)) {
        $failures[] = 'Missing native field: ' . $name;
    }
}
$imageClass = \Joomla\CMS\Form\FormHelper::loadFieldClass('imageselect');
if (!$imageClass || !is_a($imageClass, $prefix . 'Field\\ImageSelectField', true)) {
    $failures[] = 'Image selector did not resolve through the native administrator field prefix.';
}
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyFormAliases::register();
foreach ([
    'jformfieldcountry' => 'Field\\CountryField',
    'jformfieldsportstypelist' => 'Field\\SportstypelistField',
    'jformfieldparentdivision' => 'Field\\ParentdivisionField',
    'jformfieldextensionradiobutton' => 'Field\\ExtensionradiobuttonField',
    'jformfieldleaguelist' => 'Field\\LeaguelistField',
    'jformfieldseasonlist' => 'Field\\SeasonlistField',
    'jformfieldtemplatelist' => 'Field\\TemplatelistField',
    'jformfieldkunenacategorylist' => 'Field\\KunenaCategoryListField',
    'jformfieldextensionlist' => 'Field\\ExtensionlistField',
    'jformfieldgcalendar' => 'Field\\GcalendarField',
    'jformfieldcurrentround' => 'Field\\CurrentroundField',
    'jformfieldfavteam' => 'Field\\FavteamField',
    'jformfieldjlgcolor' => 'Field\\JlgcolorField',
    'jformfielddependsql' => 'Field\\DependsqlField',
    'jformfieldstatstypelist' => 'Field\\StatstypelistField',
    'jformfieldfederationslist' => 'Field\\FederationslistField',
    'jformfieldplaygroundlist2' => 'Field\\Playgroundlist2Field',
    'jformfieldclublist' => 'Field\\ClublistField',
    'jformfieldprojectteamlist' => 'Field\\ProjectteamlistField',
    'jformfieldfinaltablerank' => 'Field\\FinaltablerankField',
    'jformrulesuperiorzero' => 'Rule\\SuperiorzeroRule',
    'jformruletime' => 'Rule\\TimeRule',
    'jformfieldacteventtype' => 'Field\\ActeventtypeField',
    'jformfieldactseason' => 'Field\\ActseasonField',
    'jformfieldagegrouplist' => 'Field\\AgegrouplistField',
    'jformfieldassociationslist' => 'Field\\AssociationslistField',
    'jformfieldcategorylistk2' => 'Field\\Categorylistk2Field',
    'jformfieldclubs' => 'Field\\ClubsField',
    'jformfieldcoefficientyears' => 'Field\\CoefficientyearsField',
    'jformfieldcountryassociation' => 'Field\\CountryassociationField',
    'jformfieldcountrylist' => 'Field\\CountrylistField',
    'jformfieldcustomcalendar' => 'Field\\CustomcalendarField',
    'jformfielddatetimechooser' => 'Field\\DatetimechooserField',
    'jformfieldeventtypelist' => 'Field\\EventtypelistField',
    'jformfieldextensionauthor' => 'Field\\ExtensionauthorField',
    'jformfieldextensionlink' => 'Field\\ExtensionlinkField',
    'jformfieldextensionmessage' => 'Field\\ExtensionmessageField',
    'jformfieldextensionsubtitle' => 'Field\\ExtensionsubtitleField',
    'jformfieldextensiontranslators' => 'Field\\ExtensiontranslatorsField',
    'jformfieldextensionversion' => 'Field\\ExtensionversionField',
    'jformfieldgeocomplete' => 'Field\\GeocompleteField',
    'jformfieldgoogleapikey' => 'Field\\GoogleapikeyField',
    'jformfieldgooglecolorchooser' => 'Field\\GooglecolorchooserField',
    'jformfieldgoogletimezones' => 'Field\\GoogletimezonesField',
    'jformfieldjlmenuitems' => 'Field\\JlmenuitemsField',
    'jformfieldjsmcolorsranking' => 'Field\\JsmcolorsrankingField',
    'jformfieldjsmlink' => 'Field\\JsmlinkField',
    'jformfieldjsmmenuitems' => 'Field\\JsmmenuitemsField',
    'jformfieldjsmmessage' => 'Field\\JsmmessageField',
    'jformfieldjsmsubtitle' => 'Field\\JsmsubtitleField',
    'jformfieldjsmtitle' => 'Field\\JsmtitleField',
    'jformfieldlanguagecharacter' => 'Field\\LanguagecharacterField',
    'jformfieldleaguelevel' => 'Field\\LeaguelevelField',
    'jformfieldmatchdaylist' => 'Field\\MatchdaylistField',
    'jformfieldnameformat' => 'Field\\NameformatField',
    'jformfieldpagetitleformat' => 'Field\\PagetitleformatField',
    'jformfieldpersonagegroup' => 'Field\\PersonagegroupField',
    'jformfieldpersonlist' => 'Field\\PersonlistField',
    'jformfieldplaygroundlist' => 'Field\\PlaygroundlistField',
    'jformfieldplaygrounds' => 'Field\\PlaygroundsField',
    'jformfieldpositionlist' => 'Field\\PositionlistField',
    'jformfieldpredictiongame' => 'Field\\PredictiongameField',
    'jformfieldpredictiongames' => 'Field\\PredictiongamesField',
    'jformfieldprojectdivisionlist' => 'Field\\ProjectdivisionField',
    'jformfieldprojectlist' => 'Field\\ProjectlistField',
    'jformfieldprojectpositionlist' => 'Field\\ProjectpositionlistField',
    'jformfieldprojectpositionreferee' => 'Field\\ProjectpositionrefereeField',
    'jformfieldprojectrounds' => 'Field\\ProjectroundsField',
    'jformfieldprojects' => 'Field\\ProjectsField',
    'jformfieldseasoncheckbox' => 'Field\\SeasoncheckboxField',
    'jformfieldseasonteamperson' => 'Field\\SeasonteampersonField',
    'jformfieldserialnumber' => 'Field\\SerialnumberField',
    'jformfieldsortorder' => 'Field\\SortorderField',
    'jformfieldsportsmanagement' => 'Field\\SportsmanagementField',
    'jformfieldsywonlinehelp' => 'Field\\SywonlinehelpField',
    'jformfieldteamlist' => 'Field\\TeamlistField',
    'jformfieldteams' => 'Field\\TeamsField',
    'jformfieldtextarea2' => 'Field\\Textarea2Field',
    'jformfielduserfields' => 'Field\\UserfieldsField',
    'jformfielduserlist' => 'Field\\UserlistField',
    'jformrulegreeting' => 'Rule\\GreetingRule',
    'jformfieldagegroups' => 'Field\\AgegroupsField',
    'jformfieldavatarfromcomponent' => 'Field\\AvatarfromcomponentField',
    'jformfieldclub' => 'Field\\ClubField',
    'jformfieldcolorpicker' => 'Field\\ColorpickerField',
    'jformfieldevent' => 'Field\\EventField',
    'jformfieldevents' => 'Field\\EventsField',
    'jformfieldjlsql' => 'Field\\DependsqlField',
    'jformfieldmultidependsql' => 'Field\\MultidependsqlField',
    'jformfieldmultilist' => 'Field\\MultilistField',
    'jformfieldpredictionmatchid' => 'Field\\PredictionmatchidField',
    'jformfieldpredictionproteamid' => 'Field\\PredictionproteamidField',
    'jformfieldpredictionroundid' => 'Field\\PredictionroundidField',
    'jformfieldproject' => 'Field\\ProjectField',
    'jformfieldrankingcolumns' => 'Field\\RankingcolumnsField',
    'jformfieldrounds' => 'Field\\RoundsField',
    'jformfieldteam' => 'Field\\TeamField',
    'jformfieldteamnameformat' => 'Field\\TeamnameformatField',
] as $alias => $target) {
    if (!class_exists($alias) || !is_a($alias, $prefix . $target, true)) {
        $failures[] = 'Invalid legacy form alias: ' . $alias;
    }
}

$forms = [];
foreach (['project', 'player', 'round', 'eventtype', 'extrafield', 'agegroup', 'club',
          'division', 'jlextcountry', 'jsmgcalendar', 'league', 'playground', 'position',
          'predictionproject', 'predictionround', 'predictiontemplate', 'projectteam',
          'rosterposition', 'season', 'sportstype', 'statistic', 'team',
          'clubname', 'jlextassociation', 'jlextfederation', 'predictiongroup',
          'predictionmember', 'projectposition', 'projectreferee'] as $name) {
    $forms['admin/' . $name] = $base . '/forms/' . $name . '.xml';
}
foreach ([
    'filter_clubs',
    'filter_divisions',
    'filter_players',
    'filter_predictiongames',
    'filter_predictiongroups',
    'filter_predictionmembers',
    'filter_projectreferees',
    'filter_projects',
    'filter_projectteams',
    'filter_rounds',
    'filter_smquotes',
    'filter_teamplayers',
    'match',
    'player_original',
    'player_request',
    'smquote',
    'teamplayer',
    'teamstaff',
    'template',
    'treeto',
    'treetonode',
] as $name) {
    $forms['admin/' . $name] = $base . '/forms/' . $name . '.xml';
}
// The final revised native administrator forms must load even when the legacy
// counterparts are omitted from the reduced installer.
foreach ([
    'clublogohistory',
    'filter_agegroups',
    'filter_clubnames',
    'filter_eventtypes',
    'filter_extrafields',
    'filter_jlextassociations',
    'filter_jlextcountries',
    'filter_jlextfederations',
    'filter_leagues',
    'filter_playgrounds',
    'filter_positions',
    'filter_predictiontemplates',
    'filter_rosterpositions',
    'filter_seasons',
    'filter_sportstypes',
    'filter_teams',
    'filter_templates',
    'jlextassociation',
    'jlextfederation',
    'leaguelogohistory',
    'playgroundlogohistory',
    'predictiongame',
    'smextxmleditor',
    'smimageimport',
    'smquotetxt',
    'sportsmanagement',
    'statistic',
] as $name) {
    $forms['admin/' . $name] = $base . '/forms/' . $name . '.xml';
}
$site = JPATH_SITE . '/components/com_sportsmanagement';
foreach (['editperson', 'editteam', 'editprojectteam', 'editmatch', 'updsportsmanagement', 'editclub', 'predictionuser'] as $name) {
    $forms['site/' . $name] = $site . '/forms/' . $name . '.xml';
}
foreach ($forms as $name => $file) {
    try {
    $form = new \Joomla\CMS\Form\Form('jsm.test.' . str_replace('/', '.', $name));
    if (!$form->loadFile($file)) {
        throw new RuntimeException('Cannot load native form: ' . $name);
    }
    $xml = simplexml_load_file($file);
    if (!$xml || $xml->getName() !== 'form') {
        throw new RuntimeException('Invalid native XML: ' . $name);
    }
    // Register the form's declared namespaces explicitly for direct helper lookups.
    foreach (['addfieldprefix' => 'addFieldPrefix', 'addruleprefix' => 'addRulePrefix'] as $attribute => $method) {
        foreach ($xml->xpath('//*[@' . $attribute . ']') as $node) {
            $namespace = (string) $node[$attribute];
            if ($namespace !== '') {
                \Joomla\CMS\Form\FormHelper::$method($namespace);
            }
        }
    }
    foreach ($xml->xpath('//field') as $field) {
        $type = (string) $field['type'];
        if ($type === '') {
            continue;
        }
        // Resolve classes only: rendering may require an authenticated request.
        try {
            $class = \Joomla\CMS\Form\FormHelper::loadFieldType($type, false);
            if (!$class) {
                throw new RuntimeException('unresolved field ' . $type);
            }
            $rule = (string) $field['validate'];
            if ($rule !== '' && !\Joomla\CMS\Form\FormHelper::loadRuleType($rule, false)) {
                throw new RuntimeException('unresolved rule ' . $rule);
            }
        } catch (\Throwable $error) {
            $failures[] = $name . '/' . (string) $field['name'] . ': ' . $error->getMessage();
        }
    }
    echo 'Checked native form: ' . $name . PHP_EOL;
    } catch (\Throwable $error) {
        $failures[] = $name . ': ' . $error->getMessage();
    }
}
// Verify all statistic schemas with the native Joomla field prefix.
$statisticSchemas = glob($base . '/statistics/*.xml') ?: [];
if (count($statisticSchemas) !== 11) {
    $failures[] = 'Expected 11 installed statistic schemas.';
}
foreach ($statisticSchemas as $file) {
    try {
        $xml = simplexml_load_file($file);
        if (!$xml || $xml->getName() !== 'config' || $xml->xpath('//*[@addfieldpath or @addrulepath]')) {
            throw new RuntimeException('Invalid native statistic schema.');
        }
        \Joomla\CMS\Form\FormHelper::addFieldPrefix((string) $xml['addfieldprefix']);
        \Joomla\CMS\Form\FormHelper::addRulePrefix((string) $xml['addruleprefix']);
        $form = new \Joomla\CMS\Form\Form('jsm.test.statistic.' . basename($file, '.xml'));
        if (!$form->loadFile($file, false, '/config')) {
            throw new RuntimeException('Cannot load statistic schema.');
        }
        foreach ($xml->xpath('//field') as $field) {
            $type = (string) $field['type'];
            if ($type !== '' && !\Joomla\CMS\Form\FormHelper::loadFieldType($type, false)) {
                throw new RuntimeException('Unresolved statistic field: ' . $type);
            }
        }
        echo 'Checked native statistic schema: ' . basename($file) . PHP_EOL;
    } catch (\Throwable $error) {
        $failures[] = $file . ': ' . $error->getMessage();
    }
}
if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo 'All native forms resolved successfully.' . PHP_EOL;
