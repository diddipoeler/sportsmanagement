<?php
/**
 * Regression contract for the Joomla 5/6 legacy controller bridges.
 *
 * Ensures compatibility aliases still map to an existing native controller,
 * independent of a particular Joomla installation path.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);

$bridges = [
    'site/controllers/results.php' => ['ResultsController', 'sportsmanagementControllerResults'],
    'site/controllers/treetonode.php' => ['TreetonodeController', 'sportsmanagementControllerTreetonode'],
    'site/controllers/uefawertung.php' => ['UefawertungController', 'sportsmanagementControlleruefawertung'],
    'site/controllers/updsportsmanagement.php' => ['UpdsportsmanagementController', 'sportsmanagementControllerUpdsportsmanagement'],
    'admin/controllers/cpanel.php' => ['CpanelController', 'sportsmanagementControllercpanel'],
    'admin/controllers/databasetool.php' => ['DatabasetoolController', 'sportsmanagementControllerDatabaseTool'],
    'admin/controllers/databasetools.php' => ['DatabasetoolsController', 'sportsmanagementControllerDatabaseTools'],
];

$errors = [];

foreach ($bridges as $path => [$controller, $legacyAlias]) {
    $absolutePath = $root . '/' . $path;
    $site = str_starts_with($path, 'site/');
    if (file_exists($absolutePath) || is_link($absolutePath)) {
        $errors[] = "$path: retired bridge still exists";
    }
    $loader = $site ? 'LegacySiteControllerAliases' : 'LegacyAdministratorMvcAliases';
    $loaderPath = dirname($absolutePath) . '/../src/Legacy/' . $loader . '.php';
    $loaderSource = is_file($loaderPath) ? file_get_contents($loaderPath) : '';
    $name = pathinfo($path, PATHINFO_FILENAME);
    if ($site && (!str_contains($loaderSource, "'{$name}' => '{$controller}'")
            || !str_contains($loaderSource, 'self::load($name);'))) {
        $errors[] = "$path: legacy site alias mapping has changed";
    }
    if (!$site && (!str_contains($loaderSource, "'" . ucfirst($name) . "'")
            || !str_contains($loaderSource, 'class_alias($native, $class)'))) {
        $errors[] = "$path: legacy administrator alias mapping has changed";
    }
    if (strcasecmp($legacyAlias, 'sportsmanagementController' . $name) !== 0) {
        $errors[] = "$path: historical alias name changed";
    }
    if ($site) {
        foreach (["dirname(__DIR__) . '/Controller/'", 'require_once $file;', 'class_alias($native, $legacy)'] as $needle) {
            if (!str_contains($loaderSource, $needle)) {
                $errors[] = "$loaderPath: missing $needle";
            }
        }
    }

    $native = dirname($absolutePath) . '/../src/Controller/' . $controller . '.php';
    $nativeSource = is_file($native) ? file_get_contents($native) : false;

    if ($nativeSource === false || !preg_match('/\\bclass\\s+' . preg_quote($controller, '/') . '\\b/', $nativeSource)) {
        $errors[] = "$path: native controller class is missing";
    }

}

foreach ([
    'modules/mod_sportsmanagement_eventsranking/src/Helper/EventsRankingCompatibilityHelper.php' => 'EventsRanking',
    'modules/mod_sportsmanagement_firstleagueoverview/src/Helper/FirstLeagueOverviewCompatibilityHelper.php' => 'FirstLeagueOverview',
] as $path => $module) {
    $source = is_file($root . '/' . $path) ? file_get_contents($root . '/' . $path) : false;

    if ($source === false || !str_contains($source, 'instanceof DatabaseInterface')) {
        $errors[] = "$path: {$module} database service type guard is missing";
    }
}

foreach ($errors as $error) {
    fwrite(STDERR, $error . PHP_EOL);
}

printf("Checked %d native controller bridges and 2 module helpers: %d problems.\n", count($bridges), count($errors));
exit($errors === [] ? 0 : 1);
