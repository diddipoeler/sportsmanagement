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
use RuntimeException;

/** Resolve and create sport types on the active import target without caching mutable rows. */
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

    /**
     * Resolve an explicitly selected sport type and mark it as existing.
     * Project imports additionally require the returned identifier to match
     * the requested identifier exactly, preserving their stricter validation.
     * @param int $id Selected target identifier.
     * @param bool $project Whether project-specific validation applies.
     * @return object Existing sport type with created set to false.
     * @throws RuntimeException If the selected record is missing or invalid.
     */
    public function requireSportType(int $id, bool $project = false): object
    {
        $row = $this->findSportTypeById($id);

        if ($row === null) {
            throw new RuntimeException('Selected sports type was not found.', 404);
        }

        $actualId = XmlImportIdentifier::positiveId($row->id ?? null);

        if ($project ? $actualId !== $id : $actualId <= 0) {
            throw new RuntimeException($project
                ? 'Selected project reference returned an invalid database ID.'
                : 'Existing sports type has no valid database ID.', 500);
        }

        $row->created = false;

        return $row;
    }

    /**
     * Reuse a sport type with the prepared name or insert a new record.
     * Validate the generated identifier and propagate database failures to
     * the enclosing import transaction. The caller validates the input name.
     * @param string $name Prepared sport type name.
     * @param bool $project Whether project-specific error messages apply.
     * @return object Sport type with its database ID and creation flag.
     * @throws RuntimeException If a required identifier or write is invalid.
     */
    public function findOrCreate(string $name, bool $project = false): object
    {
        $row = $this->findSportTypeByName($name);

        if ($row !== null) {
            if (XmlImportIdentifier::positiveId($row->id ?? null) <= 0) {
                throw new RuntimeException($project
                    ? 'Existing project reference has no valid database ID.'
                    : 'Existing sports type has no valid database ID.', 500);
            }

            $row->created = false;

            return $row;
        }

        $row = (object) ['name' => $name];

        if (!$this->database->insertObject('#__sportsmanagement_sports_type', $row)) {
            throw new RuntimeException(($project
                ? 'Unable to store project sports type: '
                : 'Unable to store sports type: ') . $name, 500);
        }

        $row->id = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($row->id <= 0) {
            throw new RuntimeException($project
                ? 'Imported project reference has no database ID.'
                : 'Imported sports type has no database ID.', 500);
        }

        $row->created = true;

        return $row;
    }
}
