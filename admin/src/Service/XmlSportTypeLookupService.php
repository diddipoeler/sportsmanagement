<?php
/**
 * Shared sport type lookups for Joomla 5/6 XML imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Read sport types from the active import target without caching mutable rows. */
final class XmlSportTypeLookupService
{
    /**
     * Use the same target database connection as the calling XML writer.
     * @param DatabaseInterface $database Active import target connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Retrieve an existing sport type's identifier and name using its bound primary key.
     * @param int $id Sport type identifier.
     * @return object|null Matching sport type or null.
     */
    public function findSportTypeById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_sports_type'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Retrieve the first sport type matching the supplied name using a bound query parameter.
     * @param string $name Sport type name.
     * @return object|null Matching sport type or null.
     */
    public function findSportTypeByName(string $name): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_sports_type'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }
}
