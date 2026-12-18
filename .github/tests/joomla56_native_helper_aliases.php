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
require_once JPATH_SITE . '/src/Helper/RouteHelper.php';
require JPATH_ADMINISTRATOR . '/src/Helper/Select2FormBehaviorHelper.php';
require JPATH_ADMINISTRATOR . '/helpers/sportsmanagement.php';
require JPATH_SITE . '/helpers/route.php';
require JPATH_SITE . '/helpers/comments.php';
require JPATH_SITE . '/helpers/predictionroute.php';
require_once JPATH_SITE . '/src/Helper/HtmlPresentationHelper.php';
require JPATH_SITE . '/helpers/html.php';
require_once JPATH_SITE . '/src/Service/SportsManagementDatabaseResolver.php';
require_once JPATH_SITE . '/src/Helper/CountriesHelper.php';
require JPATH_SITE . '/helpers/countries.php';
require JPATH_ADMINISTRATOR . '/libraries/sportsmanagement/formbehavior2.php';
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
echo "Native helper compatibility passed.\n";
