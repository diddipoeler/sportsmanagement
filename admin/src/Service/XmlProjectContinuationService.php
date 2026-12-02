<?php
/**
 * Joomla 5/6 native project XML import continuation.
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

/**
 * Continues a parsed project import with native writers and finalisation.
 */
final class XmlProjectContinuationService
{
    /**
     * Retain the same authorised target driver for all dependent project writers.
     * @param DatabaseInterface $database Shared import database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Import dependent project records in numbered stage order using existing ID mappings.
     * Finalise project references and normalise historical image paths after the requested stages.
     * @param array<string, mixed> $post Prepared import form mappings.
     * @param array<string, mixed> $parsedData Parsed source collections.
     * @param array<string, array<int, int>> $maps Existing source-to-target ID mappings.
     * @param array<string, string> $messages Previously accumulated import messages.
     * @param string $targetStep Last requested stage.
     * @param int $projectId Prepared destination project ID.
     * @param int $seasonId Destination season ID.
     * @param string $importVersion Source format version.
     * @return array<string, mixed> Combined stage messages.
     */
    public function import(
        array $post,
        array $parsedData,
        array $maps,
        array $messages,
        string $targetStep,
        int $projectId,
        int $seasonId,
        string $importVersion
    ): array {
        if ($projectId <= 0) {
            throw new RuntimeException('Missing prepared project for XML import continuation.', 400);
        }

        if (!empty($parsedData['teamtool'])) {
            $parsedData['projectteam'] = array_values((array) $parsedData['teamtool']);
        }

        $personMap = $this->preparedOldIdMap($post, $parsedData, 'person', 'dbPersonID_');
        $positionMap = $this->preparedOldIdMap($post, $parsedData, 'position', 'dbPositionID_');
        $statisticMap = $this->preparedOldIdMap($post, $parsedData, 'statistic', 'dbStatisticID_');
        $teamMap = $this->preparedOldIdMap($post, $parsedData, 'team', 'dbTeamID_');

        if (version_compare($targetStep, '21', 'ge')) {
            $memberResult = (new XmlProjectMemberImportService($this->database))->import(
                $parsedData,
                (array) ($maps['_convertProjectTeamID'] ?? []),
                $personMap,
                (array) ($maps['_convertProjectPositionID'] ?? []),
                $targetStep
            );
            $maps = array_replace($maps, $memberResult['maps']);
            $messages = array_replace($messages, $memberResult['messages']);

            if (version_compare($targetStep, '23', 'ge')) {
                $scheduleResult = (new XmlProjectScheduleImportService($this->database))->import(
                    $parsedData,
                    $projectId,
                    (array) ($maps['_convertProjectTeamID'] ?? []),
                    $targetStep
                );
                $maps = array_replace($maps, $scheduleResult['maps']);
                $messages = array_replace($messages, $scheduleResult['messages']);
            }

            if (version_compare($targetStep, '25', 'ge')) {
                $matchResult = (new XmlProjectMatchImportService($this->database))->import(
                    $parsedData,
                    (array) ($maps['_convertRoundID'] ?? []),
                    (array) ($maps['_convertProjectTeamID'] ?? []),
                    $this->preparedOldIdMap($post, $parsedData, 'playground', 'dbPlaygroundID_'),
                    (array) ($maps['_convertDivisionID'] ?? []),
                    $importVersion
                );
                $maps = array_replace($maps, $matchResult['maps']);
                $messages = array_replace($messages, $matchResult['messages']);
            }

            if (version_compare($targetStep, '26', 'ge')) {
                $detailResult = (new XmlProjectMatchDetailImportService($this->database))->import(
                    $parsedData,
                    (array) ($maps['_convertMatchID'] ?? []),
                    (array) ($maps['_convertTeamPlayerID'] ?? []),
                    (array) ($maps['_convertTeamStaffID'] ?? []),
                    (array) ($maps['_convertProjectRefereeID'] ?? []),
                    (array) ($maps['_convertProjectPositionID'] ?? []),
                    (array) ($maps['_convertProjectTeamID'] ?? []),
                    $this->preparedOldIdMap($post, $parsedData, 'event', 'dbEventID_'),
                    $targetStep
                );
                $messages = array_replace($messages, $detailResult['messages']);
            }

            if (version_compare($targetStep, '30', 'ge')) {
                $positionStatisticResult = (new XmlProjectPositionStatisticImportService($this->database))->import(
                    $parsedData,
                    $positionMap,
                    $statisticMap
                );
                $messages = array_replace($messages, $positionStatisticResult['messages']);
            }

            $this->updateFavoriteTeams($projectId, $parsedData, $teamMap);
            $finalizerResult = (new XmlProjectFinalizerService($this->database))->finalize($projectId, $seasonId);
            $messages = array_replace($messages, $finalizerResult['messages']);
        }

        if (version_compare($targetStep, '31', 'ge')) {
            $statisticResult = (new XmlProjectMatchStatisticImportService($this->database))->import(
                $parsedData,
                $seasonId,
                (array) ($maps['_convertMatchID'] ?? []),
                (array) ($maps['_convertProjectTeamID'] ?? []),
                $personMap,
                $statisticMap,
                $targetStep
            );
            $messages = array_replace($messages, $statisticResult['messages']);
        }

        if (version_compare($targetStep, '33', 'ge')) {
            $tournamentResult = (new XmlProjectTournamentImportService($this->database))->import(
                $parsedData,
                $projectId,
                (array) ($maps['_convertDivisionID'] ?? []),
                (array) ($maps['_convertProjectTeamID'] ?? []),
                (array) ($maps['_convertMatchID'] ?? []),
                $targetStep
            );
            $messages = array_replace($messages, $tournamentResult['messages']);
        }

        if (version_compare($targetStep, '21', 'ge')) {
            $pictureIds = [
                'person' => array_values($personMap),
                'team' => array_values($teamMap),
                'playground' => array_values($this->preparedOldIdMap($post, $parsedData, 'playground', 'dbPlaygroundID_')),
                'club' => array_values($this->preparedOldIdMap($post, $parsedData, 'club', 'dbClubID_')),
                'eventtype' => array_values($this->preparedOldIdMap($post, $parsedData, 'event', 'dbEventID_')),
                'project_team' => array_values((array) ($maps['_convertProjectTeamID'] ?? [])),
            ] + ($finalizerResult['pictureIds'] ?? []);
            $this->normalisePicturePaths($pictureIds, $projectId);
        }

        return $messages;
    }

