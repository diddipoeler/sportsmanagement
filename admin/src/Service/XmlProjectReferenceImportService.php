<?php
/**
 * Joomla 5/6 native resolver for early project XML import data.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Resolves independent project rows before the remaining legacy ID graph runs.
 *
 * Project steps 1-14 are written natively. Their real database IDs are written
 * back into the historical form fields so the legacy importer can keep building
 * its conversion maps for the still-dependent project objects.
 */
final class XmlProjectReferenceImportService
{
    /**
     * Initialise the reference importer with the database connection used by the native project import stages.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Validate the project import context and execute the requested cumulative import stages 1 through 14. Resolve sport, league and season references, delegate related entity imports and write the resolved identifiers back into the historical form fields for subsequent processing.
     * @param array<string,mixed> $post Submitted import selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param string $step Last import stage to execute.
     * @param int $importProjectId Existing import project identifier when applicable.
     * @return array{post:array<string,mixed>,messages:list<string>,projectId:?int} Prepared selections, reference messages and resolved project identifier.
     */
    public function prepare(
        array $post,
        array $parsedData,
        string $step,
        int $importProjectId = 0
    ): array {
        foreach (['sportstype', 'league', 'season', 'agegroup_id', 'admin', 'editor', 'copyTemplate'] as $field) {
            $value = $post[$field] ?? null;

            if (XmlImportIdentifier::positiveId($value) <= 0 && !XmlImportIdentifier::isAbsentId($value)) {
                throw new RuntimeException('Invalid project reference: ' . $field, 400);
            }
        }

        foreach ($post as $field => $value) {
            if (is_string($field) && preg_match('/^db(?:Event|Statistic)ID_[0-9]+$/D', $field) === 1
                && XmlImportIdentifier::positiveId($value) <= 0 && !XmlImportIdentifier::isAbsentId($value)) {
                throw new RuntimeException('Invalid project reference: ' . $field, 400);
            }
        }

        $this->validateProject($post, $parsedData);

        $messages = [];
        $projectId = null;
        $sportTypeId = XmlImportIdentifier::positiveId($post['sportstype'] ?? null);

        if (version_compare($step, '1', 'ge')) {
            $sportType = $this->resolveSportsType($post);
            $sportTypeId = XmlImportIdentifier::positiveId($sportType->id ?? null);
            $post['sportstype'] = $sportTypeId;
            $post['sportstypeNew'] = '';
            $messages[] = $this->message('sportstype', (string) $sportType->name, (bool) $sportType->created);
        }

        if (version_compare($step, '2', 'ge')) {
            if ($sportTypeId <= 0) {
                throw new RuntimeException('Missing sports type for project XML import.', 400);
            }

            $league = $this->resolveLeague($post, $parsedData, $sportTypeId);
            $post['league'] = XmlImportIdentifier::positiveId($league->id ?? null);
            $post['leagueNew'] = '';
            $messages[] = $this->message('league', (string) $league->name, (bool) $league->created);
        }

        if (version_compare($step, '3', 'ge')) {
            $season = $this->resolveSeason($post);
            $post['season'] = XmlImportIdentifier::positiveId($season->id ?? null);
            $post['seasonNew'] = '';
            $messages[] = $this->message('season', (string) $season->name, (bool) $season->created);
        }

        if (version_compare($step, '4', 'ge')) {
            (new XmlEventImportService($this->database))->import($post, $parsedData);
            $post = $this->promoteEventIds($post, $parsedData);
        }

        if (version_compare($step, '5', 'ge')) {
            (new XmlStatisticImportService($this->database))->import($post, $parsedData);
            $post = $this->promoteStatisticIds($post, $parsedData);
        }

        if (version_compare($step, '6', 'ge')) {
            $positionService = new XmlPositionImportService($this->database);
            $post = $positionService->prepareProjectParents($post, $parsedData);

            if (version_compare($step, '7', 'ge')) {
                $post = $positionService->prepareProjectPositions($post, $parsedData);
            }
        }

        if (version_compare($step, '8', 'ge')) {
            (new XmlPositionEventTypeImportService($this->database))->import($post, $parsedData);
        }

        if (version_compare($step, '9', 'ge')) {
            $post = (new XmlProjectVenueTeamImportService($this->database))->prepare(
                $post,
                $parsedData,
                $step
            );
        }

        if (version_compare($step, '13', 'ge')) {
            $post = (new XmlProjectPersonImportService($this->database))->prepare($post, $parsedData);
        }

        if (version_compare($step, '14', 'ge')) {
            $projectId = (new XmlProjectCoreImportService($this->database))->import(
                $post,
                $parsedData,
                $importProjectId
            );
        }

        return [
            'post' => $post,
            'messages' => $messages,
            'projectId' => $projectId,
        ];
    }

