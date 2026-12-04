<?php
/**
 * Shared schema-aware field filtering for Joomla 5/6 XML imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Keep imported and prepared values compatible with the installed target schema. */
final class XmlImportFieldFilter
{
    /**
     * Retain XML person properties that exist in the local Joomla database schema.
     * Reuses the current import's schema metadata. Strips unknown fields, nested values
     * and source IDs, converts scalars to strings and preserves null.
     *
     * @param object $source Parsed external person record.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Imported values that can be written to local columns.
     */
    public static function filterSourceFields(object $source, array $columns): object
    {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            $field = (string) $field;

            if ($field === 'id' || !array_key_exists($field, $columns) || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            $row->{$field} = is_scalar($value) ? (string) $value : $value;
        }

        return $row;
    }

    /**
     * Restrict a prepared person to columns supported by the installed schema.
     * Reuses the initial column metadata to drop temporary importer and geocoder
     * properties that are not defined on the destination person table.
     *
     * @param object $source Prepared person row.
     * @param array<string,mixed> $columns Installed person table columns.
     * @return object Person data with supported database fields only.
     */
    public static function filterTableFields(object $source, array $columns): object
    {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            if (array_key_exists((string) $field, $columns)) {
                $row->{$field} = $value;
            }
        }

        return $row;
    }
}
