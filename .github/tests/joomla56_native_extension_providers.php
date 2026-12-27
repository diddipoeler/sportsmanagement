<?php
/**
 * Verify installed native module and plugin service providers without legacy entry files.
 *
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Joomla\CMS\Dispatcher\AbstractModuleDispatcher;
use Joomla\CMS\Extension\ModuleInterface;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html/administrator');
require JPATH_BASE . '/includes/defines.php';
// Joomla normally defines this in its application entry point. This isolated
// service probe must supply it before the core Database provider is resolved.
if (!defined('JDEBUG')) {
    define('JDEBUG', false);
}
require JPATH_LIBRARIES . '/bootstrap.php';

$loader = new \Composer\Autoload\ClassLoader();
// Isolated Joomla bootstrap: register the installed manifest namespaces
// without executing the component bootstrap or any legacy entry file.
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src');
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Site\\',
    JPATH_SITE . '/components/com_sportsmanagement/src');
$loader->addPsr4('Joomla\\Component\\Finder\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_finder/src');
$loader->register(true);

/**
 * Read the installed XML namespace and register it with the isolated loader.
 *
 * @param \Composer\Autoload\ClassLoader $loader Installed class loader.
 * @param string $base Extension directory.
 * @param string $element Extension manifest basename.
 * @param string $type Expected extension category.
 * @param string $clientPrefix Module client namespace suffix, or empty for a plugin.
 * @return string Installed extension namespace.
 */
function registerInstalledNamespace(
    \Composer\Autoload\ClassLoader $loader,
    string $base,
    string $element,
    string $type,
    string $clientPrefix = ''
): string {
    $manifest = simplexml_load_file($base . '/' . $element . '.xml');
    if (!$manifest || $manifest->getName() !== 'extension'
        || (string) $manifest['type'] !== $type || (string) $manifest->namespace['path'] !== 'src') {
        throw new RuntimeException('Invalid native manifest: ' . $element);
    }
    // A native installer declares its provider folder as the extension entry
    // and its PSR-4 sources separately. It must not restore retired PHP facades.
    $serviceEntry = false;
    $sourceEntry = false;
    foreach ($manifest->files->folder as $folder) {
        $serviceEntry = $serviceEntry
            || ((string) $folder === 'services' && (string) $folder[$type] === $element);
        $sourceEntry = $sourceEntry || (string) $folder === 'src';
    }
    if (!$serviceEntry || !$sourceEntry) {
        throw new RuntimeException('Missing native provider or source folder: ' . $element);
    }
    foreach ($manifest->files->filename as $file) {
        $name = trim((string) $file);
        if (($type === 'module' && in_array($name, ['helper.php', $element . '.php'], true))
            || ($type === 'plugin' && (isset($file['plugin']) || $name === $element . '.php'
                || ($element === 'jsm_search' && $name === 'search_sportsmanagement.php')))) {
            throw new RuntimeException('Retired extension entry declared again: ' . $element . '/' . $name);
        }
    }

    $namespace = trim((string) $manifest->namespace, "\\ \t\r\n");
    if (str_starts_with($namespace, 'Diddipoeler\\') === false) {
        throw new RuntimeException('Missing SportsManagement namespace: ' . $element);
    }
    $loader->addPsr4($namespace . '\\' . $clientPrefix, $base . '/src');

    return $namespace;
}

/**
 * Register the installed provider in its own DI container.
 *
 * @param string $base Extension directory.
 * @return Container Container holding that extension's registered services.
 */
function registerInstalledProvider(string $base): Container
{
    $provider = require $base . '/services/provider.php';
    if (!$provider instanceof ServiceProviderInterface) {
        throw new RuntimeException('Invalid native service provider: ' . $base);
    }
    // Match Joomla's extension boot: module factories inherit core services.
    $container = \Joomla\CMS\Factory::getContainer()->createChild();
    $container->registerServiceProvider($provider);

    return $container;
}

