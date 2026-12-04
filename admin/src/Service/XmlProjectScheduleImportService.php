<?php
/**
 * Joomla 5/6 native project schedule XML import service.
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

/** Native writer for project XML import steps 23 and 24. */
final class XmlProjectScheduleImportService
{
    /**
     * Initialise the XML schedule importer with the target database used for training and round records.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Execute the training import from stage 23 and the round import from stage 24. Collect all source-to-target round identifiers and reports, limiting detailed successes to 1000 per stage while retaining all existing-session notices and warnings.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param int $projectId Target project identifier.
     * @param array<int,int> $projectTeamMap Source project-team IDs mapped to target IDs.
     * @param string $step Current import stage.
     * @return array{maps:array<string,array<int,int>>,messages:array<string,string>} Round mappings and import reports.
     */
    public function import(
        array $parsedData,
        int $projectId,
        array $projectTeamMap,
        string $step
    ): array {
        $maps = ['_convertRoundID' => []];
        $messages = [];

        if (version_compare($step, '23', 'ge')) {
            $messages['Importing team-training data:'] = $this->importTraining(
                $parsedData,
                $projectId,
                $projectTeamMap
            );
        }

        if (version_compare($step, '24', 'ge')) {
            $rounds = $this->importRounds($parsedData, $projectId);
            $maps['_convertRoundID'] = $rounds['map'];
            $messages['Importing round data:'] = $rounds['message'];
        }

        return ['maps' => $maps, 'messages' => $messages];
    }

