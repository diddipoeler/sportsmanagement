<?php
/**
 * Check native helper compatibility entry points and shared static state.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
define('_JEXEC', 1);
define('JPATH_SITE', dirname(__DIR__, 2) . '/site');
define('JPATH_ADMINISTRATOR', dirname(__DIR__, 2) . '/admin');
require_once JPATH_SITE . '/src/Service/LegacyPresentationLoader.php';
\Diddipoeler\Component\SportsManagement\Site\Service\LegacyPresentationLoader::register();
\Diddipoeler\Component\SportsManagement\Site\Service\LegacyPresentationLoader::register();
if (!class_exists('SPORTSMANAGEMENTHELPERROUTE')
    || !class_exists('sportsmanagementHelperHtml')
    || !class_exists('JSMCountries')
    || !class_exists('JSMPredictionHelperRoute')
    || !class_exists('JSMRanking')
    || !class_exists('JSMRankingTeamClass', false)
    || !class_exists('ImageSelectSM')
    || !is_a('ImageSelectSM', \Diddipoeler\Component\SportsManagement\Site\Helper\ImageSelectHelper::class, true)
    || !class_exists('sportsmanagementModelPagination')
    || !is_a('sportsmanagementModelPagination', \Diddipoeler\Component\SportsManagement\Site\Helper\RoundPaginationHelper::class, true)
    || !class_exists('JSMsimpleGMapGeocoder')
    || !is_a('JSMsimpleGMapGeocoder', \Diddipoeler\Component\SportsManagement\Site\Legacy\Geocoding\JSMsimpleGMapGeocoder::class, true)
    || !is_a('JSMRanking', \Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking::class, true)
    || class_exists('SportsManagementUnknownPresentationHelper')) {
    throw new RuntimeException('Native presentation aliases failed.');
}
foreach (['route.php', 'html.php', 'predictionroute.php', 'ranking.php', 'imageselect.php', 'pagination.php', 'simpleGMapGeocoder.php', 'countries.php'] as $name) {
    if (in_array(JPATH_SITE . '/helpers/' . $name, get_included_files(), true)) {
        throw new RuntimeException('Native presentation alias loaded an old helper: ' . $name);
    }
}
foreach ([
    JPATH_SITE . '/src/Legacy/LegacyBootstrap.php' => ['helpers.html', 'helpers.comments', 'helpers.route', 'helpers.ranking', 'helpers.predictionroute', 'helpers.pagination', 'helpers.simpleGMapGeocoder', 'helpers.imageselect', 'helpers.sportsmanagement', 'helpers.countries', 'helpers.JSON'],
    JPATH_ADMINISTRATOR . '/src/Legacy/LegacyBootstrap.php' => ['helpers.csvhelper', 'helpers.imageselect', 'helpers.sportsmanagement', 'helpers.countries', 'helpers.JSON'],
] as $bootstrap => $oldImports) {
    $source = file_get_contents($bootstrap);
    if (!str_contains($source, 'LegacyPresentationLoader::register()')) {
        throw new RuntimeException('Native presentation aliases are not registered: ' . $bootstrap);
    }
    foreach ($oldImports as $oldImport) {
        if (str_contains($source, "'" . $oldImport . "'")) {
            throw new RuntimeException('Obsolete helper import: ' . $oldImport);
        }
    }
}
// The relocated historical codec preserves the old class and flag names.
// Both bootstraps must reference its new location (never the removed helper).
foreach ([JPATH_SITE, JPATH_ADMINISTRATOR] as $client) {
    $source = file_get_contents($client . '/src/Legacy/LegacyBootstrap.php');
    if (!str_contains($source, "'src.Legacy.Json.ServicesJson'")) {
        throw new RuntimeException('JSON compatibility codec not initialized: ' . $client);
    }
}
if (file_exists(JPATH_SITE . '/helpers/JSON.php')) {
    throw new RuntimeException('Retired JSON helper still exists.');
}
require JPATH_SITE . '/src/Legacy/Json/ServicesJson.php';
require JPATH_SITE . '/src/Legacy/Json/ServicesJson.php';
$codec = new JSMServices_JSON(SERVICES_JSON_LOOSE_TYPE);
$decoded = $codec->decode('{"name":"JSM","count":2}');
if (!is_array($decoded) || $decoded['name'] !== 'JSM' || $decoded['count'] !== 2
    || !class_exists('JSMServices_JSON_Error', false)
    || json_decode($codec->encode($decoded), true) !== $decoded) {
    throw new RuntimeException('Relocated historical JSON codec failed.');
}
require_once JPATH_ADMINISTRATOR . '/src/Legacy/LegacyBrowserLoader.php';
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyBrowserLoader::register();
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyBrowserLoader::register();
if (class_exists('Browser', false)
    || class_exists('UnknownSportsManagementBrowser')
    || !class_exists('bRoWsEr')
    || (new ReflectionClass('Browser'))->getFileName() !== JPATH_ADMINISTRATOR . '/src/Legacy/Browser/Browser.php') {
    throw new RuntimeException('Historical browser loader is not lazy or resolved the wrong class.');
}
$browser = new Browser('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
if ($browser->getBrowser() !== Browser::BROWSER_CHROME) {
    throw new RuntimeException('Relocated Browser implementation changed behavior.');
}
$adminLegacyModel = file_get_contents(JPATH_ADMINISTRATOR . '/src/Legacy/JSMModelAdmin.php');
if (!str_contains($adminLegacyModel, 'ImageSelectHelper::sanitize(')
    || str_contains($adminLegacyModel, 'ImageSelectSM::')) {
    throw new RuntimeException('Legacy administrator model did not use the native image helper.');
}
require_once JPATH_SITE . '/src/Helper/RouteHelper.php';
require JPATH_ADMINISTRATOR . '/src/Helper/Select2FormBehaviorHelper.php';
require_once JPATH_ADMINISTRATOR . '/src/Helper/SportsManagementHelper.php';
if (!class_exists('SPORTSMANAGEMENTHELPER') || in_array(JPATH_ADMINISTRATOR . '/helpers/sportsmanagement.php', get_included_files(), true)) {
    throw new RuntimeException('Native administrator helper alias loaded an old entry file.');
}
require_once JPATH_SITE . '/src/Helper/LegacyCommentsFacade.php';
\Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::registerAliases();
\Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::registerAliases();
if (!class_exists('sportsmanagementModelComments', false)
    || !class_exists('sportsmanagementModelCommentsKunena', false)
    || !class_exists('sportsmanagementModelCommentsJSMJComments', false)
    || in_array(JPATH_SITE . '/helpers/comments.php', get_included_files(), true)) {
    throw new RuntimeException('Native comments aliases failed.');
}
if (is_file(JPATH_SITE . '/helpers/comments.php') || is_file(JPATH_SITE . '/helpers/html.php')
    || is_file(JPATH_SITE . '/helpers/countries.php') || is_file(JPATH_ADMINISTRATOR . '/helpers/sportsmanagement.php')) {
    throw new RuntimeException('Retired helper entry file is still present.');
}
require_once JPATH_SITE . '/src/Helper/HtmlPresentationHelper.php';
require_once JPATH_SITE . '/src/Service/SportsManagementDatabaseResolver.php';
require_once JPATH_SITE . '/src/Helper/CountriesHelper.php';
if (!is_a('JSMCountries', \Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper::class, true)) {
    throw new RuntimeException('Native countries helper alias failed.');
}
require_once JPATH_ADMINISTRATOR . '/src/Legacy/LegacyAdministratorLibraryAliases.php';
\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases::registerFormBehavior();
$route = \Diddipoeler\Component\SportsManagement\Site\Helper\RouteHelper::class;
$select = \Diddipoeler\Component\SportsManagement\Administrator\Helper\Select2FormBehaviorHelper::class;
if (!is_a('sportsmanagementModelComments', \Diddipoeler\Component\SportsManagement\Site\Helper\LegacyCommentsFacade::class, true)
    || !is_a('sportsmanagementModelCommentsKunena', 'sportsmanagementModelComments', true)
    || !is_a('sportsmanagementModelCommentsJSMJComments', 'sportsmanagementModelComments', true)
    || !is_a('JSMPredictionHelperRoute', \Diddipoeler\Component\SportsManagement\Site\Helper\PredictionRouteCompatibilityHelper::class, true)
    || !is_a('sportsmanagementHelperHtml', \Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper::class, true)
    || !is_a('JSMCountries', \Diddipoeler\Component\SportsManagement\Site\Helper\CountriesHelper::class, true)
    || !is_a('sportsmanagementHelperRoute', $route, true)
    || !is_a('JHtmlFormbehavior2', $select, true)
    || !is_callable([$route, 'getSportsmanagementRoute'])
    || !is_callable([$select, 'select2'])) {
    throw new RuntimeException('Native helper compatibility failed.');
}
sportsmanagementHelperRoute::$season = 17;
if ($route::$season !== 17) {
    throw new RuntimeException('Legacy and native route helper state differs.');
}
if (!is_a('sportsmanagementHelper', \Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper::class, true)) {
    throw new RuntimeException('Administrator helper alias failed.');
}
if (sportsmanagementHelper::time_to_sec('12:34:56') !== 45296) {
    throw new RuntimeException('Administrator helper time conversion failed.');
}
foreach ([
    JPATH_SITE . '/src/Helper/HtmlPresentationHelper.php',
    JPATH_ADMINISTRATOR . '/src/Helper/SportsManagementHelper.php',
] as $file) {
    $source = file_get_contents($file);
    if (preg_match('/->input\\b|->getQuery\\(true\\)|->getVar\\(|Factory::get(?:Config|Document)\\(\\)/', $source)) {
        throw new RuntimeException('Deprecated helper API in ' . $file);
    }
}
$htmlSource = file_get_contents(JPATH_SITE . '/src/Helper/HtmlPresentationHelper.php');
if (str_contains($htmlSource, 'jl_images/') || str_contains($htmlSource, 'version_compare(substr(JVERSION')) {
    throw new RuntimeException('Legacy ranking images or modal branches reintroduced.');
}
$decoder = new ReflectionMethod(\Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper::class, 'decodeAddressResponse');
$response = $decoder->invoke(null, '{"status":"OK","results":[{"name":"Home"}]}');
if (!($response instanceof stdClass) || $response->status !== 'OK'
    || $response->results[0]->name !== 'Home'
    || $decoder->invoke(null, '<html>error</html>') !== null
    || $decoder->invoke(null, false) !== null) {
    throw new RuntimeException('Native geocoding JSON decoding failed.');
}
foreach ([
    'site/src/Model/ClubinfoModel.php' => ['Helper\\RouteHelper;', '/helpers/route.php'],
    'site/src/Model/TeamstatsModel.php' => ['Helper\\RouteHelper;', '/helpers/route.php'],
    'admin/src/Model/PlaygroundModel.php' => ['Helper\\CountriesHelper;', '/helpers/countries.php'],
    'admin/src/Model/TemplateModel.php' => ['Helper\\SportsManagementHelper;', '/helpers/sportsmanagement.php'],
    'admin/src/Model/TemplatesModel.php' => ['Helper\\SportsManagementHelper;', '/helpers/sportsmanagement.php'],
] as $file => [$nativeImport, $legacyPath]) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    if (!str_contains($source, $nativeImport) || str_contains($source, $legacyPath)) {
        throw new RuntimeException('Native helper consumer regressed: ' . $file);
    }
}
// Native import/export models use dedicated services instead of the monolithic helper.
foreach ([
    'admin/src/Model/JlextdbbimportModel.php',
    'admin/src/Model/JlextdfbnetplayerimportModel.php',
    'admin/src/Model/JlextlmoimportsModel.php',
    'admin/src/Model/JlextprofleagimportModel.php',
    'admin/src/Model/JlextsisimportModel.php',
] as $file) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    if (!str_contains($source, 'Service\\XmlExportRecords;')
        || !str_contains($source, 'Service\\XmlExportSerializer;')
        || str_contains($source, 'SportsManagementHelper::')) {
        throw new RuntimeException('Native XML conversion regressed: ' . $file);
    }
}
$adminExport = file_get_contents(JPATH_ADMINISTRATOR . '/src/Model/JlxmlexportsModel.php');
if (!str_contains($adminExport, 'Helper\\SportsManagementDatabaseResolver;')
    || str_contains($adminExport, 'SportsManagementHelper::')) {
    throw new RuntimeException('Administrator export database resolver regressed.');
}
// Templates must resolve the native helper without its legacy alias.
foreach ([
    'admin/tmpl/cpanel/default.php',
    'admin/tmpl/cpanel/default_3.php',
    'admin/tmpl/cpanel/default_4.php',
    'admin/tmpl/extensions/default_3.php',
    'admin/tmpl/fieldsets/edit_3.php',
    'admin/tmpl/fieldsets/edit_4.php',
    'admin/tmpl/jlextassociations/default_data.php',
    'admin/tmpl/jlextcountries/default_data.php',
    'admin/tmpl/jlextsisimport/default.php',
    'admin/tmpl/listheader/default_debug.php',
    'admin/tmpl/match/editevents.php',
    'admin/tmpl/match/editeventsbb_away.php',
    'admin/tmpl/match/editeventsbb_home.php',
    'admin/tmpl/projectpositions/default_data.php',
    'admin/tmpl/projectteam/edit_3.php',
] as $file) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    if (!str_contains($source, 'Helper\\SportsManagementHelper;')
        || str_contains($source, 'sportsmanagementHelper::')
        || str_contains($source, 'use sportsmanagementHelper;')
        || str_contains($source, '/helpers/sportsmanagement.php')
        || str_contains($source, '__setSportsManagementVersion')) {
        throw new RuntimeException('Legacy helper call in ' . $file);
    }
}
$siteExport = file_get_contents(JPATH_SITE . '/src/Model/JlxmlexportsModel.php');
if (str_contains($siteExport, '/helpers/sportsmanagement.php')) {
    throw new RuntimeException('Unused legacy helper loaded by frontend XML export.');
}

// Native frontend layouts use the PSR-4 helpers, not their compatibility names.
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(JPATH_SITE . '/tmpl'));
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $source = file_get_contents($file->getPathname());
    if (preg_match('/\b(?:sportsmanagementHelper|sportsmanagementHelperHtml|sportsmanagementHelperRoute|JSMCountries)::/', $source)) {
        throw new RuntimeException('Legacy global helper in native frontend layout: ' . $file->getPathname());
    }
}
foreach ([
    'site/src/Helper/HtmlPresentationHelper.php',
    'site/tmpl/rankingalltime/default_rankingrows.php',
] as $file) {
    $source = file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    if (!str_contains($source, "SiteRouteHelper::view('matchreport'") || str_contains($source, 'getMatchReportRoute(')) {
        throw new RuntimeException('Ranking match report route regressed: ' . $file);
    }
}
echo "Native helper compatibility passed.\n";