    /**
     * Validate the project object and normalise the name exactly as the core writer does.
     * Reject empty or non-scalar names before any reference records are inserted.
     *
     * @param array<string, mixed> $post Submitted import selections.
     * @param array<string, mixed> $parsedData Parsed XML collections.
     * @return void
     * @throws RuntimeException If the name or project object is invalid or the name exists.
     */
    private function validateProject(array $post, array $parsedData): void
    {
        if (!isset($post['name']) || !is_scalar($post['name'])) {
            throw new RuntimeException('Missing projectname', 400);
        }

        if (!isset($parsedData['project']) || !is_object($parsedData['project'])) {
            throw new RuntimeException('Project object is missing inside import file.', 400);
        }

        $projectName = XmlProjectCoreImportService::normaliseProjectName($post['name']);

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_project'))
            ->where($this->database->quoteName('name') . ' = :projectName')
            ->bind(':projectName', $projectName, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        if ($this->database->loadResult() !== null) {
            throw new RuntimeException('Projectname already exists', 409);
        }
    }

    /**
     * Reuse a selected sport type or find one by its truncated submitted name. Insert a missing type and indicate whether it was created during this import.
     * @param array<string,mixed> $post Import form selections.
     * @return object Sport type record with creation status.
     * @throws RuntimeException If the selection is invalid or the write fails.
     */
    private function resolveSportsType(array $post): object
    {
        $id = XmlImportIdentifier::positiveId($post['sportstype'] ?? null);

        if ($id > 0) {
            return $this->requireById('#__sportsmanagement_sports_type', $id, 'sports type');
        }

        $name = $this->normaliseReferenceName($post['sportstypeNew'] ?? null, 25, 'sports type');

        $existing = $this->findByName('#__sportsmanagement_sports_type', $name);

        if ($existing !== null) {
            if (XmlImportIdentifier::positiveId($existing->id ?? null) <= 0) {
                throw new RuntimeException('Existing project reference has no valid database ID.', 500);
            }

            $existing->created = false;

            return $existing;
        }

        $row = (object) ['name' => $name];

        if (!$this->database->insertObject('#__sportsmanagement_sports_type', $row)) {
            throw new RuntimeException('Unable to store project sports type: ' . $name, 500);
        }

        $row->id = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($row->id <= 0) {
            throw new RuntimeException('Imported project reference has no database ID.', 500);
        }
        $row->created = true;

        return $row;
    }

    /**
     * Resolve an explicitly selected league or reuse a matching name. Create a missing league with generated aliases, sport and age-group associations, source country and the configured placeholder image, retaining only supported database fields.
     * @param array<string,mixed> $post Import form selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param int $sportTypeId Resolved sport type identifier.
     * @return object League record with creation status.
     * @throws RuntimeException If the selection is invalid or insertion fails.
     */
    private function resolveLeague(array $post, array $parsedData, int $sportTypeId): object
    {
        $id = XmlImportIdentifier::positiveId($post['league'] ?? null);

        if ($id > 0) {
            return $this->requireById('#__sportsmanagement_league', $id, 'league');
        }

        $name = $this->normaliseReferenceName($post['leagueNew'] ?? null, 75, 'league');

        $leagueName = mb_strcut($name, 0, 74, 'UTF-8');
        $existing = $this->findByName('#__sportsmanagement_league', $leagueName);

        if ($existing !== null) {
            if (XmlImportIdentifier::positiveId($existing->id ?? null) <= 0) {
                throw new RuntimeException('Existing project reference has no valid database ID.', 500);
            }

            $existing->created = false;

            return $existing;
        }

        $slug = OutputFilter::stringURLSafe($name);
        $source = isset($parsedData['league']) && is_object($parsedData['league'])
            ? $parsedData['league']
            : null;
        $row = (object) [
            'name' => $leagueName,
            'alias' => mb_strcut($slug, 0, 74, 'UTF-8'),
            'short_name' => mb_strcut($slug, 0, 14, 'UTF-8'),
            'middle_name' => mb_strcut($slug, 0, 24, 'UTF-8'),
            'country' => trim((string) ($source->country ?? '')),
            'sports_type_id' => $sportTypeId,
            'agegroup_id' => XmlImportIdentifier::positiveId($post['agegroup_id'] ?? null),
            'picture' => (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_logo_big', ''),
        ];
        $row = $this->filterTableFields($row, '#__sportsmanagement_league');

        if (!$this->database->insertObject('#__sportsmanagement_league', $row)) {
            throw new RuntimeException('Unable to store project league: ' . $leagueName, 500);
        }

        $row->id = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($row->id <= 0) {
            throw new RuntimeException('Imported project reference has no database ID.', 500);
        }
        $row->name = $leagueName;
        $row->created = true;

        return $row;
    }

    /**
     * Reuse a selected season or look up the submitted new season name. Insert a missing season with its generated alias and record whether it was newly created.
     * @param array<string,mixed> $post Import form selections.
     * @return object Season record with creation status.
     * @throws RuntimeException If the selection is invalid or insertion fails.
     */
    private function resolveSeason(array $post): object
    {
        $id = XmlImportIdentifier::positiveId($post['season'] ?? null);

        if ($id > 0) {
            return $this->requireById('#__sportsmanagement_season', $id, 'season');
        }

        $name = $this->normaliseReferenceName($post['seasonNew'] ?? null, 75, 'season');

        $existing = $this->findByName('#__sportsmanagement_season', $name);

        if ($existing !== null) {
            if (XmlImportIdentifier::positiveId($existing->id ?? null) <= 0) {
                throw new RuntimeException('Existing project reference has no valid database ID.', 500);
            }

            $existing->created = false;

            return $existing;
        }

        $row = (object) [
            'name' => $name,
            'alias' => OutputFilter::stringURLSafe($name),
        ];
        $row = $this->filterTableFields($row, '#__sportsmanagement_season');

        if (!$this->database->insertObject('#__sportsmanagement_season', $row)) {
            throw new RuntimeException('Unable to store project season: ' . $name, 500);
        }

        $row->id = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($row->id <= 0) {
            throw new RuntimeException('Imported project reference has no database ID.', 500);
        }
        $row->name = $name;
        $row->created = true;

        return $row;
    }

    /**
     * Validate a new master-data name and preserve its historical byte limit.
     * Reject non-scalar or malformed UTF-8 input before looking up or writing
     * the reference, and never split a multibyte character at the boundary.
     * @param mixed $value Submitted reference name.
     * @param int $limit Maximum permitted byte length.
     * @param string $label Internal reference type for validation errors.
     * @return string Valid UTF-8 reference name.
     * @throws RuntimeException If the reference name is missing or invalid.
     */
    private function normaliseReferenceName(mixed $value, int $limit, string $label): string
    {
        if (!is_scalar($value)) {
            throw new RuntimeException('Missing ' . $label . ' for project XML import.', 400);
        }

        $name = trim((string) $value);

        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
            throw new RuntimeException('Missing or invalid ' . $label . ' for project XML import.', 400);
        }

        return mb_strcut($name, 0, $limit, 'UTF-8');
    }

    /**
     * Validate selected event identifiers and resolve newly prepared event records by name. Replace creation flags with database identifiers so subsequent legacy stages can reuse the records.
     * @param array<string,mixed> $post Import selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<string,mixed> Updated import selections.
     * @throws RuntimeException If a required event reference cannot be resolved.
     */
    private function promoteEventIds(array $post, array $parsedData): array
    {
        $verifiedIds = [];
        foreach (array_values((array) ($parsedData['event'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $field = 'dbEventID_' . $key;
            $databaseId = XmlImportIdentifier::positiveId($post[$field] ?? null);

            if ($databaseId > 0) {
                if (!isset($verifiedIds[$databaseId])) {
                    $this->requireById('#__sportsmanagement_eventtype', $databaseId, 'event type');
                    $verifiedIds[$databaseId] = true;
                }
                continue;
            }

            if (!array_key_exists('eventID_' . $key, $post)) {
                continue;
            }

            $rawName = $post['eventName_' . $key] ?? ($source->name ?? '');
            $name = is_scalar($rawName) ? trim((string) $rawName) : '';

            if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
                throw new RuntimeException('Missing event name for project XML import.', 400);
            }

            $event = $this->findByName('#__sportsmanagement_eventtype', $name);

            if ($event === null) {
                throw new RuntimeException('Prepared project event type was not found: ' . $name, 500);
            }

            $post[$field] = XmlImportIdentifier::positiveId($event->id ?? null);

            if ($post[$field] <= 0) {
                throw new RuntimeException('Prepared project reference has no valid database ID.', 500);
            }
            unset($post['eventID_' . $key]);
        }

        return $post;
    }

    /**
     * Validate selected statistic identifiers once per promotion pass and resolve newly prepared statistics by name and class. Replace creation flags with the corresponding database identifiers.
     * @param array<string,mixed> $post Import selections.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @return array<string,mixed> Updated import selections.
     * @throws RuntimeException If a required statistic reference cannot be resolved.
     */
    private function promoteStatisticIds(array $post, array $parsedData): array
    {
        $verifiedIds = [];
        foreach (array_values((array) ($parsedData['statistic'] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $field = 'dbStatisticID_' . $key;
            $databaseId = XmlImportIdentifier::positiveId($post[$field] ?? null);

            if ($databaseId > 0) {
                if (!isset($verifiedIds[$databaseId])) {
                    $this->requireById('#__sportsmanagement_statistic', $databaseId, 'statistic');
                    $verifiedIds[$databaseId] = true;
                }
                continue;
            }

            if (!array_key_exists('statisticID_' . $key, $post)) {
                continue;
            }

            $rawName = $post['statisticName_' . $key] ?? ($source->name ?? '');
            $name = is_scalar($rawName) ? trim((string) $rawName) : '';
            $class = trim((string) ($source->class ?? ''));

            if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
                throw new RuntimeException('Missing statistic name for project XML import.', 400);
            }

            $statistic = $this->findStatisticByNameAndClass($name, $class);

            if ($statistic === null) {
                throw new RuntimeException('Prepared project statistic was not found: ' . $name, 500);
            }

            $post[$field] = XmlImportIdentifier::positiveId($statistic->id ?? null);

            if ($post[$field] <= 0) {
                throw new RuntimeException('Prepared project reference has no valid database ID.', 500);
            }
            unset($post['statisticID_' . $key]);
        }

        return $post;
    }

    /**
     * Retrieve a reference record from the specified table using a bound identifier and mark it as an existing record.
     * @param string $table Reference table name.
     * @param int $id Selected identifier.
     * @param string $label Reference type for error reporting.
     * @return object Existing reference record.
     * @throws RuntimeException If the selected reference is missing.
     */
    private function requireById(string $table, int $id, string $label): object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName($table))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);
        $row = $this->database->loadObject();

        if (!$row) {
            throw new RuntimeException('Selected ' . $label . ' was not found.', 404);
        }

        if (XmlImportIdentifier::positiveId($row->id ?? null) !== $id) {
            throw new RuntimeException('Selected project reference returned an invalid database ID.', 500);
        }

        $row->created = false;

        return $row;
    }

    /**
     * Find the first reference record matching the supplied name in the specified table using a bound query parameter.
     * @param string $table Reference table name.
     * @param string $name Reference name.
     * @return object|null Matching reference or null.
     */
    private function findByName(string $table, string $name): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName($table))
            ->where($this->database->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Find a statistic matching both its name and class using bound query parameters.
     * @param string $name Statistic name.
     * @param string $class Statistic class.
     * @return object|null Matching statistic or null.
     */
    private function findStatisticByNameAndClass(string $name, string $class): ?object
    {
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_statistic'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->where($this->database->quoteName('class') . ' = :class')
            ->bind(':name', $name, ParameterType::STRING)
            ->bind(':class', $class, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }

    /**
     * Copy only properties whose names correspond to columns in the installed target table.
     * @param object $source Prepared reference record.
     * @param string $table Target table name.
     * @return object Schema-compatible record.
     */
    private function filterTableFields(object $source, string $table): object
    {
        $columns = $this->database->getTableColumns($table);
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            if (array_key_exists((string) $field, $columns)) {
                $row->{$field} = $value;
            }
        }

        return $row;
    }

    /**
     * Build an HTML report entry distinguishing created and reused reference records and escape the reference name for display.
     * @param string $type Internal reference type label.
     * @param string $name Reference display name.
     * @param bool $created Whether the record was newly inserted.
     * @return string HTML report entry.
     */
    private function message(string $type, string $name, bool $created): string
    {
        $action = $created ? 'Created new ' : 'Using existing ';
        $color = $created ? 'green' : 'orange';

        return '<span style="color:' . $color . '">' . $action . $type . ' data: </span><strong>'
            . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</strong><br />';
    }
}
