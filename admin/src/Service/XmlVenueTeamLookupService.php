<?php
/**
 * Shared Joomla 5/6 club, team and venue lookups for XML imports.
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

/** Resolve existing clubs, teams and venues using the import target connection. */
final class XmlVenueTeamLookupService
{
    /**
     * Retain the authorised target connection for every lookup. Do not cache
     * results because the importer may insert or update records between queries.
     * @param DatabaseInterface $database Active target database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Load a club using its selected local identifier.
     * Uses a bound numeric database ID to check a club explicitly chosen by the administrator.
     *
     * @param int $id Local SportsManagement club ID.
     * @return object|null Club details including name and country, or null.
     */
    public function findClubById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
                $this->database->quoteName('country'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_club'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find a destination club matching both its name and country.
     * Binds club identifiers to reuse a previously imported club instead of creating duplicate local records.
     *
     * @param string $name Club name.
     * @param string $country Normalised country code.
     * @return object|null Existing matching club, or null.
     */
    public function findClubByNameAndCountry(string $name, string $country): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
                $this->database->quoteName('country'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_club'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->where($this->database->quoteName('country') . ' = :country')
            ->bind(':name', $name, ParameterType::STRING)
            ->bind(':country', $country, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Load a stored team by its local database identifier.
     * Retrieves the team's identity, names, club association and information for existing-record reuse.
     *
     * @param int $id Local team database ID.
     * @return object|null Matching existing team, or null.
     */
    public function findTeamById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
                $this->database->quoteName('short_name'),
                $this->database->quoteName('middle_name'),
                $this->database->quoteName('info'),
                $this->database->quoteName('club_id'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_team'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Look up a duplicate team by name, middle name and descriptive information.
     * Uses a bound combination of fields from the import to avoid inserting a team already present under the same identity.
     *
     * @param string $name Imported full team name.
     * @param string $middleName Normalised middle team name.
     * @param string $info Additional team identity information.
     * @return object|null Matching local team, or null.
     */
    public function findTeamByIdentity(string $name, string $middleName, string $info): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
                $this->database->quoteName('short_name'),
                $this->database->quoteName('middle_name'),
                $this->database->quoteName('info'),
                $this->database->quoteName('club_id'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_team'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->where($this->database->quoteName('middle_name') . ' = :middleName')
            ->where($this->database->quoteName('info') . ' = :info')
            ->bind(':name', $name, ParameterType::STRING)
            ->bind(':middleName', $middleName, ParameterType::STRING)
            ->bind(':info', $info, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find a local playground matching its XML display name.
     * Uses a bound name query to build a safe venue-ID mapping when the administrator has not selected an explicit existing playground.
     *
     * @param string $name Imported playground name.
     * @return object|null Existing playground ID and name, or null.
     */
    public function findPlaygroundByName(string $name): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_playground'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find an existing venue by its bound primary key and return its identifier and name for reuse reporting.
     * @param int $id Venue identifier.
     * @return object|null Matching venue or null.
     */
    public function findPlaygroundById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_playground'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }
}
