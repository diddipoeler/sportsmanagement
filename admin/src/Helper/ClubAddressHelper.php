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
     * Build a geocoding query only when street, postcode or city is present.
     * Country alone cannot identify a club's location.
     *
     * @param array<string,mixed> $data Club address fields.
     * @param DatabaseInterface|null $database Optional country-name lookup.
     * @return string Address query or an empty string.
     */
    public static function buildQuery(array $data, ?DatabaseInterface $database = null): string
    {
        $street = self::text($data['address'] ?? '');
        $postcode = self::text($data['zipcode'] ?? '');
        $city = self::text($data['location'] ?? '');

        if ($street === '' && $postcode === '' && $city === '') {
            return '';
        }

        $country = self::text($data['country'] ?? '');
        if ($country === 'DDR') {
            $country = 'DEU';
        }

        if ($database !== null && preg_match('/^[A-Z]{3}$/D', $country) === 1) {
            try {
                $query = $database->createQuery()
                    ->select($database->quoteName('name'))
                    ->from($database->quoteName('#__sportsmanagement_countries'))
                    ->where($database->quoteName('alpha3') . ' = :country')
                    ->bind(':country', $country, ParameterType::STRING);
                $database->setQuery($query, 0, 1);
                $name = self::text($database->loadResult());
                if ($name !== '') {
                    $country = $name;
                }
            } catch (\Throwable) {
                // A missing country lookup must not prevent saving the club.
            }
        }

        return implode(', ', array_filter(
            [$street, trim($postcode . ' ' . $city), $country],
            static fn (string $part): bool => $part !== ''
        ));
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
