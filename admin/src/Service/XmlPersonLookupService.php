<?php
/**
 * Shared Joomla 5/6 person identity lookup for XML imports.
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

/** Resolve person identities on the authorised import database. */
final class XmlPersonLookupService
{
    /**
     * Retain the same target database connection as the calling importer.
     * @param DatabaseInterface $database Active target database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Load a local person record by a bound identifier during XML import.
     * Selects name, nickname and birthday details so the importer can reuse the chosen person and report their identity.
     *
     * @param int $id Local person identifier.
     * @return object|null Matching person identity, or null.
     */
    public function findById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('lastname'),
                $this->database->quoteName('firstname'),
                $this->database->quoteName('nickname'),
                $this->database->quoteName('birthday'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_person'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Look up an existing person using name, nickname and birth date.
     * Uses a combined bound query to prevent duplicate person creation across repeated imports when all identifying fields match.
     *
     * @param string $lastname Person's family name.
     * @param string $firstname Person's given name.
     * @param string $nickname Optional nickname.
     * @param string $birthday Birth date in the import format.
     * @return object|null Existing person with matching identity, or null.
     */
    public function findByIdentity(
        string $lastname,
        string $firstname,
        string $nickname,
        string $birthday
    ): ?object {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('lastname'),
                $this->database->quoteName('firstname'),
                $this->database->quoteName('nickname'),
                $this->database->quoteName('birthday'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_person'))
            ->where($this->database->quoteName('lastname') . ' = :lastname')
            ->where($this->database->quoteName('firstname') . ' = :firstname')
            ->where($this->database->quoteName('nickname') . ' = :nickname')
            ->where($this->database->quoteName('birthday') . ' = :birthday')
            ->bind(':lastname', $lastname, ParameterType::STRING)
            ->bind(':firstname', $firstname, ParameterType::STRING)
            ->bind(':nickname', $nickname, ParameterType::STRING)
            ->bind(':birthday', $birthday, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

}
