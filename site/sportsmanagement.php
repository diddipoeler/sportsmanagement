<?php
/**
 * SportsManagement legacy site entry point for Joomla 5/6.
 *
 * The component dispatcher only reaches this file for requests which have not yet
 * been migrated to native namespaced MVC classes. Bootstrap work shared by these
 * legacy views lives in Site\Legacy\LegacyBootstrap.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Legacy\LegacyBootstrap;
use Diddipoeler\Component\SportsManagement\Site\Model\ResultsDataModel;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Filter\InputFilter;

$runtimeDependencies = [
    SportsManagementDatabaseResolver::class => __DIR__ . '/src/Service/SportsManagementDatabaseResolver.php',
    SportsManagementSiteApplicationResolver::class => __DIR__ . '/src/Service/SportsManagementSiteApplicationResolver.php',
    LegacyBootstrap::class => __DIR__ . '/src/Legacy/LegacyBootstrap.php',
];

foreach ($runtimeDependencies as $class => $file) {
    if (!class_exists($class, false) && is_file($file)) {
        require_once $file;
    }
}

foreach ([
    SportsManagementDatabaseResolver::class,
    SportsManagementSiteApplicationResolver::class,
    LegacyBootstrap::class,
] as $requiredClass) {
    if (!class_exists($requiredClass)) {
        throw new \RuntimeException(
            'SportsManagement site runtime dependency could not be loaded: ' . $requiredClass,
            500
        );
    }
}

$siteApplication = static function (): CMSApplicationInterface {
    return SportsManagementSiteApplicationResolver::resolve();
};

$app = $siteApplication();

if (!$app->isClient('site')) {
    throw new \RuntimeException('SportsManagement site entry point requires the Joomla site application.', 500);
}

$input = $app->getInput();
$document = $app->getDocument();
$rawView = $input->get('view', 'sportsmanagement', 'raw');

// An array cannot identify an MVC view; do not silently dispatch it as a default.
if (!is_string($rawView)) {
    throw new \InvalidArgumentException('Invalid SportsManagement site view.', 400);
}

$filteredView = $input->getCmd('view', 'sportsmanagement');

if (!is_string($filteredView)) {
    throw new \InvalidArgumentException('Invalid SportsManagement site view.', 400);
}

$view = strtolower($filteredView);

// Reject oversized selectors before loading view-dependent legacy code.
// Keep this limit aligned with the namespaced site DisplayController.
if (strlen($view) > 100) {
    throw new \InvalidArgumentException('SportsManagement site view name is too long.', 400);
}

if ($rawView !== '' && ($view !== strtolower($rawView) || trim($rawView) !== $rawView)) {
    throw new \InvalidArgumentException('Invalid SportsManagement site view.', 400);
}

// An explicitly empty view must resolve to the same default as DisplayController.
if ($view === '') {
    $view = 'sportsmanagement';
}

// Keep the legacy bootstrap and the MVC dispatcher on the same view.
$input->set('view', $view);

require_once __DIR__ . '/src/Legacy/LegacySiteViewAliases.php';
\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases::register();

LegacyBootstrap::bootForView($view);

// Load the administrator country language file used by legacy site views.
$language = $app->getLanguage();
$language->load(
    'com_sportsmanagement_countries',
    JPATH_ADMINISTRATOR,
    $language->getTag(),
    true
);

if ($document instanceof HtmlDocument) {
    $document->getWebAssetManager()
        ->registerAndUseScript(
            'com_sportsmanagement.legacy',
            'components/com_sportsmanagement/assets/js/sm_functions.js',
            ['version' => 'auto']
        );
}

$metaKeys = [];
$configuredMetaKeys = trim((string) $app->get('MetaKeys', ''));

if ($configuredMetaKeys !== '') {
    $metaKeys[] = $configuredMetaKeys;
}

$projectId = $input->getInt('p');

// Project-team names are only used to enrich HTML keywords. Avoid a
// potentially expensive database query for JSON, feed or download requests.
if ($document instanceof HtmlDocument && $projectId > 0) {
    if (!class_exists(ResultsDataModel::class)) {
        foreach ([
            JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
            JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
            JPATH_SITE . '/components/com_sportsmanagement/src/Model/ResultsDataModel.php',
        ] as $nativeModel) {
            if (is_file($nativeModel)) {
                require_once $nativeModel;
            }
        }
    }

    if (!class_exists(ResultsDataModel::class)) {
        throw new \RuntimeException('SportsManagement native ResultsData model could not be loaded.', 500);
    }

    $projectModel = new ResultsDataModel();
    $projectModel->setDatabaseSelector($input->getInt('cfg_which_database', 0));
    $projectModel->setProjectId($projectId);

    $projectTeams = $projectModel->getProjectTeams(0);

    // Optional SEO metadata must tolerate a legacy model returning no records.
    if (is_iterable($projectTeams)) {
        foreach ($projectTeams as $team) {
            $teamName = trim((string) (is_array($team) ? ($team['name'] ?? '') : ($team->name ?? '')));
            if ($teamName !== '') {
                $metaKeys[] = $teamName;
            }
        }
    }
}

// Non-HTML output (feeds, JSON or raw downloads) must not receive HTML
// document metadata from the legacy frontend bootstrap.
if ($document instanceof HtmlDocument) {
    $document->setMetaData('author', 'Dieter Ploeger');
    $document->setMetaData('revisit-after', '2 days');
    $document->setMetaData('robots', 'index,follow');
    $document->setMetaData('keywords', implode(',', array_unique($metaKeys)));
    $document->setMetaData('generator', 'JSM - Sports Management');
}

$command = $input->get('task', 'display');
$filter = InputFilter::getInstance();

// Controller tasks must be scalar. Never interpret array keys as actions.
if (!is_string($command) && !is_numeric($command)) {
    throw new \InvalidArgumentException('Invalid SportsManagement controller task.', 400);
}

$rawCommand = (string) $command;
$command = $filter->clean($rawCommand, 'cmd');

// Prevent arbitrarily long controller and task names from reaching MVC class
// resolution; this applies to both dotted and ordinary legacy task requests.
if (strlen($rawCommand) > 150) {
    throw new \InvalidArgumentException('SportsManagement site controller task is too long.', 400);
}

// Joomla controller names are case-insensitive; use a canonical task prefix.
// Preserve the action method's spelling for legacy task compatibility.

// Never silently transform an invalid task into another executable action.
// The Joomla command filter removes unsafe characters; reject such input
// instead of dispatching the altered controller name or method.
if ($command !== $rawCommand) {
    throw new \InvalidArgumentException('Invalid SportsManagement controller task.', 400);
}

$type = '';
$task = $command !== '' ? $command : 'display';

if (str_contains($command, '.')) {
    [$type, $task] = explode('.', $command, 2);

    // A dotted task must name both its controller and its action.
    if ($type === '' || $task === '' || str_contains($task, '.')) {
        throw new \InvalidArgumentException('Invalid SportsManagement controller task.', 400);
    }
}

$component = $app->bootComponent('com_sportsmanagement');
$mvcFactory = $component->getMVCFactory();
$controllerName = $type !== '' ? ucfirst(strtolower($type)) : 'Display';
$controllerConfig = [
    'base_path' => JPATH_SITE . '/components/com_sportsmanagement',
];

$controller = $mvcFactory->createController(
    $controllerName,
    'Site',
    $controllerConfig,
    $app,
    $input
);

// Do not silently dispatch unknown controller tasks to Display: a typo or
// stale action URL must not execute a different controller method.
if ($controller === null) {
    throw new \RuntimeException('SportsManagement site controller not found.', 500);
}

$controller->execute($task !== '' ? $task : 'display');
$controller->redirect();
