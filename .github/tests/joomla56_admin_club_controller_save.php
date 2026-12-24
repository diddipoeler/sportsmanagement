<?php
/**
 * Regression tests for saving a club through its Joomla 5/6 administrator controller.
 *
 * A minimal shared form controller and request input double verify that the
 * club editor uses Joomla's injected input, normalises club addresses, and
 * delegates to the parent save implementation without getApplication().
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const STRING = 'string'; }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Model {
    class SportsManagementAdminModel
    {
        public \Joomla\Database\DatabaseInterface $fixtureDatabase;

        /**
         * Return the fake database used by the quick-edit model.
         *
         * @return \Joomla\Database\DatabaseInterface Test database.
         */
        protected function getDatabase(): \Joomla\Database\DatabaseInterface
        {
            return $this->fixtureDatabase;
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    final class LocationHelper
    {
        public static array $response = [];
        public static array $requests = [];
        public static array $countryCodes = [];

        /**
         * Return controlled geocoding data without accessing an external service.
         *
         * Records addresses passed by ClubController and supplies response
         * coordinates and administrative properties for the form-save test.
         *
         * @param string $address Formatted club address submitted for lookup.
         * @param string|null $countryCode Country filter.
         * @return array<string,mixed> Stubbed coordinates and address fields.
         */
        public function resolveDetailed(string $address, ?string $countryCode = null): array
        {
            self::$requests[] = $address;
            self::$countryCodes[] = $countryCode;

            return self::$response;
        }

        /**
         * Record a quick-edit geocoder lookup.
         *
         * @param string $address Search address.
         * @param string|null $countryCode Country filter.
         * @return array Stubbed response.
         */
        public function resolve(string $address, ?string $countryCode = null): array
        {
            return $this->resolveDetailed($address, $countryCode);
        }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Controller {
    class SportsManagementFormController
    {
        protected object $jsmjinput;
        public array $savedValues = [];
        public array $savedArguments = [];
        public int $saveCalls = 0;
        public int $accessChecks = 0;
        public bool $allowAccess = true;

        /**
         * Simulate the shared Joomla CSRF and form-edit permission guard.
         *
         * Records early access checks so denied edits can be verified not
         * to initiate an address lookup or invoke the parent save method.
         *
         * @param array<string,mixed> $data Submitted Joomla form data.
         * @param string|null $key Record key supplied by the editor.
         * @return void
         * @throws \RuntimeException When test access is disabled.
         */
        protected function assertFormSaveAccess(array $data, $key = null): void
        {
            ++$this->accessChecks;

            if (!$this->allowAccess) {
                throw new \RuntimeException('JERROR_ALERTNOAUTHOR', 403);
            }
        }

        /**
         * Emulate the shared form controller's injected Joomla request input.
         *
         * Intentionally does not define getApplication(): calling it from the
         * ClubController must reproduce the original reported fatal error.
         *
         * @param object $input Joomla request input double with a POST bag.
         */
        public function __construct(object $input)
        {
            $this->jsmjinput = $input;
        }

        /**
         * Record form values passed to parent::save without executing Joomla.
         *
         * The real shared controller validates tokens and persists the model;
         * this double verifies that the child does not skip that delegation.
         *
         * @param string|null $key Record key used by the caller.
         * @param string|null $urlVar URL record selector.
         * @return bool Successful simulated parent save operation.
         */
        public function save($key = null, $urlVar = null)
        {
            $this->savedValues = $this->jsmjinput->post->get('jform', [], 'array');
            $this->savedArguments = [$key, $urlVar];
            ++$this->saveCalls;

            return true;
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Controller\ClubController;
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\LocationHelper;

    define('_JEXEC', 1);

    final class ClubSaveTestPost
    {
        /**
         * Store POST values, preserving the same mutable bag as Joomla Input.
         *
         * @param array<string,mixed> $values Club jform and extended fields.
         */
        public function __construct(public array $values) {}

        /**
         * Read a Joomla POST field without silently modifying its type.
         *
         * @param string $key POST field name.
         * @param mixed $default Default if missing.
         * @param string $filter Joomla input filter name.
         * @return mixed Current submitted value or default.
         */
        public function get(string $key, mixed $default = null, string $filter = 'cmd'): mixed
        {
            return $this->values[$key] ?? $default;
        }

        /**
         * Replace a POST field, mimicking Joomla's mutable request object.
         *
         * @param string $key Field name to update.
         * @param mixed $value Replacement submitted value.
         * @return void
         */
        public function set(string $key, mixed $value): void
        {
            $this->values[$key] = $value;
        }
    }

    final class ClubSaveTestInput
    {
        /**
         * Provide a Joomla-compatible POST data bag to the form controller.
         *
         * @param array<string,mixed> $values Submitted request parameters.
         */
        public function __construct(public ClubSaveTestPost $post = new ClubSaveTestPost([]))
        {
        }
    }

    /**
     * Assert controller results independent of php.ini zend.assertions settings.
     *
     * @param mixed $expected Value required by the migration contract.
     * @param mixed $actual Observed request or controller value.
     * @param string $message Explanation shown if the regression occurs.
     * @return void
     */
    function clubSaveAssertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(
                $message . ': expected ' . var_export($expected, true)
                . ', got ' . var_export($actual, true)
            );
        }
    }

    require_once dirname(__DIR__, 2) . '/admin/src/Helper/ClubAddressHelper.php';
    require_once dirname(__DIR__, 2) . '/admin/src/Controller/ClubController.php';
    require_once dirname(__DIR__, 2) . '/admin/src/Model/ClubModel.php';

    $input = new ClubSaveTestInput(new ClubSaveTestPost([
        'jform' => [
            'id' => 42,
            'name' => 'Example FC',
            'address' => 'Main Street 4',
            'zipcode' => '12345',
            'location' => 'Exampletown',
            'country' => 'DDR',
        ],
        'extended' => ['custom_field' => 'retained'],
    ]));
    LocationHelper::$response = [
        'latitude' => '51.123',
        'longitude' => '7.456',
        'address' => [
            'country_code' => 'gb',
            'county' => 'Example County',
            'state' => 'Wrong state',
            'road' => 'Main Street',
            'city' => 'Exampletown',
        ],
    ];

    $controller = new ClubController($input);

    clubSaveAssertSame(true, $controller->save('id', 'cid'), 'Club controller did not delegate save');
    clubSaveAssertSame(1, $controller->saveCalls, 'Club controller called parent save incorrectly');
    clubSaveAssertSame(1, $controller->accessChecks, 'Club address lookup lacked a save preflight');
    clubSaveAssertSame(['id', 'cid'], $controller->savedArguments, 'Club form save arguments changed');
    clubSaveAssertSame(
        ['Main Street 4, 12345 Exampletown'],
        LocationHelper::$requests,
        'Club address did not use the normalised country'
    );

    $form = $input->post->get('jform', [], 'array');
    clubSaveAssertSame('de', end(LocationHelper::$countryCodes), 'DDR must use the ISO alpha-2 filter');
    clubSaveAssertSame('DEU', $form['country'] ?? null, 'Historical DDR country was not normalised');
    clubSaveAssertSame('51.123', $form['latitude'] ?? null, 'Geocoder latitude missing');
    clubSaveAssertSame('7.456', $form['longitude'] ?? null, 'Geocoder longitude missing');
    clubSaveAssertSame('Example County', $form['state'] ?? null, 'Geocoder state mapping changed');
    clubSaveAssertSame($form, $controller->savedValues, 'Parent save did not receive updated jform');
    $extended = $input->post->get('extended', [], 'array');
    clubSaveAssertSame('retained', $extended['custom_field'] ?? null, 'Existing extended club fields lost');
    clubSaveAssertSame('Main Street', $extended['COM_SPORTSMANAGEMENT_OSM_ROAD'] ?? null,
        'Resolved street was not merged into extended fields');

    // Missing geocoder data must preserve existing fields and still save.
    LocationHelper::$requests = [];
    LocationHelper::$response = [];
    $secondInput = new ClubSaveTestInput(new ClubSaveTestPost([
        'jform' => ['id' => 43, 'name' => 'Without address', 'state' => 'Original state'],
        'extended' => ['preserved' => 'yes'],
    ]));
    $second = new ClubController($secondInput);
    clubSaveAssertSame(true, $second->save(), 'Club without address could not be saved');
    clubSaveAssertSame([], LocationHelper::$requests, 'Empty address unnecessarily invoked geocoder');
    clubSaveAssertSame('Original state', $second->savedValues['state'] ?? null,
        'Saving without geocoding unexpectedly modified club state');
    clubSaveAssertSame(['preserved' => 'yes'], $secondInput->post->get('extended', [], 'array'),
        'Saving without geocoding lost extended club data');

    // Denied edits must never cause external geocoding or update the request.
    LocationHelper::$requests = [];
    LocationHelper::$response = ['latitude' => '51.5', 'longitude' => '7.0'];
    $deniedInput = new ClubSaveTestInput(new ClubSaveTestPost([
        'jform' => ['id' => 55, 'country' => 'DDR', 'address' => 'Protected Street 5'],
        'extended' => ['original' => 'value'],
    ]));
    $denied = new ClubController($deniedInput);
    $denied->allowAccess = false;
    $beforeDenied = $deniedInput->post->values;

    try {
        $denied->save('id');
        throw new \RuntimeException('Club without edit permission triggered save.');
    } catch (\RuntimeException $exception) {
        clubSaveAssertSame(403, $exception->getCode(), 'Denied club save must use HTTP 403');
    }

    clubSaveAssertSame(1, $denied->accessChecks, 'Denied club did not check access first');
    clubSaveAssertSame(0, $denied->saveCalls, 'Denied club reached the parent save');
    clubSaveAssertSame([], LocationHelper::$requests, 'Denied club triggered external geocoding');
    clubSaveAssertSame($beforeDenied, $deniedInput->post->values,
        'Denied club mutated submitted data before checking access');

    // Structured values are not valid address strings. PHP 8 warnings
    // would otherwise be raised by "(string) $array" before Nominatim.
    LocationHelper::$requests = [];
    LocationHelper::$response = [];
    $badAddress = [
        'id' => 56,
        'address' => ['untrusted', 'street'],
        'zipcode' => (object) ['code' => 9999],
        'location' => false,
        'country' => ['DEU'],
    ];
    $badInput = new ClubSaveTestInput(new ClubSaveTestPost([
        'jform' => $badAddress,
        'extended' => ['custom' => 'unchanged'],
    ]));
    $malformed = new ClubController($badInput);

    set_error_handler(
        static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        }
    );

    try {
        clubSaveAssertSame(true, $malformed->save(), 'Structured club address blocked saving');
    } finally {
        restore_error_handler();
    }

    clubSaveAssertSame([], LocationHelper::$requests,
        'Malformed address values were sent to geocoding');
    clubSaveAssertSame($badAddress, $malformed->savedValues,
        'Malformed address fields were silently rewritten');

    // Postal codes can be numeric in older Joomla forms.
    LocationHelper::$requests = [];
    $numeric = new ClubController(new ClubSaveTestInput(new ClubSaveTestPost([
        'jform' => [
            'id' => 57, 'address' => 'Market Street 1',
            'zipcode' => 12345, 'location' => 'Exampletown', 'country' => 'DEU',
        ],
    ])));
    clubSaveAssertSame(true, $numeric->save(), 'Numeric postcode prevented club save');
    clubSaveAssertSame(['Market Street 1, 12345 Exampletown'],
        LocationHelper::$requests, 'Valid numeric postcode was not preserved');

    // Country alone, whitespace and malformed address fields must not cause lookup.
    foreach ([
        ['country' => 'DEU'],
        ['country' => 'DEU', 'address' => ' ', 'zipcode' => "\t", 'location' => "\u{00A0}"],
        ['country' => 'DEU', 'address' => ['invalid']],
    ] as $fields) {
        LocationHelper::$requests = [];
        LocationHelper::$response = ['latitude' => '50', 'longitude' => '8'];
        $fields += ['latitude' => '51.1', 'longitude' => '7.1'];
        $controller = new ClubController(new ClubSaveTestInput(new ClubSaveTestPost(['jform' => $fields])));
        clubSaveAssertSame(true, $controller->save(), 'Country-only save failed');
        clubSaveAssertSame([], LocationHelper::$requests, 'Country-only lookup was attempted');
        clubSaveAssertSame($fields, $controller->savedValues, 'Existing coordinates changed');
    }

    // Each of the three address fields is independently sufficient.
    foreach ([
        ['location' => 'Berlin'],
        ['zipcode' => '10115'],
        ['address' => 'Main Street 1'],
    ] as $fields) {
        LocationHelper::$requests = [];
        LocationHelper::$response = ['latitude' => 0, 'longitude' => 0];
        $controller = new ClubController(new ClubSaveTestInput(new ClubSaveTestPost(['jform' => $fields])));
        clubSaveAssertSame(true, $controller->save(), 'Single address field failed');
        clubSaveAssertSame([reset($fields)], LocationHelper::$requests, 'Single field lookup missing');
        clubSaveAssertSame('0', $controller->savedValues['latitude'], 'Zero latitude lost');
        clubSaveAssertSame('0', $controller->savedValues['longitude'], 'Zero longitude lost');
    }

    LocationHelper::$response = [];
    $fields = ['location' => 'Unknown town', 'latitude' => '51.1', 'longitude' => '7.1'];
    $controller = new ClubController(new ClubSaveTestInput(new ClubSaveTestPost(['jform' => $fields])));
    clubSaveAssertSame(true, $controller->save(), 'Unavailable geocoder prevented saving');
    clubSaveAssertSame($fields, $controller->savedValues, 'Unresolved lookup overwrote coordinates');

    // Quick edit shares the same eligibility check and writes a complete pair.
    $model = new \Diddipoeler\Component\SportsManagement\Administrator\Model\ClubModel();
    $model->fixtureDatabase = new class implements \Joomla\Database\DatabaseInterface {
        public int $lookups = 0;
        /**
         * Count the country-table query and return the query double.
         *
         * @return self Query double.
         */
        public function createQuery(): self { ++$this->lookups; return $this; }
        /**
         * Pass through the requested identifier for the query double.
         *
         * @param string $name Database identifier.
         * @return string Identifier.
         */
        public function quoteName(string $name): string { return $name; }
        /**
         * Record the selected column in the query chain.
         *
         * @param string $name Selected column.
         * @return self Query double.
         */
        public function select(string $name): self { return $this; }
        /**
         * Accept the country table identifier.
         *
         * @param string $name Table identifier.
         * @return self Query double.
         */
        public function from(string $name): self { return $this; }
        /**
         * Accept the country filter.
         *
         * @param string $where Query condition.
         * @return self Query double.
         */
        public function where(string $where): self { return $this; }
        /**
         * Accept a bound country-code value.
         *
         * @param string $key Placeholder name.
         * @param mixed $value Bound country code.
         * @param string $type Parameter type.
         * @return self Query double.
         */
        public function bind(string $key, mixed &$value, string $type): self { return $this; }
        /**
         * Accept the query and its result limit.
         *
         * @param object $query Query double.
         * @param int $offset Result offset.
         * @param int $limit Result limit.
         * @return void
         */
        public function setQuery(object $query, int $offset, int $limit): void {}
        /**
         * Return the country alpha-2 code used in the test.
         *
         * @return string Country code.
         */
        public function loadResult(): string { return 'DE'; }
    };
    $applyCoordinates = new \ReflectionMethod($model, 'applyCoordinates');
    $club = (object) ['country' => 'DEU', 'latitude' => '51.1', 'longitude' => '7.1'];
    LocationHelper::$requests = [];
    $applyCoordinates->invoke($model, $club);
    clubSaveAssertSame([], LocationHelper::$requests, 'Quick edit geocoded a country alone');
    clubSaveAssertSame(0, $model->fixtureDatabase->lookups, 'Country-only save queried the country table');
    clubSaveAssertSame('51.1', $club->latitude, 'Quick edit erased existing latitude');

    $club->zipcode = '10115';
    LocationHelper::$response = ['latitude' => '52.5', 'longitude' => '13.4'];
    $applyCoordinates->invoke($model, $club);
    clubSaveAssertSame(['10115'], LocationHelper::$requests, 'Quick edit lost postcode');
    clubSaveAssertSame('de', end(LocationHelper::$countryCodes), 'Quick edit must restrict the country');
    clubSaveAssertSame('52.5', $club->latitude, 'Quick edit did not save latitude');
    clubSaveAssertSame('13.4', $club->longitude, 'Quick edit did not save longitude');

    LocationHelper::$response = ['latitude' => '0'];
    $applyCoordinates->invoke($model, $club);
    clubSaveAssertSame('52.5', $club->latitude, 'Incomplete result changed latitude');
    clubSaveAssertSame('13.4', $club->longitude, 'Incomplete result changed longitude');

    echo "Joomla 5/6 administrator club controller save regression OK.\n";
}
