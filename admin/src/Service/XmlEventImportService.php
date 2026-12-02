<?php
/**
 * Joomla 5/6 event XML import service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Native writer for EventType XML rows.
 *
 * It is used directly by standalone imports and by the project pre-resolution
 * layer. Dependent project event relationships remain in the legacy writer.
 */
final class XmlEventImportService
{
    /**
     * Initialise the standalone event-type XML writer with the target database connection.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Resolve the selected or newly requested sport type and process the imported event definitions. Reuse explicitly selected or name-matched existing records, create only rows selected in the import form and return escaped status reports.
     * @param array<string,mixed> $post Import form selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<string,string> Sport type and event import reports.
     * @throws RuntimeException If a required sport type cannot be resolved or an insertion fails.
     */
    public function import(array $post, array $parsedData): array
    {
        $sportType = $this->resolveSportType($post);
        $sportTypeId = XmlImportIdentifier::positiveId($sportType->id ?? null);
        $sportTypeName = $this->escape((string) $sportType->name);
        $sportTypeMessage = !empty($sportType->created)
            ? '<span style="color:green">Created new sportstype data: </span><strong>' . $sportTypeName . '</strong><br />'
            : '<span style="color:orange">Using existing sportstype data: </span><strong>' . $sportTypeName . '</strong><br />';

        $eventMessage = '';
        $columns = null;
        $events = array_values((array) ($parsedData['event'] ?? []));

        foreach ($events as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $rawDatabaseId = $post['dbEventID_' . $key] ?? null;
            $databaseEventId = XmlImportIdentifier::positiveId($rawDatabaseId);

            if ($databaseEventId <= 0 && !XmlImportIdentifier::isAbsentId($rawDatabaseId)) {
                continue;
            }

            if ($databaseEventId > 0) {
                $existing = $this->findEventById($databaseEventId);

                if ($existing !== null) {
                    $eventMessage .= '<span style="color:orange">Using existing event data: </span><strong>'
                        . $this->escape((string) $existing->name) . '</strong><br />';
                }

                continue;
            }

            // Disabled form controls are not submitted. The historical form
            // enables eventID_* only for rows selected for creation.
            if (!array_key_exists('eventID_' . $key, $post)) {
                continue;
            }

            $rawName = $post['eventName_' . $key] ?? ($source->name ?? '');
            $eventName = is_scalar($rawName) ? trim((string) $rawName) : '';

            if ($eventName === '' || !mb_check_encoding($eventName, 'UTF-8')) {
                continue;
            }

            $existing = $this->findEventByName($eventName);

            if ($existing !== null) {
                $eventMessage .= '<span style="color:orange">Using existing eventtype data: </span><strong>'
                    . $this->escape((string) $existing->name) . '</strong><br />';
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_eventtype');
            $event = $this->copyTableFields($source, $columns);
            $event->name = $eventName;
            $event->sports_type_id = $sportTypeId;
            $event->alias = OutputFilter::stringURLSafe($eventName);

            XmlImportPicturePath::normaliseFields($event, ['icon']);

            if (!$this->database->insertObject('#__sportsmanagement_eventtype', $event)) {
                throw new RuntimeException('Unable to store imported event type: ' . $eventName, 500);
            }

            $eventMessage .= '<span style="color:green">Created new eventtype data: </span><strong>'
                . $this->escape($eventName) . '</strong><br />';
        }

        return [
            'Importing sports type data:' => $sportTypeMessage,
            'Importing event data:' => $eventMessage,
        ];
    }

    /**
     * Resolve the selected sport type by identifier or trim and look up the requested new sport type by name. Insert a missing type and mark whether the returned record was created during this import.
     * @param array<string,mixed> $post Import form selections.
     * @return object Sport type record with creation status.
     * @throws RuntimeException If the selection is invalid or insertion fails.
     */
    private function resolveSportType(array $post): object
    {
        $rawSportTypeId = $post['sportstype'] ?? null;
        $sportTypeId = XmlImportIdentifier::positiveId($rawSportTypeId);

        if ($sportTypeId <= 0 && !XmlImportIdentifier::isAbsentId($rawSportTypeId)) {
            throw new RuntimeException('Invalid sports type selection.', 400);
        }

        if ($sportTypeId > 0) {
            $sportType = $this->findSportTypeById($sportTypeId);

            if ($sportType === null) {
                throw new RuntimeException('Selected sports type was not found.', 404);
            }

            if (XmlImportIdentifier::positiveId($sportType->id ?? null) <= 0) {
                throw new RuntimeException('Existing sports type has no valid database ID.', 500);
            }

            $sportType->created = false;

            return $sportType;
        }

        $rawName = $post['sportstypeNew'] ?? '';
        $sportTypeName = is_scalar($rawName) ? trim((string) $rawName) : '';
        $sportTypeName = mb_check_encoding($sportTypeName, 'UTF-8') ? mb_strcut($sportTypeName, 0, 25, 'UTF-8') : '';

        if ($sportTypeName === '') {
            throw new RuntimeException('Missing sports type for event import.', 400);
        }

        $sportType = $this->findSportTypeByName($sportTypeName);

        if ($sportType !== null) {
            if (XmlImportIdentifier::positiveId($sportType->id ?? null) <= 0) {
                throw new RuntimeException('Existing sports type has no valid database ID.', 500);
            }

            $sportType->created = false;

            return $sportType;
        }

        $row = (object) ['name' => $sportTypeName];

        if (!$this->database->insertObject('#__sportsmanagement_sports_type', $row)) {
            throw new RuntimeException('Unable to store sports type: ' . $sportTypeName, 500);
        }

        $row->id = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($row->id <= 0) {
            throw new RuntimeException('Imported sports type has no database ID.', 500);
        }
        $row->created = true;

        return $row;
    }

    /**
     * Retrieve an existing sport type's identifier and name using its bound primary key.
     * @param int $id Sport type identifier.
     * @return object|null Matching sport type or null.
     */
    private function findSportTypeById(int $id): ?object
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
    private function findSportTypeByName(string $name): ?object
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
     * Retrieve an existing event type's identifier and name using its bound primary key.
     * @param int $id Event type identifier.
     * @return object|null Matching event type or null.
     */
    private function findEventById(int $id): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_eventtype'))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find the first event type with the supplied name across the event-type table, independently of sport type.
     * @param string $name Event type name.
     * @return object|null Matching event type or null.
     */
    private function findEventByName(string $name): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_eventtype'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Copy supported scalar event fields using the current import's installed column metadata.
     * Exclude foreign primary keys and nested values before converting copied scalars to strings.
     * @param object $source Imported XML record.
     * @param array<string,mixed> $columns Installed event table columns.
     * @return object Filtered insert record.
     */
    private function copyTableFields(object $source, array $columns): object
    {
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            $field = (string) $field;

            if ($field === 'id' || !array_key_exists($field, $columns) || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            $row->{$field} = (string) $value;
        }

        return $row;
    }

    /**
     * Escape report values for HTML output using UTF-8 and both quote types.
     * @param string $value Raw report value.
     * @return string HTML-escaped value.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
