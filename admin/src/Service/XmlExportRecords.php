<?php
/**
 * Native record factory for historical SportsManagement JLG interchange.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

/**
 * Prepare typed record collections for the shared native XML serializer.
 */
final class XmlExportRecords
{
    /**
     * Build the historical import-converter version record.
     *
     * Preserve the JLG interchange routine identifier and site label.
     *
     * @return array Export version record.
     */
    public static function version(): array
    {
        $siteName = Factory::getContainer()->get(Registry::class)->get('sitename');

        return [[
            'exportRoutine' => '2010-09-23 15:00:00',
            'exportDate' => date('Y-m-d'),
            'exportTime' => date('H:i:s'),
            'exportSystem' => $siteName,
            'object' => 'SportsManagementVersion',
        ]];
    }

    /**
     * Build a single record, retaining the historical empty-result sentinel.
     *
     * @param mixed $row Source record.
     * @param string $object JLG record type.
     * @return array|false Export records or false for missing data.
     */
    public static function single(mixed $row, string $object): array|false
    {
        return $row ? self::multiple([$row], $object) : false;
    }

    /**
     * Convert rows in source order and mark the first with the JLG object type.
     *
     * @param mixed $rows Iterable source records.
     * @param string $object JLG record type.
     * @return array|false Export records or false for missing data.
     */
    public static function multiple(mixed $rows, string $object): array|false
    {
        if (!is_iterable($rows)) {
            return false;
        }

        $records = [];
        foreach ($rows as $row) {
            if (is_object($row)) {
                $records[] = ArrayHelper::fromObject($row);
            } elseif (is_array($row)) {
                $records[] = $row;
            }
        }

        if ($records === []) {
            return false;
        }

        $records[0]['object'] = $object;

        return $records;
    }
}
