<?php
/**
 * Joomla 5/6 club address normalization for backend geocoding.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class ClubAddressHelper
{
    /**
     * Build a geocoding query and ISO alpha-2 filter only for an actual address.
     * Country catalogue names are translation keys, not real search terms.
     * Country alone cannot identify a club's location.
     *
     * @param array<string,mixed> $data Club address fields.
     * @param DatabaseInterface|null $database Optional country-name lookup.
     * @return array{query:string,countryCode:?string} Address query and country filter.
     */
    public static function buildRequest(array $data, ?DatabaseInterface $database = null): array
    {
        $street = self::text($data['address'] ?? '');
        $postcode = self::text($data['zipcode'] ?? '');
        $city = self::text($data['location'] ?? '');

        if ($street === '' && $postcode === '' && $city === '') {
            return ['query' => '', 'countryCode' => null];
        }

        $country = self::text($data['country'] ?? '');
        if ($country === 'DDR') {
            $country = 'DEU';
        }

        $countryCode = preg_match('/^[A-Z]{2}$/D', $country) === 1 ? strtolower($country) : null;
        if ($database !== null && preg_match('/^[A-Z]{3}$/D', $country) === 1) {
            try {
                $query = $database->createQuery()
                    ->select($database->quoteName('alpha2'))
                    ->from($database->quoteName('#__sportsmanagement_countries'))
                    ->where($database->quoteName('alpha3') . ' = :country')
                    ->bind(':country', $country, ParameterType::STRING);
                $database->setQuery($query, 0, 1);
                $code = strtolower(self::text($database->loadResult()));
                if (preg_match('/^[a-z]{2}$/D', $code) === 1) {
                    $countryCode = $code;
                }
            } catch (\Throwable) {
                // A missing country lookup must not prevent saving the club.
            }
        }

        if ($countryCode === null && $country === 'DEU') {
            $countryCode = 'de';
        }
        $countryText = $countryCode === null ? str_replace('_', ' ', explode('__', $country, 2)[0]) : '';

        return [
            'query' => implode(', ', array_filter(
                [$street, trim($postcode . ' ' . $city), $countryText],
                static fn (string $part): bool => $part !== ''
            )),
            'countryCode' => $countryCode,
        ];
    }

    /**
     * Accept printable scalar address values; ignore malformed inputs.
     *
     * @param mixed $value Address field.
     * @return string Safe, trimmed text or an empty string.
     */
    public static function text(mixed $value): string
    {
        if (!is_string($value) && !is_int($value)
            && !(is_float($value) && is_finite($value))) {
            return '';
        }

        $value = (string) $value;
        if (strlen($value) > 512 || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return '';
        }

        $value = preg_replace('/^\s+|\s+$/u', '', $value) ?? '';
        return $value;
    }
}
