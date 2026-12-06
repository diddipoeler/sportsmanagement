<?php
/**
 * Validate SportsManagement season references on the active database.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class SeasonReferenceHelper
{
    /**
     * Ensure that every selected season exists on the supplied connection.
     *
     * Callers pass their validated positive integer IDs, never raw request
     * strings. Use bounded, parameterised lookups rather than one query per
     * season. Empty selections do not access the database. A missing season
     * or failed query stops the caller before association writes.
     *
     * @param DatabaseInterface $db Active SportsManagement model database.
     * @param array<int,int> $ids Selected positive season identifiers.
     * @return void
     * @throws \InvalidArgumentException If a reference is malformed or absent.
     * @throws \RuntimeException If the query returns an invalid result.
     */
    public static function assertExisting(DatabaseInterface $db, array $ids): void
    {
        if (!$ids) {
            return;
        }

        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || $id > 2147483647) {
                throw new \InvalidArgumentException('Invalid season reference.');
            }
        }

        foreach (array_chunk(array_values(array_unique($ids)), 250) as $chunk) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_season'))
                ->whereIn($db->quoteName('id'), $chunk, ParameterType::INTEGER);

            $db->setQuery($query);
            $found = $db->loadColumn();

            if (!is_array($found)) {
                throw new \RuntimeException('Season reference lookup failed.');
            }

            $foundIds = [];

            foreach ($found as $value) {
                // SQL drivers may return integer columns as decimal strings.
                if (is_int($value) || (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1)) {
                    $foundIds[] = (int) $value;
                }
            }

            if (array_diff($chunk, $foundIds)) {
                throw new \InvalidArgumentException('Selected season does not exist.');
            }
        }
    }
}
