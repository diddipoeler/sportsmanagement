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
     * Filter external XML properties against installed columns, excluding source
     * identifiers and nested values. By default retain the historical string
     * conversion; specialised project writers may preserve scalar types and
     * supply additional field exclusions. Null values remain unchanged.
     *
     * @param object $source Parsed external record.
     * @param array<string,mixed> $columns Installed target table columns.
     * @param list<string> $excluded Additional source fields to discard.
     * @param bool $stringify Whether to convert non-null scalars to strings.
     * @return object Filtered values compatible with the target schema.
     */
    public static function filterSourceFields(
        object $source,
        array $columns,
        array $excluded = [],
        bool $stringify = true
    ): object {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            $field = (string) $field;

            if ($field === 'id' || in_array($field, $excluded, true)
                || !array_key_exists($field, $columns)
                || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            $row->{$field} = $stringify && $value !== null ? (string) $value : $value;
        }

        return $row;
    }

    /**
     * Restrict a prepared record to columns supported by the installed schema.
     * Reuses the initial column metadata to drop temporary importer and geocoder
     * properties that are not defined on the destination target table.
     *
     * @param object $source Prepared database row.
     * @param array<string,mixed> $columns Installed target table columns.
     * @return object Prepared data with supported database fields only.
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
