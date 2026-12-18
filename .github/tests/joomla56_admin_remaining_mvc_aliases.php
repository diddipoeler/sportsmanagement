<?php
/**
 * Verify the three final administrator MVC compatibility aliases.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
define('_JEXEC', 1);
define('JPATH_ADMINISTRATOR', '/nonexistent-joomla-admin');

// Isolate the declaration/alias contract from the Joomla application and database.
class JSMModelAdmin
{
    public array $receivedConfig;

    public function __construct($config = [])
    {
        $this->receivedConfig = $config;
    }
}

// The isolated model stub must also represent the new namespaced parent.
class_alias(JSMModelAdmin::class, 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Legacy\\JSMModelAdmin');

class JSMTable {}

$root = dirname(__DIR__, 2);
$namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\';
foreach ([
    'models/match.php' => ['sportsmanagementModelMatch', 'Model\\MatchLegacyModel'],
    'tables/smextxmleditor.php' => ['sportsmanagementTablesmextxmleditor', 'Table\\SmextxmleditorCompatibilityTable'],
    'tables/smquotestxt.php' => ['sportsmanagementTablesmquotestxt', 'Table\\SmquotestxtCompatibilityTable'],
] as $entry => [$alias, $target]) {
    require $root . '/admin/' . $entry;
    require $root . '/admin/' . $entry;
    if ((new ReflectionClass($alias))->getName() !== $namespace . $target) {
        throw new RuntimeException('Incorrect historical alias: ' . $alias);
    }
}
$match = new sportsmanagementModelMatch(['ignore_request' => true]);
if ($match->receivedConfig !== ['ignore_request' => true, 'name' => 'match']
    || (new sportsmanagementModelMatch(['name' => 'custom']))->receivedConfig['name'] !== 'custom') {
    throw new RuntimeException('Historical Match form/state name was not preserved');
}
foreach (['save', 'saveshort', 'getSeasonPersonAssignment', 'getPressebericht', 'getMatchData'] as $method) {
    if (!method_exists($match, $method)) {
        throw new RuntimeException('Match adapter lost ' . $method);
    }
}
$db = new stdClass();
$xml = new sportsmanagementTablesmextxmleditor($db);
$quotes = new sportsmanagementTablesmquotestxt($db);
if (!$xml instanceof JSMTable || $quotes instanceof JSMTable) {
    throw new RuntimeException('Non-database compatibility table inheritance changed');
}
foreach ([$xml, $quotes] as $placeholder) {
    if (!(new ReflectionMethod($placeholder, '__construct'))->getParameters()[0]->isPassedByReference()) {
        throw new RuntimeException('Historical by-reference constructor signature changed');
    }
}
echo "Three administrator MVC compatibility aliases verified.\n";
