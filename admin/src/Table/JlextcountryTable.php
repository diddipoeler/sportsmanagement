<?php
/**
 * Joomla 5/6 administrator country table.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Table;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

final class JlextcountryTable extends SportsManagementTable
{
    /**
     * Initialise the native Joomla table for country reference records.
     * Registers the storage table and its primary key with the shared table
     * implementation using the injected Joomla database connection.
     * @param DatabaseInterface $db Active SportsManagement database driver.
     * @param bool $resolved Whether the connection has already been resolved.
     */
    public function __construct(DatabaseInterface $db, bool $resolved = false)
    {
        parent::__construct('#__sportsmanagement_countries', 'id', $db, $resolved);
    }
    /**
     * Prevent removal of a country code still used by installed JSM records.
     * Checks the alpha-3 references and alpha-2 postal/location references
     * on the same connection as the country table. Missing legacy tables
     * are skipped; failed database reads prevent deletion.
     * @param mixed $pk Country primary key.
     * @return bool Whether the country could safely be deleted.
     */
    public function delete($pk = null)
    {
        $id = $pk ?? ($this->id ?? null);
        if ((!is_int($id) && (!is_string($id) || !preg_match('/^[0-9]+$/D', $id)))
            || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_FAILED'));
            return false;
        }

        try {
            $db = $this->getDatabase();
            $id = (int) $id;
            $query = $db->createQuery()
                ->select($db->quoteName(['alpha2', 'alpha3']))
                ->from($db->quoteName('#__sportsmanagement_countries'))
                ->where($db->quoteName('id') . ' = :countryId')
                ->bind(':countryId', $id, ParameterType::INTEGER);
            $db->setQuery($query);
            $country = $db->loadObject();
            if (!$country) {
                $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_FAILED'));
                return false;
            }

            $alpha3 = trim((string) ($country->alpha3 ?? ''));
            $alpha2 = trim((string) ($country->alpha2 ?? ''));
            $references = [
                'associations' => ['country'],
                'federations' => ['country'],
                'club' => ['country', 'country_geocode'],
                'club_names' => ['country'],
                'dfbkey' => ['country'],
                'league' => ['country'],
                'person' => ['country', 'address_country', 'second_country'],
                'playground' => ['country'],
                'rosterposition' => ['country'],
                'agegroup' => ['country'],
                'position_ringen' => ['country'],
                'confidential' => ['country'],
                'countries_gazetteer' => ['country_code'],
                'countries_plz' => ['country_code'],
            ];
            $tables = $db->getTableList();
            foreach ($references as $suffix => $fields) {
                $table = $db->getPrefix() . 'sportsmanagement_' . $suffix;
                if (!in_array($table, $tables, true)) {
                    continue;
                }
                $columns = $db->getTableColumns($table);
                foreach ($fields as $field) {
                    $code = $field === 'country_code' ? $alpha2 : $alpha3;
                    if ($code === '' || !array_key_exists($field, $columns)) {
                        continue;
                    }
                    $query = $db->createQuery()
                        ->select('1')
                        ->from($db->quoteName($table))
                        ->where($db->quoteName($field) . ' = :countryCode')
                        ->bind(':countryCode', $code, ParameterType::STRING);
                    $db->setQuery($query, 0, 1);
                    if ($db->loadResult()) {
                        $this->setError(Text::_('COM_SPORTSMANAGEMENT_COUNTRY_IN_USE'));
                        return false;
                    }
                }
            }

            return parent::delete($id);
        } catch (\Throwable $e) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_FAILED'));
            return false;
        }
    }
}
