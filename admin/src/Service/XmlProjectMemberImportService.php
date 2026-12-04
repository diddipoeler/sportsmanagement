<?php
/**
 * Joomla 5/6 native project-member XML import service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use RuntimeException;

/** Native writer for project XML import steps 21 and 22. */
final class XmlProjectMemberImportService
{
    /**
     * Initialise the native project-member XML import writer.
     *
     * @param DatabaseInterface $database Joomla database used for member writes.
     * @return void
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Import player and staff assignments after their dependencies are mapped.
     *
     * Preserves the legacy step 21/22 import order and map/message keys.
     * Rejects malformed source and destination IDs before writing rows;
     * missing required team/person references skip the affected assignment.
     *
     * @param array<string,mixed> $parsedData Parsed project XML collections.
     * @param array<int,int> $projectTeamMap Source-to-local project teams.
     * @param array<int,int> $personMap Source-to-local people.
     * @param array<int,int> $projectPositionMap Source-to-local position IDs.
     * @param string $step Last requested XML import step.
     * @return array{maps:array<string,array<int,int>>,messages:array<string,string>} Maps and legacy status text.
     * @throws RuntimeException When a database insert or ID retrieval fails.
     */
    public function import(
        array $parsedData,
        array $projectTeamMap,
        array $personMap,
        array $projectPositionMap,
        string $step
    ): array {
        $maps = [
            '_convertTeamPlayerID' => [],
            '_convertTeamStaffID' => [],
        ];
        $messages = [];
        $positionValidator = new XmlImportPositionRoleValidator($this->database);

        if (version_compare($step, '21', 'ge')) {
            $players = $this->importCollection(
                (array) ($parsedData['teamplayer'] ?? []),
                '#__sportsmanagement_team_player',
                'team-player',
                $positionValidator,
                1,
                $projectTeamMap,
                $personMap,
                $projectPositionMap
            );
            $maps['_convertTeamPlayerID'] = $players['map'];
            $messages['Importing team-player data:'] = $players['message'];
        }

        if (version_compare($step, '22', 'ge')) {
            $staff = $this->importCollection(
                (array) ($parsedData['teamstaff'] ?? []),
                '#__sportsmanagement_team_staff',
                'team-staff',
                $positionValidator,
                2,
                $projectTeamMap,
                $personMap,
                $projectPositionMap
            );
            $maps['_convertTeamStaffID'] = $staff['map'];
            $messages['Importing team-staff data:'] = $staff['message'];
        }

        return ['maps' => $maps, 'messages' => $messages];
    }

    /**
     * Write one imported player/staff collection with its resolved relations.
     *
     * Reads only complete positive identifiers, verifies mapped destinations
     * and excludes nested source column values from SQL inserts. A missing
     * post-insert ID aborts when a source ID must be mapped downstream.
     * Keep the first 1000 success details per collection and summarize further
     * successes without limiting warnings or the complete destination ID map.
     *
     * @param array<int|string,mixed> $collection Parsed player/staff rows.
     * @param string $table Trusted destination database table.
     * @param string $label Trusted legacy player/staff status label.
     * @param XmlImportPositionRoleValidator $positionValidator Cached destination role lookup.
     * @param int $role Expected player or staff role.
     * @param array<int,int> $projectTeamMap Prepared project-team IDs.
     * @param array<int,int> $personMap Prepared person IDs.
     * @param array<int,int> $projectPositionMap Prepared position IDs.
     * @return array{map:array<int,int>,message:string} Source map and HTML status.
     * @throws RuntimeException When insert or ID retrieval fails.
     */
    private function importCollection(
        array $collection,
        string $table,
        string $label,
        XmlImportPositionRoleValidator $positionValidator,
        int $role,
        array $projectTeamMap,
        array $personMap,
        array $projectPositionMap
    ): array {
        $map = [];
        $message = '';
        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values($collection) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $oldProjectTeamId = XmlImportIdentifier::positiveId($source->projectteam_id ?? null);
            $oldPersonId = XmlImportIdentifier::positiveId($source->person_id ?? null);
            $projectTeamId = XmlImportIdentifier::positiveId($projectTeamMap[$oldProjectTeamId] ?? null);
            $personId = XmlImportIdentifier::positiveId($personMap[$oldPersonId] ?? null);

            if ($projectTeamId <= 0 || $personId <= 0) {
                $message .= $this->skippedMessage($label, $oldId);
                continue;
            }

            $rawPosition = $source->project_position_id ?? null;
            $positionId = XmlImportIdentifier::positiveId($rawPosition);
            $mappedPositionId = XmlImportIdentifier::positiveId($projectPositionMap[$positionId] ?? null);
            if (!$positionValidator->accepts($rawPosition, $mappedPositionId, $role)) {
                $message .= $this->skippedMessage($label, $oldId);
                continue;
            }

            if ($columns === null) {
                $columns = $this->database->getTableColumns($table);
                if (!is_array($columns)) {
                    throw new RuntimeException('Unable to inspect imported member table fields.', 500);
                }
            }
            $row = $this->filterSourceFields($source, $columns);
            $row->projectteam_id = $projectTeamId;
            $row->person_id = $personId;
            $row->project_position_id = $positionId ? $mappedPositionId : 0;
            $row->published = (int) ($source->published ?? 1);

            if (!$this->database->insertObject($table, $row)) {
                throw new RuntimeException('Unable to store imported ' . $label . '.', 500);
            }

            $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

            if ($oldId > 0) {
                if ($databaseId <= 0) {
                    throw new RuntimeException('Unable to resolve imported ' . $label . ' database ID.', 500);
                }

                $map[$oldId] = $databaseId;
            }

            if ($successReport->allowsDetail($label)) {
                $message .= $this->createdMessage($label, $oldId);
            }
        }

        return ['map' => $map, 'message' => $message . $successReport->summary('created')];
    }


    /**
     * Copy valid imported scalar fields present in the local table schema.
     *
     * Foreign keys and publication state are assigned explicitly by the
     * importer. Exclude local audit, checkout, binary and user-specific data.
     * Ignore unknown or nested XML values rather than passing
     * arrays or objects to Joomla's SQL field binder under PHP 8.
     *
     * Reuse the validated column metadata of the current member collection.
     *
     * @param object $source Raw XML member record.
     * @param array<string,mixed> $columns Installed member table columns.
     * @return object Whitelisted import fields.
     */
    private function filterSourceFields(object $source, array $columns): object
    {
        return XmlImportFieldFilter::filterSourceFields($source, $columns, ['id', 'projectteam_id', 'person_id', 'project_position_id', 'published', 'checked_out', 'checked_out_time', 'modified', 'modified_by', 'picture_blob', 'extendeduser', 'image_copy'], false);
    }

    /**
     * Format a successful member import message with trusted label and ID.
     *
     * @param string $label Static player or staff label.
     * @param int $oldId Validated source member identifier.
     * @return string Legacy administrator HTML status.
     */
    private function createdMessage(string $label, int $oldId): string
    {
        return '<span style="color:green">Created new ' . $label . ' data from source ID: </span><strong>'
            . $oldId . '</strong><br />';
    }

    /**
     * Format a skipped member message without imported HTML content.
     *
     * @param string $label Static player or staff label.
     * @param int $oldId Validated source member identifier.
     * @return string Legacy administrator HTML status.
     */
    private function skippedMessage(string $label, int $oldId): string
    {
        return '<span style="color:red">Skipping ' . $label . ' source ID: </span><strong>'
            . $oldId . '</strong>; team, person or position mapping is invalid.<br />';
    }
}