    /**
     * Import training sessions for mapped project teams, resolving each underlying
     * master team once within the selected project. Skip unresolved teams and
     * reuse existing sessions with matching weekday and times. Preserve ordering
     * and publication state when creating new sessions.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param int $projectId Target project identifier.
     * @param array<int,int> $projectTeamMap Source project-team IDs mapped to target IDs.
     * @return string HTML training import report.
     * @throws RuntimeException If a training record cannot be inserted.
     */
    private function importTraining(array $parsedData, int $projectId, array $projectTeamMap): string
    {
        $message = '';
        $successReport = new XmlImportSuccessReport();
        $teamIds = [];

        foreach (array_values((array) ($parsedData['teamtraining'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldProjectTeamId = XmlImportIdentifier::positiveId($source->project_team_id ?? null);
            $projectTeamId = XmlImportIdentifier::positiveId($projectTeamMap[$oldProjectTeamId] ?? null);

            if ($projectTeamId <= 0) {
                $message .= $this->skippedMessage('team-training', XmlImportIdentifier::positiveId($source->id ?? null));
                continue;
            }

            $teamId = $teamIds[$projectTeamId] ??= $this->findRawTeamId($projectTeamId, $projectId);

            if ($teamId <= 0) {
                $message .= $this->skippedMessage('team-training', XmlImportIdentifier::positiveId($source->id ?? null));
                continue;
            }

            $dayOfWeek = (int) ($source->dayofweek ?? 0);
            $timeStart = (int) ($source->time_start ?? 0);
            $timeEnd = (int) ($source->time_end ?? 0);

            if ($this->trainingExists($projectId, $teamId, $projectTeamId, $dayOfWeek, $timeStart, $timeEnd)) {
                $message .= $this->existingMessage('team-training', (string) $projectTeamId);
                continue;
            }

            $row = (object) [
                'project_id' => $projectId,
                'team_id' => $teamId,
                'project_team_id' => $projectTeamId,
                'dayofweek' => $dayOfWeek,
                'time_start' => $timeStart,
                'time_end' => $timeEnd,
                'place' => (string) ($source->place ?? ''),
                'notes' => (string) ($source->notes ?? ''),
                'ordering' => (int) ($source->ordering ?? 0),
                'published' => (int) ($source->published ?? 1),
            ];

            if (!$this->database->insertObject('#__sportsmanagement_team_trainingdata', $row)) {
                throw new RuntimeException('Unable to store imported team training.', 500);
            }

            if ($successReport->allowsDetail('team-training')) {
                $message .= $this->createdMessage('team-training', (string) $projectTeamId);
            }
        }

        return $message . $successReport->summary('created');
    }

    /**
     * Insert the imported rounds for the target project using schema-compatible fields, a generated URL alias and the historical matchcode when present. Record the newly assigned identifiers for subsequent match imports.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param int $projectId Target project identifier.
     * @return array{map:array<int,int>,message:string} Round mapping and HTML report.
     * @throws RuntimeException If a round insertion fails.
     */
    private function importRounds(array $parsedData, int $projectId): array
    {
        $map = [];
        $message = '';
        $successReport = new XmlImportSuccessReport();
        $columns = null;

        foreach (array_values((array) ($parsedData['round'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $name = (string) ($source->name ?? '');
            $columns ??= $this->database->getTableColumns('#__sportsmanagement_round');
            $row = $this->filterSourceFields($source, $columns);
            $row->project_id = $projectId;
            $row->alias = OutputFilter::stringURLSafe($name);

            if (property_exists($source, 'matchcode')) {
                $row->roundcode = (int) $source->matchcode;
            }

            if (!$this->database->insertObject('#__sportsmanagement_round', $row)) {
                throw new RuntimeException('Unable to store imported round: ' . $name, 500);
            }

            $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

            if ($databaseId <= 0) {

                throw new RuntimeException('Imported project record has no database ID.', 500);

            }

            if ($oldId > 0) {
                $map[$oldId] = $databaseId;
            }

            if ($successReport->allowsDetail('round')) {
                $message .= $this->createdMessage('round', $name);
            }
        }

        return ['map' => $map, 'message' => $message . $successReport->summary('created')];
    }

    /**
     * Resolve the underlying team through the seasonal relationship, requiring
     * the selected project team to belong to the target project.
     * @param int $projectTeamId Target project-team identifier.
     * @param int $projectId Target project identifier.
     * @return int Team identifier or zero.
     */
    private function findRawTeamId(int $projectTeamId, int $projectId): int
    {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('st.team_id'))
            ->from($this->database->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join(
                'INNER',
                $this->database->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $this->database->quoteName('st.id') . ' = ' . $this->database->quoteName('pt.team_id')
            )
            ->where($this->database->quoteName('pt.id') . ' = :projectTeamId')
            ->where($this->database->quoteName('pt.project_id') . ' = :projectId')
            ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return XmlImportIdentifier::positiveId($this->database->loadResult());
    }

    /**
     * Check for an existing training session with the same project, underlying team, project team, weekday and start and end times.
     * @param int $projectId Project identifier.
     * @param int $teamId Underlying team identifier.
     * @param int $projectTeamId Project-team identifier.
     * @param int $dayOfWeek Stored weekday value.
     * @param int $timeStart Stored start time.
     * @param int $timeEnd Stored end time.
     * @return bool Whether a matching session exists.
     */
    private function trainingExists(
        int $projectId,
        int $teamId,
        int $projectTeamId,
        int $dayOfWeek,
        int $timeStart,
        int $timeEnd
    ): bool {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_team_trainingdata'))
            ->where($this->database->quoteName('project_id') . ' = :projectId')
            ->where($this->database->quoteName('team_id') . ' = :teamId')
            ->where($this->database->quoteName('project_team_id') . ' = :projectTeamId')
            ->where($this->database->quoteName('dayofweek') . ' = :dayOfWeek')
            ->where($this->database->quoteName('time_start') . ' = :timeStart')
            ->where($this->database->quoteName('time_end') . ' = :timeEnd')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->bind(':teamId', $teamId, ParameterType::INTEGER)
            ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':dayOfWeek', $dayOfWeek, ParameterType::INTEGER)
            ->bind(':timeStart', $timeStart, ParameterType::INTEGER)
            ->bind(':timeEnd', $timeEnd, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadResult() !== null;
    }

    /**
     * Copy supported source round fields into a new object, excluding the
     * source primary key, local audit fields, binary images and nested values.
     * Reuse the installed column metadata for this round
     * import rather than inspecting the schema for every round.
     * @param object $source Imported XML record.
     * @param array<string,mixed> $columns Installed round table columns.
     * @return object Filtered record.
     */
    private function filterSourceFields(object $source, array $columns): object
    {
        return XmlImportFieldFilter::filterSourceFields($source, $columns, ['id', 'checked_out', 'checked_out_time', 'modified', 'modified_by', 'extendeduser', 'picture_blob'], false);
    }

    /**
     * Render a success report entry for newly inserted data, escaping the supplied display value.
     * @param string $label Internal record-type label.
     * @param string $value Record name or identifier.
     * @return string HTML report entry.
     */
    private function createdMessage(string $label, string $value): string
    {
        return '<span style="color:green">Created new ' . $label . ' data: </span><strong>'
            . $this->escape($value) . '</strong><br />';
    }

    /**
     * Render an informational report entry for a reused existing record, escaping the supplied display value.
     * @param string $label Internal record-type label.
     * @param string $value Record name or identifier.
     * @return string HTML report entry.
     */
    private function existingMessage(string $label, string $value): string
    {
        return '<span style="color:orange">Using existing ' . $label . ' data: </span><strong>'
            . $this->escape($value) . '</strong><br />';
    }

    /**
     * Render a warning report entry identifying the source record skipped during import.
     * @param string $label Internal record-type label.
     * @param int $oldId Source record identifier.
     * @return string HTML warning entry.
     */
    private function skippedMessage(string $label, int $oldId): string
    {
        return '<span style="color:red">Skipping ' . $label . ' source ID: </span><strong>'
            . $oldId . '</strong><br />';
    }

    /**
     * Escape a display value for HTML import reports, including both single and double quotes using UTF-8.
     * @param string $value Display value.
     * @return string HTML-escaped value.
     */
    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