// These modules have replaced their historical helper implementations with
// native dispatcher-selected helpers. Resolve and instantiate the actual
// helper factory service against installed Joomla, without issuing queries.
$nativeHelpers = [
    'mod_sportsmanagement_act_season' => 'ActSeasonHelper',
    'mod_sportsmanagement_birthday' => 'BirthdayHelper',
    'mod_sportsmanagement_club_birthday' => 'ClubBirthdayHelper',
    'mod_sportsmanagement_clubicons' => 'ClubiconsHelper',
    'mod_sportsmanagement_count_rekord' => 'CountRekordHelper',
    'mod_sportsmanagement_eventsranking' => 'EventsRankingHelper',
    'mod_sportsmanagement_firstleagueoverview' => 'FirstLeagueOverviewHelper',
    'mod_sportsmanagement_gcalendar' => 'GcalendarHelper',
    'mod_sportsmanagement_google_calendar' => 'GoogleCalendarHelper',
    'mod_sportsmanagement_new_project' => 'NewProjectHelper',
    'mod_sportsmanagement_playground_ticker' => 'PlaygroundTickerHelper',
    'mod_sportsmanagement_playgroundplan' => 'PlaygroundPlanHelper',
    'mod_sportsmanagement_projectmap' => 'ProjectMapHelper',
    'mod_sportsmanagement_randomplayer' => 'RandomPlayerHelper',
    'mod_sportsmanagement_ranking' => 'RankingHelper',
    'mod_sportsmanagement_rquotes' => 'RquotesHelper',
    'mod_sportsmanagement_sports_type_statistics' => 'SportsTypeStatisticsHelper',
    'mod_sportsmanagement_teamplayers' => 'TeamPlayersHelper',
    'mod_sportsmanagement_teamstatistics_counter' => 'TeamStatisticsCounterHelper',
    'mod_sportsmanagement_teamstats_ranking' => 'TeamStatsRankingHelper',
    'mod_sportsmanagement_trainingsdata' => 'TrainingsDataHelper',
    'mod_sportsmanagement_uefawertung' => 'UefaWertungHelper',
];
$resolvedHelpers = 0;

foreach (['Site' => [JPATH_SITE, 29], 'Administrator' => [JPATH_ADMINISTRATOR, 1]]
    as $client => [$root, $expectedCount]) {
    $bases = glob($root . '/modules/mod_sportsmanagement_*', GLOB_ONLYDIR) ?: [];
    if (count($bases) !== $expectedCount) {
        throw new RuntimeException('Missing ' . $client . ' module packages: ' . count($bases));
    }
    foreach ($bases as $base) {
        $element = basename($base);
        $namespace = registerInstalledNamespace($loader, $base, $element, 'module', $client . '\\');
        $class = $namespace . '\\' . $client . '\\Dispatcher\\Dispatcher';
        if (!is_subclass_of($class, AbstractModuleDispatcher::class)) {
            throw new RuntimeException('Native module dispatcher did not resolve: ' . $class);
        }
        $container = registerInstalledProvider($base);
        if (!$container->get(ModuleInterface::class) instanceof ModuleInterface) {
            throw new RuntimeException('Native module service did not resolve: ' . $element);
        }
        if (isset($nativeHelpers[$element])) {
            $name = $nativeHelpers[$element];
            $helperClass = $namespace . '\\' . $client . '\\Helper\\' . $name;
            $helperFactory = $container->get(\Joomla\CMS\Helper\HelperFactoryInterface::class);
            $helper = $helperFactory->getHelper($name);
            if (!$helper instanceof $helperClass) {
                throw new RuntimeException('Native module helper factory did not resolve: ' . $element . '/' . $name);
            }
            $resolvedHelpers++;
        }
        echo 'Resolved module service: ' . $element . PHP_EOL;
    }
}

if ($resolvedHelpers !== count($nativeHelpers)) {
    throw new RuntimeException('Not all reviewed native module helpers resolved.');
}

foreach (['system/jsm_bootstrap', 'system/jsm_ishupdate', 'system/jsm_registercomp',
    'system/jsm_siscron', 'content/sportsmanagement_comments', 'user/jsmprofile',
    'finder/jsm_search', 'extension/jsm_sportbootstrap'] as $name) {
    $base = JPATH_ROOT . '/plugins/' . $name;
    $element = basename($base);
    $namespace = registerInstalledNamespace($loader, $base, $element, 'plugin');
    $class = $namespace . '\\Extension\\' . substr($namespace, strrpos($namespace, '\\') + 1);
    $container = registerInstalledProvider($base);
    // Plugin factories require the real application, dispatcher and database.
    // Check native class loading and registration here without dispatching
    // operational events or invoking network/database writes.
    if (!is_subclass_of($class, PluginInterface::class) || !$container->has(PluginInterface::class)) {
        throw new RuntimeException('Native plugin service did not register: ' . $name);
    }
    echo 'Registered plugin service: ' . $name . PHP_EOL;
}

echo "Verified 30 module services, 22 native helper factories and eight native plugin providers.\n";
