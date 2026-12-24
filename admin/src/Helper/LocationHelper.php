<?php
/**
 * Joomla 5/6 SportsManagement administrator helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\Http\HttpFactory;

/**
 * Resolve address information required by SportsManagement club records.
 */
final class LocationHelper
{
    /**
     * Use the real HTTP client unless a deterministic test transport is supplied.
     * @param \Closure|null $request Optional HTTP request callback.
     */
    public function __construct(private ?\Closure $request = null)
    {
    }

    /**
     * Resolve one address to latitude/longitude.
     *
     * Delegates to the validated geocoding request and exposes only the two
     * coordinate fields expected by legacy administrator club forms.
     *
     * @param string $address Address text to geocode, including street and city.
     * @param string|null $countryCode Optional ISO alpha-2 country filter.
     * @return array{latitude:string,longitude:string}|array{}
     */
    public function resolve(string $address, ?string $countryCode = null): array
    {
        $result = $this->resolveDetailed($address, $countryCode);

        if (!isset($result['latitude'], $result['longitude'])) {
            return [];
        }

        return [
            'latitude' => (string) $result['latitude'],
            'longitude' => (string) $result['longitude'],
        ];
    }

    /**
     * Resolve coordinates and normalized OpenStreetMap address details.
     *
     * Public Nominatim usage is intentionally limited to an explicit save
     * operation. Rendering an administrator form never triggers this request.
     * Rejects control characters and excessively long addresses, validates
     * coordinate ranges, and ignores malformed response values. Bounds the
     * downloaded JSON payload before decoding to avoid excessive allocations.
     * Remote address keys and values are restricted to bounded printable text
     * to avoid propagating malformed geocoder data into administrator forms.
     * Validates UTF-8 for both submitted addresses and remote address details.
     * Rejects control bytes on both raw request values and remote address
     * fields before trimming can hide them.
     *
     * @param string $address Address to resolve through the Nominatim API.
     * @param string|null $countryCode Optional ISO alpha-2 country filter.
     * @return array{latitude:string,longitude:string,address:array<string,string>}|array{}
     */
    public function resolveDetailed(string $address, ?string $countryCode = null): array
    {
        // Validate the original form value before trimming: otherwise a
        // trailing newline or NUL byte could disappear without rejection.
        if (preg_match('/[\\x00-\\x1F\\x7F]/', $address) === 1) {
            return [];
        }

        $address = trim($address);

        // The remote geocoder should only receive actual, bounded address
        // text. Reject malformed input before allocating an HTTP request.
        if ($address === ''
            || strlen($address) > 512
            || preg_match('/[\x00-\x1F\x7F]/', $address)
            || preg_match('//u', $address) !== 1) {
            return [];
        }

        if ($countryCode !== null && preg_match('/^[a-z]{2}$/D', $countryCode) !== 1) {
            return [];
        }

        $url = 'https://nominatim.openstreetmap.org/search'
            . '?format=jsonv2&addressdetails=1&limit=1&q=' . urlencode($address);
        if ($countryCode !== null) {
            $url .= '&countrycodes=' . $countryCode;
        }
        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'SportsManagement Joomla Extension (https://github.com/diddipoeler/sportsmanagement)',
        ];

        try {
            $response = $this->request !== null
                ? ($this->request)($url, $headers, 10)
                : (new HttpFactory())->getHttp()->get($url, $headers, 10);
            $statusCode = $response->getStatusCode();
            $body = (string) $response->getBody();

            if ($statusCode < 200 || $statusCode >= 300 || $body === ''
                || strlen($body) > 1048576) {
                self::logFailure('HTTP status ' . $statusCode);
                return [];
            }

            $data = json_decode($body, true, 32);
            $result = is_array($data) ? ($data[0] ?? null) : null;

            if (!is_array($result) || !isset($result['lat'], $result['lon'])) {
                return [];
            }

            // A remote geocoder response is not trusted input: booleans and
            // nested values are not coordinates, even when PHP could cast them.
            if ((!is_string($result['lat']) && !is_int($result['lat']) && !is_float($result['lat']))
                || (!is_string($result['lon']) && !is_int($result['lon']) && !is_float($result['lon']))) {
                return [];
            }

            $latitude = filter_var((string) $result['lat'], FILTER_VALIDATE_FLOAT);
            $longitude = filter_var((string) $result['lon'], FILTER_VALIDATE_FLOAT);

            if ($latitude === false || $longitude === false
                || !is_finite($latitude) || !is_finite($longitude)
                || $latitude < -90.0 || $latitude > 90.0
                || $longitude < -180.0 || $longitude > 180.0) {
                return [];
            }

            if ($countryCode !== null && isset($result['address']['country_code'])
                && (!is_string($result['address']['country_code'])
                    || strtolower($result['address']['country_code']) !== $countryCode)) {
                return [];
            }

            $addressDetails = [];

            if (isset($result['address']) && is_array($result['address'])) {
                foreach ($result['address'] as $key => $value) {
                    if (!is_string($key) || preg_match('/^[A-Za-z0-9_]{1,64}$/D', $key) !== 1
                        || (!is_string($value) && !is_int($value) && !is_float($value))) {
                        continue;
                    }

                    if (is_float($value) && !is_finite($value)) {
                        continue;
                    }

                    $rawText = (string) $value;

                    // A remote address is untrusted data. Reject controls
                    // before trim() can remove a trailing NUL or newline.
                    if (preg_match('/[\\x00-\\x1F\\x7F]/', $rawText) === 1) {
                        continue;
                    }

                    $text = trim($rawText);

                    if ($text === '' || strlen($text) > 255
                        || preg_match('/[\x00-\x1F\x7F]/', $text) === 1
                        || preg_match('//u', $text) !== 1) {
                        continue;
                    }

                    $addressDetails[$key] = $text;
                }
            }

            return [
                'latitude' => (string) $result['lat'],
                'longitude' => (string) $result['lon'],
                'address' => $addressDetails,
            ];
        } catch (\Throwable $exception) {
            self::logFailure(get_class($exception));
            return [];
        }
    }

    /**
     * Log only a response status or exception class, never the address.
     * @param string $reason Safe diagnostic.
     * @return void
     */
    private static function logFailure(string $reason): void
    {
        try {
            \Joomla\CMS\Log\Log::add('Geocoding request failed (' . $reason . ').',
                \Joomla\CMS\Log\Log::WARNING, 'com_sportsmanagement');
        } catch (\Throwable) {
            // Logging must not block an authorised save.
        }
    }
}
