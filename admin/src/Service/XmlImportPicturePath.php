<?php
/**
 * Shared insert-time image path normalization for XML import writers.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Normalize historical image references without accessing the database. */
final class XmlImportPicturePath
{
    /**
     * Replace the historical component name in a newly imported image path.
     * Preserve empty strings and paths without the historical component name.
     * @param string $path Imported picture or icon path.
     * @return string Normalized path.
     */
    public static function normalise(string $path): string
    {
        return str_replace('com_joomleague', 'com_sportsmanagement', $path);
    }

    /**
     * Normalize only the named string fields on a prepared insert record.
     * Leave missing, null and non-string fields unchanged. The caller must
     * only supply newly created rows, never existing shared records.
     * @param object $row Prepared insert record.
     * @param list<string> $fields Trusted image field names.
     * @return void
     */
    public static function normaliseFields(object $row, array $fields): void
    {
        foreach ($fields as $field) {
            if (is_string($row->{$field} ?? null)) {
                $row->{$field} = self::normalise($row->{$field});
            }
        }
    }
}
