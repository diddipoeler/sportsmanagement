<?php
/**
 * Verify club geocoding and native club table readback on installed Joomla.
 *
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ClubAddressHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LocationHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Table\ClubTable;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Http\Response;

define('_JEXEC', 1);
define('JPATH_BASE', '/var/www/html/administrator');
require JPATH_BASE . '/includes/defines.php';
if (!defined('JDEBUG')) {
    define('JDEBUG', false);
}
require JPATH_LIBRARIES . '/bootstrap.php';

$loader = new \Composer\Autoload\ClassLoader();
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src');
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Site\\',
    JPATH_SITE . '/components/com_sportsmanagement/src');
$loader->register(true);

// Table constructors dispatch Joomla events through the active application.
// Mirror administrator/includes/app.php without executing a web request.
$_SERVER['HTTP_HOST'] ??= 'localhost';
$_SERVER['REQUEST_URI'] ??= '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] ??= 'GET';
$container = Factory::getContainer();
$container->alias('session.web', 'session.web.administrator')
    ->alias('session', 'session.web.administrator')
    ->alias('JSession', 'session.web.administrator')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.web.administrator')
    ->alias(\Joomla\Session\Session::class, 'session.web.administrator')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.web.administrator');
Factory::$application = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
$db = $container->get(DatabaseInterface::class);
$address = ['country' => 'DEU', 'location' => 'Berlin', 'zipcode' => '10115', 'address' => 'Teststraße 1'];
$request = ClubAddressHelper::buildRequest($address, $db);
if ($request !== ['query' => 'Teststraße 1, 10115 Berlin', 'countryCode' => 'de']) {
    throw new RuntimeException('Country catalogue translation key leaked into address.');
}

$requests = 0;
$geocoder = new LocationHelper(static function (string $url, array $headers, int $timeout) use (&$requests): Response {
    ++$requests;
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    if (($query['countrycodes'] ?? '') !== 'de' || ($query['q'] ?? '') !== 'Teststraße 1, 10115 Berlin') {
        throw new RuntimeException('Incorrect geocoding request.');
    }
    $response = new Response();
    $response->getBody()->write('[{"lat":"52.52001234","lon":"13.40505678","address":{"country_code":"de"}}]');
    return $response;
});

if (ClubAddressHelper::buildRequest(['country' => 'DEU'], $db)['query'] !== '') {
    throw new RuntimeException('Country alone was eligible for geocoding.');
}
$coords = $geocoder->resolve($request['query'], $request['countryCode']);
if ($requests !== 1 || ($coords['latitude'] ?? null) !== '52.52001234'
    || ($coords['longitude'] ?? null) !== '13.40505678') {
    throw new RuntimeException('Geocoder did not return the expected complete coordinate pair.');
}

$db->transactionStart();
try {
    $fixture = (object) [
        'name' => 'CI geodata persistence test', 'alias' => 'ci-geodata-persistence-test',
        'country' => 'DEU', 'founded' => '2000-01-01', 'dissolved' => '2000-01-01',
        'checked_out_time' => '2000-01-01 00:00:00',
    ];
    $db->insertObject('#__sportsmanagement_club', $fixture, 'id');
    $id = (int) $fixture->id;
    $table = new ClubTable($db, true);
    if (!$table->load($id) || !$table->bind($address + $coords) || !$table->check() || !$table->store()) {
        throw new RuntimeException('Native ClubTable did not persist geodata.');
    }

    $query = $db->createQuery()
        ->select([$db->quoteName('latitude'), $db->quoteName('longitude')])
        ->from($db->quoteName('#__sportsmanagement_club'))
        ->where($db->quoteName('id') . ' = :id')
        ->bind(':id', $id, ParameterType::INTEGER);
    $db->setQuery($query);
    $row = $db->loadObject();
    if (!$row || (string) $row->latitude !== '52.52001234' || (string) $row->longitude !== '13.40505678') {
        throw new RuntimeException('Database readback did not contain both coordinate values.');
    }
} finally {
    $db->transactionRollback();
}
echo "Club country filter and coordinate persistence/readback passed.\n";
