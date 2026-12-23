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
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyFormAliases::register();
$failures = [];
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
$site = JPATH_SITE . '/components/com_sportsmanagement';
foreach (['editperson', 'editteam', 'editprojectteam', 'editmatch', 'updsportsmanagement'] as $name) {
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
        $namespace = (string) $xml[$attribute];
        if ($namespace !== '') {
            \Joomla\CMS\Form\FormHelper::$method($namespace);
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
if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}
echo 'All native forms resolved successfully.' . PHP_EOL;
