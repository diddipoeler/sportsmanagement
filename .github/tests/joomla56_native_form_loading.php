<?php
/**
 * Verify installed administrator XML forms and native custom field/rule resolution.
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
$loader->register(true);
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyFormAliases::register();
foreach (['JFormFieldCountry' => 'Field\\CountryField',
          'JFormFieldSportstypelist' => 'Field\\SportstypelistField',
          'JFormFieldParentdivision' => 'Field\\ParentdivisionField',
          'JFormFieldExtensionRadioButton' => 'Field\\ExtensionradiobuttonField',
          'JFormRuleSuperiorzero' => 'Rule\\SuperiorzeroRule',
          'JFormRuleTime' => 'Rule\\TimeRule'] as $alias => $target) {
    if (!class_exists($alias) || !is_a($alias, $prefix . $target, true)) {
        throw new RuntimeException('Invalid legacy form alias: ' . $alias);
    }
}

foreach (['project', 'player', 'round', 'eventtype', 'extrafield', 'agegroup', 'club',
          'division', 'jlextcountry', 'jsmgcalendar', 'league', 'playground', 'position',
          'predictionproject', 'predictionround', 'predictiontemplate', 'projectteam',
          'rosterposition', 'season', 'sportstype', 'statistic', 'team',
          'clubname', 'jlextassociation', 'jlextfederation', 'predictiongroup',
          'predictionmember', 'projectposition', 'projectreferee'] as $name) {
    $file = $base . '/forms/' . $name . '.xml';
    $form = new \Joomla\CMS\Form\Form('jsm.test.' . $name);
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
        $class = \Joomla\CMS\Form\FormHelper::loadFieldType($type, false);
        if (!$class) {
            throw new RuntimeException($name . ': unresolved field ' . $type);
        }
        $rule = (string) $field['validate'];
        if ($rule !== '' && !\Joomla\CMS\Form\FormHelper::loadRuleType($rule, false)) {
            throw new RuntimeException($name . ': unresolved rule ' . $rule);
        }
    }
    echo 'PASS native form: ' . $name . PHP_EOL;
}