    /**
     * Translate source favourite team IDs to destination IDs and persist the unique list.
     * @param int $projectId Destination project ID.
     * @param array<string, mixed> $parsedData Parsed source project data.
     * @param array<int, int> $teamMap Source-to-target team IDs.
     * @return void
     */
    private function updateFavoriteTeams(int $projectId, array $parsedData, array $teamMap): void
    {
        if (!isset($parsedData['project']) || !is_object($parsedData['project'])) {
            return;
        }

        $source = trim((string) ($parsedData['project']->fav_team ?? ''));
        $newIds = [];

        if ($source !== '') {
            foreach (explode(',', $source) as $oldId) {
                $oldId = XmlImportIdentifier::positiveId(trim($oldId));

                $newId = XmlImportIdentifier::positiveId($teamMap[$oldId] ?? null);

                if ($oldId > 0 && $newId > 0) {
                    $newIds[] = $newId;
                }
            }
        }

        $row = (object) [
            'id' => $projectId,
            'fav_team' => implode(',', array_values(array_unique($newIds))),
        ];

        if (!$this->database->updateObject('#__sportsmanagement_project', $row, 'id')) {
            throw new RuntimeException('Unable to update imported project favorite teams.', 500);
        }
    }

    /**
     * Replace historical JoomLeague image paths only on explicitly mapped
     * master records and finalized seasonal assignments. Project-team rows
     * must also belong to the imported project. Unmapped tables and empty
     * scopes are never updated; shared master records may be reused elsewhere.
     * @param array<string,list<int>> $pictureIds Target record IDs per logical table.
     * @param int $projectId Imported project identifier.
     * @return void
     * @throws RuntimeException If a required scoped write fails.
     */
    private function normalisePicturePaths(array $pictureIds, int $projectId): void
    {
        if ($projectId <= 0) {
            throw new RuntimeException('Invalid project scope for picture path normalization.', 400);
        }

        foreach ([
            'person' => ['picture'],
            'playground' => ['picture'],
            'team' => ['picture'],
            'club' => ['logo_big', 'logo_middle', 'logo_small'],
            'eventtype' => ['icon'],
            'project_team' => ['picture', 'trikot_home', 'trikot_away'],
            'season_team_person_id' => ['picture'],
            'season_person_id' => ['picture'],
        ] as $logicalTable => $fields) {
            $ids = [];
            foreach ((array) ($pictureIds[$logicalTable] ?? []) as $value) {
                $id = XmlImportIdentifier::positiveId($value);
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }

            if ($ids === []) {
                continue;
            }

            $table = '#__sportsmanagement_' . $logicalTable;
            $columns = $this->database->getTableColumns($table);

            foreach ($fields as $field) {
                if (!array_key_exists($field, $columns)) {
                    continue;
                }

                $quotedField = $this->database->quoteName($field);
                foreach (array_chunk(array_values($ids), 500) as $batch) {
                    $query = $this->database->createQuery()
                        ->update($this->database->quoteName($table))
                        ->set(
                            $quotedField . ' = REPLACE('
                            . $quotedField . ', '
                            . $this->database->quote('com_joomleague') . ', '
                            . $this->database->quote('com_sportsmanagement') . ')'
                        )
                        ->where($quotedField . ' LIKE ' . $this->database->quote('%com_joomleague%'))
                        ->where($this->database->quoteName('id') . ' IN (' . implode(',', $batch) . ')');

                    if ($logicalTable === 'project_team') {
                        $query->where($this->database->quoteName('project_id') . ' = ' . $projectId);
                    }

                    $this->database->setQuery($query);
                    if (!$this->database->execute()) {
                        throw new RuntimeException('Unable to normalise imported picture paths.', 500);
                    }
                }
            }
        }
    }

    /**
     * Build a source-to-destination ID map from prepared form selections.
     * Ignore malformed records and missing or non-positive identifiers.
     * @param array<string, mixed> $post Prepared form data.
     * @param array<string, mixed> $parsedData Parsed XML collections.
     * @param string $collection Source collection name.
     * @param string $prefix Form field prefix for destination IDs.
     * @return array<int, int> Source IDs mapped to destination IDs.
     */
    private function preparedOldIdMap(
        array $post,
        array $parsedData,
        string $collection,
        string $prefix
    ): array {
        $map = [];

        foreach (array_values((array) ($parsedData[$collection] ?? [])) as $key => $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $databaseId = XmlImportIdentifier::positiveId($post[$prefix . $key] ?? null);

            if ($oldId > 0 && $databaseId > 0) {
                $map[$oldId] = $databaseId;
            }
        }

        return $map;
    }
}
