<?php
/**
 * Shared reference validation for SportsManagement XML exports.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Validate exported relations independently of Joomla MVC, HTTP and SQL.
 */
final class XmlExportReferenceValidator
{
    /**
     * Extract unique positive identifiers from database records in source order.
     * Ignore malformed identifiers and non-record values.
     * @param string $field Identifier column.
     * @param array $rows Exported database records.
     * @return list<int> Normalised identifiers.
     */
    public static function identifiers(string $field, array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = XmlImportIdentifier::positiveId($row[$field] ?? null);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Verify that every required source reference resolves to an exported record.
     * Optional null, empty and zero values are accepted; malformed references
     * and missing destination records abort the export with a controlled error.
     * @param array $rows Source records.
     * @param string $field Foreign key column.
     * @param array $targets Exported destination records.
     * @param bool $optional Whether an absent reference is permitted.
     * @param string $label Trusted XML record type for error reporting.
     * @return void
     * @throws \RuntimeException When a source record or reference is invalid.
     */
    public static function validate(array $rows, string $field, array $targets, bool $optional, string $label): void
    {
        $ids = array_fill_keys(self::identifiers('id', $targets), true);
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \RuntimeException('Invalid XML export record: ' . $label, 500);
            }
            $value = $row[$field] ?? null;
            if ($optional && XmlImportIdentifier::isAbsentId($value)) {
                continue;
            }
            $id = XmlImportIdentifier::positiveId($value);
            if (!$id || !isset($ids[$id])) {
                throw new \RuntimeException('Unresolved XML export reference: ' . $label . '.' . $field, 500);
            }
        }
    }
}
