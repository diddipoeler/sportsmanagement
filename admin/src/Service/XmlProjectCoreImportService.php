<?php
/**
 * Joomla 5/6 native project core XML import service.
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

/** Native writer for project XML import step 14. */
final class XmlProjectCoreImportService
{
    /**
     * Initialise the native project writer with the target SportsManagement database connection.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Store the project row after all referenced master data has been resolved.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $parsedData
     */
    public function import(array $post, array $parsedData, int $importProjectId = 0): int
    {
        $source = $parsedData['project'] ?? null;

        if (!is_object($source)) {
            throw new RuntimeException('Project object is missing inside import file.', 400);
        }

        $name = self::normaliseProjectName($post['name'] ?? null);

        $leagueId = XmlImportIdentifier::positiveId($post['league'] ?? null);
        $seasonId = XmlImportIdentifier::positiveId($post['season'] ?? null);
        $sportTypeId = XmlImportIdentifier::positiveId($post['sportstype'] ?? null);

        foreach (['admin', 'editor', 'copyTemplate', 'agegroup_id'] as $field) {
            $value = $post[$field] ?? null;

            if (XmlImportIdentifier::positiveId($value) <= 0 && !XmlImportIdentifier::isAbsentId($value)) {
                throw new RuntimeException('Invalid project reference: ' . $field, 400);
            }
        }

        $this->assertProjectNameAvailable($name);
        $this->requireId('#__sportsmanagement_league', $leagueId, 'league');
        $this->requireId('#__sportsmanagement_season', $seasonId, 'season');
        $this->requireId('#__sportsmanagement_sports_type', $sportTypeId, 'sports type');

        $row = $this->filterSourceFields($source, '#__sportsmanagement_project');
        $row->name = $name;
        $row->alias = mb_strcut(OutputFilter::stringURLSafe($name), 0, 99, 'UTF-8');
        $row->league_id = $leagueId;
        $row->import_project_id = max(0, $importProjectId);
        $row->season_id = $seasonId;
        $row->admin = XmlImportIdentifier::positiveId($post['admin'] ?? null) ?: 62;
        $row->editor = XmlImportIdentifier::positiveId($post['editor'] ?? null) ?: 62;
        $row->master_template = XmlImportIdentifier::positiveId($post['copyTemplate'] ?? null);
        $row->sub_template_id = 0;
        $row->sports_type_id = $sportTypeId;
        $row->agegroup_id = XmlImportIdentifier::positiveId($post['agegroup_id'] ?? null);
        $row->picture = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_project', '');
        $row->fav_team = $this->mapFavoriteTeams($source, $post, $parsedData);

        $timezone = $post['timezone'] ?? null;

        if (is_numeric($timezone)) {
            $zones = \DateTimeZone::listIdentifiers();
            $timezoneIndex = (int) $timezone;

            if (array_key_exists($timezoneIndex, $zones)) {
                $row->timezone = $zones[$timezoneIndex];
            }
        }

        // Keep the historical behavior: a checked publish control forces 1,
        // while an unchecked control leaves the imported project value intact.
        if (!empty($post['publish'])) {
            $row->published = 1;
        }

        $row = $this->filterTableFields($row, '#__sportsmanagement_project');

        if (!$this->database->insertObject('#__sportsmanagement_project', $row)) {
            throw new RuntimeException('Unable to store imported project: ' . $name, 500);
        }

        $projectId = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($projectId <= 0) {
            throw new RuntimeException('Imported project has no database ID.', 500);
        }

        return $projectId;
    }

    /**
     * Normalise a submitted project name for duplicate checks and persistence.
     * Preserve the historical 99-byte limit without splitting UTF-8 characters.
     * Reject malformed input before any database operation.
     * @param mixed $value Submitted project name.
     * @return string Non-empty, valid UTF-8 project name.
     * @throws RuntimeException If the name is missing or invalid.
     */
    public static function normaliseProjectName(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new RuntimeException('Missing projectname', 400);
        }

        $name = trim(stripslashes((string) $value));

        if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
            throw new RuntimeException('Missing or invalid projectname', 400);
        }

        return mb_strcut($name, 0, 99, 'UTF-8');
    }

    /**
     * Native equivalent of the legacy _beforeFinish() favorite-team mapping.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $parsedData
     */
    private function mapFavoriteTeams(object $project, array $post, array $parsedData): string
    {
        $favoriteIds = array_filter(
            array_map(static fn (string $id): int => XmlImportIdentifier::positiveId(trim($id)), explode(',', is_scalar($project->fav_team ?? null) ? (string) $project->fav_team : '')),
            static fn (int $id): bool => $id > 0
        );

        if ($favoriteIds === []) {
            return '';
        }

        $teamMap = [];

        foreach (array_values((array) ($parsedData['team'] ?? [])) as $key => $team) {
            if (!is_object($team)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($team->id ?? null);
            $databaseId = XmlImportIdentifier::positiveId($post['dbTeamID_' . $key] ?? null);

            if ($oldId > 0 && $databaseId > 0) {
                $teamMap[$oldId] = $databaseId;
            }
        }

        $mapped = [];

        foreach ($favoriteIds as $oldId) {
            if (isset($teamMap[$oldId])) {
                $mapped[] = $teamMap[$oldId];
            }
        }

        return implode(',', array_unique($mapped));
    }

    /**
     * Check the target project table for an existing record with the supplied name using a bound query parameter.
     * @param string $name Normalised project name.
     * @return void
     * @throws RuntimeException If a project with the same name exists.
     */
    private function assertProjectNameAvailable(string $name): void
    {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_project'))
            ->where($this->database->quoteName('name') . ' = :name')
            ->bind(':name', $name, ParameterType::STRING);
        $this->database->setQuery($query, 0, 1);

        if ($this->database->loadResult() !== null) {
            throw new RuntimeException('Projectname already exists', 409);
        }
    }

    /**
     * Require a positive identifier and verify that the referenced record exists in the specified target table before project insertion.
     * @param string $table Target reference table.
     * @param int $id Reference identifier.
     * @param string $label Reference type used in error messages.
     * @return void
     * @throws RuntimeException If the identifier is invalid or the record is absent.
     */
    private function requireId(string $table, int $id, string $label): void
    {
        if ($id <= 0) {
            throw new RuntimeException('Missing ' . $label . ' for project XML import.', 400);
        }

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName($table))
            ->where($this->database->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        if ($this->database->loadResult() === null) {
            throw new RuntimeException('Selected ' . $label . ' was not found.', 404);
        }
    }

    /**
     * Copy source properties supported by the installed table, excluding the foreign primary key and converting scalar values to strings while retaining null and excluding nested values.
     * @param object $source Imported project record.
     * @param string $table Target table name.
     * @return object Filtered project record.
     */
    private function filterSourceFields(object $source, string $table): object
    {
        $columns = $this->database->getTableColumns($table);
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            $field = (string) $field;

            if ($field === 'id' || !array_key_exists($field, $columns) || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            $row->{$field} = is_scalar($value) ? (string) $value : $value;
        }

        return $row;
    }

    /**
     * Retain only properties whose names match installed target table columns, preserving the prepared values.
     * @param object $source Prepared project record.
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
}
