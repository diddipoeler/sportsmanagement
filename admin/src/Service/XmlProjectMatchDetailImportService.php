<?php
/**
 * Joomla 5/6 native project-match detail XML import service.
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
 * Native writer for project XML import steps 26-29.
 */
final class XmlProjectMatchDetailImportService
{
    /**
     * Initialise the native match detail writer with the target database connection.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Execute the requested cumulative XML import stages 26 through 29 for match players, staff, referees and events using resolved source-to-target relation maps. Collect an HTML report for each executed stage, retaining at most 1000 detailed successes per stage and summarizing additional successful writes while preserving every warning. Load the installed columns lazily once per detail table and import invocation, after relation validation.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $teamPlayerMap Team-player identifier map.
     * @param array<int,int> $teamStaffMap Team-staff identifier map.
     * @param array<int,int> $projectRefereeMap Project-referee identifier map.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @param array<int,int> $projectTeamMap Project-team identifier map.
     * @param array<int,int> $eventMap Event-type identifier map.
     * @param string $step Last import stage to execute.
     * @return array{messages:array<string,string>} Import reports.
     */
    public function import(
        array $parsedData,
        array $matchMap,
        array $teamPlayerMap,
        array $teamStaffMap,
        array $projectRefereeMap,
        array $projectPositionMap,
        array $projectTeamMap,
        array $eventMap,
        string $step
    ): array {
        $messages = [];
        $teamValidator = new XmlImportMatchTeamValidator($parsedData);
        $positionValidator = new XmlImportPositionRoleValidator($this->database);

        if (version_compare($step, '26', 'ge')) {
            $messages['Importing match-player data:'] = $this->importMatchPlayers(
                $positionValidator,
                $teamValidator,
                $parsedData,
                $matchMap,
                $teamPlayerMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '27', 'ge')) {
            $messages['Importing match-staff data:'] = $this->importMatchStaff(
                $positionValidator,
                $teamValidator,
                $parsedData,
                $matchMap,
                $teamStaffMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '28', 'ge')) {
            $messages['Importing match-referee data:'] = $this->importMatchReferees(
                $positionValidator,
                $parsedData,
                $matchMap,
                $projectRefereeMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '29', 'ge')) {
            $messages['Importing match-event data:'] = $this->importMatchEvents(
                $teamValidator,
                $parsedData,
                $matchMap,
                $projectTeamMap,
                $teamPlayerMap,
                $eventMap
            );
        }

        return ['messages' => $messages];
    }

    /**
     * Insert imported match-player records after resolving the required match and player references. Translate optional position and substitution references and report records with unresolved required relations.
     * @param XmlImportMatchTeamValidator $teamValidator Source team relationship index.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $teamPlayerMap Team-player identifier map.
     * @param XmlImportPositionRoleValidator $positionValidator Cached destination role lookup.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchPlayers(
        XmlImportPositionRoleValidator $positionValidator,
        XmlImportMatchTeamValidator $teamValidator,
        array $parsedData,
        array $matchMap,
        array $teamPlayerMap,
        array $projectPositionMap
    ): string {
        $message = '';
        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['matchplayer'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $oldMatchId = XmlImportIdentifier::positiveId($source->match_id ?? null);
            $oldTeamPlayerId = XmlImportIdentifier::positiveId($source->teamplayer_id ?? null);
            $matchId = XmlImportIdentifier::positiveId($matchMap[$oldMatchId] ?? null);
            $teamPlayerId = XmlImportIdentifier::positiveId($teamPlayerMap[$oldTeamPlayerId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldTeamPlayerId <= 0 || $teamPlayerId <= 0) {
                $message .= $this->skippedMessage('match-player', $oldId);
                continue;
            }

            if (!$teamValidator->accepts($source, 'teamplayer', ['teamplayer_id', 'in_for'], true)) {
                $message .= $this->skippedMessage('match-player', $oldId);
                continue;
            }

            if (!XmlImportIdentifier::isAbsentId($source->in_for ?? null)
                && !XmlImportIdentifier::positiveId($teamPlayerMap[XmlImportIdentifier::positiveId($source->in_for)] ?? null)) {
                $message .= $this->skippedMessage('match-player', $oldId);
                continue;
            }

            $rawPosition = $source->project_position_id ?? null;
            $positionId = XmlImportIdentifier::positiveId($rawPosition);
            $mappedPositionId = XmlImportIdentifier::positiveId($projectPositionMap[$positionId] ?? null);
            if (!$positionValidator->accepts($rawPosition, $mappedPositionId, 1)) {
                $message .= $this->skippedMessage('match-player', $oldId);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_match_player');
            $row = $this->filterSourceFields($source, $columns);
            $row->match_id = $matchId;
            $row->teamplayer_id = $teamPlayerId;

            $row->project_position_id = $positionId ? $mappedPositionId : 0;

            $oldInForId = XmlImportIdentifier::positiveId($source->in_for ?? null);
            $row->in_for = $oldInForId > 0
                ? (XmlImportIdentifier::positiveId($teamPlayerMap[$oldInForId] ?? null) ?: null)
                : null;

            $this->insert('#__sportsmanagement_match_player', $row, 'match-player', $oldId);
            if ($successReport->allowsDetail('match-player')) {
                $message .= $this->createdMessage('match-player', $oldId, $matchId);
            }
        }

        return $message . $successReport->summary('created');
    }

    /**
     * Insert match-staff records with mapped match, staff and optional project-position identifiers, skipping records whose required references cannot be resolved.
     * @param XmlImportMatchTeamValidator $teamValidator Source team relationship index.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $teamStaffMap Team-staff identifier map.
     * @param XmlImportPositionRoleValidator $positionValidator Cached destination role lookup.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchStaff(
        XmlImportPositionRoleValidator $positionValidator,
        XmlImportMatchTeamValidator $teamValidator,
        array $parsedData,
        array $matchMap,
        array $teamStaffMap,
        array $projectPositionMap
    ): string {
        $message = '';
        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['matchstaff'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $oldMatchId = XmlImportIdentifier::positiveId($source->match_id ?? null);
            $oldTeamStaffId = XmlImportIdentifier::positiveId($source->team_staff_id ?? null);
            $matchId = XmlImportIdentifier::positiveId($matchMap[$oldMatchId] ?? null);
            $teamStaffId = XmlImportIdentifier::positiveId($teamStaffMap[$oldTeamStaffId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldTeamStaffId <= 0 || $teamStaffId <= 0) {
                $message .= $this->skippedMessage('match-staff', $oldId);
                continue;
            }

            if (!$teamValidator->accepts($source, 'teamstaff', ['team_staff_id'], true)) {
                $message .= $this->skippedMessage('match-staff', $oldId);
                continue;
            }

            $rawPosition = $source->project_position_id ?? null;
            $positionId = XmlImportIdentifier::positiveId($rawPosition);
            $mappedPositionId = XmlImportIdentifier::positiveId($projectPositionMap[$positionId] ?? null);
            if (!$positionValidator->accepts($rawPosition, $mappedPositionId, 2)) {
                $message .= $this->skippedMessage('match-staff', $oldId);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_match_staff');
            $row = $this->filterSourceFields($source, $columns);
            $row->match_id = $matchId;
            $row->team_staff_id = $teamStaffId;

            $row->project_position_id = $positionId ? $mappedPositionId : 0;

            $this->insert('#__sportsmanagement_match_staff', $row, 'match-staff', $oldId);
            if ($successReport->allowsDetail('match-staff')) {
                $message .= $this->createdMessage('match-staff', $oldId, $matchId);
            }
        }

        return $message . $successReport->summary('created');
    }

    /**
     * Insert match-referee assignments using mapped match and project-referee identifiers and optional position mappings. Report unresolved required references without inserting those records.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $projectRefereeMap Project-referee identifier map.
     * @param XmlImportPositionRoleValidator $positionValidator Cached destination role lookup.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchReferees(
        XmlImportPositionRoleValidator $positionValidator,
        array $parsedData,
        array $matchMap,
        array $projectRefereeMap,
        array $projectPositionMap
    ): string {
        $message = '';
        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['matchreferee'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $oldMatchId = XmlImportIdentifier::positiveId($source->match_id ?? null);
            $oldRefereeId = XmlImportIdentifier::positiveId($source->project_referee_id ?? null);
            $matchId = XmlImportIdentifier::positiveId($matchMap[$oldMatchId] ?? null);
            $refereeId = XmlImportIdentifier::positiveId($projectRefereeMap[$oldRefereeId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldRefereeId <= 0 || $refereeId <= 0) {
                $message .= $this->skippedMessage('match-referee', $oldId);
                continue;
            }

            $rawPosition = $source->project_position_id ?? null;
            $positionId = XmlImportIdentifier::positiveId($rawPosition);
            $mappedPositionId = XmlImportIdentifier::positiveId($projectPositionMap[$positionId] ?? null);
            if (!$positionValidator->accepts($rawPosition, $mappedPositionId, 3)) {
                $message .= $this->skippedMessage('match-referee', $oldId);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_match_referee');
            $row = $this->filterSourceFields($source, $columns);
            $row->match_id = $matchId;
            $row->project_referee_id = $refereeId;

            $row->project_position_id = $positionId ? $mappedPositionId : 0;

            $this->insert('#__sportsmanagement_match_referee', $row, 'match-referee', $oldId);
            if ($successReport->allowsDetail('match-referee')) {
                $message .= $this->createdMessage('match-referee', $oldId, $matchId);
            }
        }

        return $message . $successReport->summary('created');
    }

    /**
     * Insert match events with mapped match, project-team, event-type and optional player references. Skip events with missing required mappings or unresolved nonzero player references.
     * @param XmlImportMatchTeamValidator $teamValidator Source team relationship index.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $projectTeamMap Project-team identifier map.
     * @param array<int,int> $teamPlayerMap Team-player identifier map.
     * @param array<int,int> $eventMap Event-type identifier map.
     * @return string HTML import report.
     */
    private function importMatchEvents(
        XmlImportMatchTeamValidator $teamValidator,
        array $parsedData,
        array $matchMap,
        array $projectTeamMap,
        array $teamPlayerMap,
        array $eventMap
    ): string {
        $message = '';
        $columns = null;
        $successReport = new XmlImportSuccessReport();

        foreach (array_values((array) ($parsedData['matchevent'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $oldMatchId = XmlImportIdentifier::positiveId($source->match_id ?? null);
            $oldProjectTeamId = XmlImportIdentifier::positiveId($source->projectteam_id ?? null);
            $oldTeamPlayerId = XmlImportIdentifier::positiveId($source->teamplayer_id ?? null);
            $oldTeamPlayerId2 = XmlImportIdentifier::positiveId($source->teamplayer_id2 ?? null);
            $oldEventId = XmlImportIdentifier::positiveId($source->event_type_id ?? null);

            $matchId = XmlImportIdentifier::positiveId($matchMap[$oldMatchId] ?? null);
            $projectTeamId = XmlImportIdentifier::positiveId($projectTeamMap[$oldProjectTeamId] ?? null);
            $teamPlayerId = $oldTeamPlayerId > 0 ? XmlImportIdentifier::positiveId($teamPlayerMap[$oldTeamPlayerId] ?? null) : 0;
            $teamPlayerId2 = $oldTeamPlayerId2 > 0 ? XmlImportIdentifier::positiveId($teamPlayerMap[$oldTeamPlayerId2] ?? null) : 0;
            $eventId = XmlImportIdentifier::positiveId($eventMap[$oldEventId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0
                || $oldProjectTeamId <= 0 || $projectTeamId <= 0
                || (!XmlImportIdentifier::isAbsentId($source->teamplayer_id ?? null) && $teamPlayerId <= 0)
                || (!XmlImportIdentifier::isAbsentId($source->teamplayer_id2 ?? null) && $teamPlayerId2 <= 0)
                || $oldEventId <= 0 || $eventId <= 0
            ) {
                $message .= $this->skippedMessage('match-event', $oldId);
                continue;
            }

            if (!$teamValidator->accepts($source, 'teamplayer', ['teamplayer_id', 'teamplayer_id2'], false)) {
                $message .= $this->skippedMessage('match-event', $oldId);
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_match_event');
            $row = $this->filterSourceFields($source, $columns);
            $row->match_id = $matchId;
            $row->projectteam_id = $projectTeamId;
            $row->teamplayer_id = $teamPlayerId;
            $row->teamplayer_id2 = $teamPlayerId2;
            $row->event_type_id = $eventId;

            $this->insert('#__sportsmanagement_match_event', $row, 'match-event', $oldId);
            if ($successReport->allowsDetail('match-event')) {
                $message .= $this->createdMessage('match-event', $oldId, $matchId);
            }
        }

        return $message . $successReport->summary('created');
    }



    /**
     * Insert the prepared detail record into its target table and report the source record identifier if the database rejects the write.
     * @param string $table Target table name.
     * @param object $row Prepared detail record.
     * @param string $label Record type for error reporting.
     * @param int $oldId Source record identifier.
     * @return void
     * @throws RuntimeException If insertion fails.
     */
    private function insert(string $table, object $row, string $label, int $oldId): void
    {
        if (!$this->database->insertObject($table, $row)) {
            throw new RuntimeException('Unable to store imported ' . $label . ' ID ' . $oldId . '.', 500);
        }
    }

    /**
     * Copy scalar or null source properties supported by the installed target
     * schema while excluding the source primary key and local audit/checkout
     * information. Reuse the column metadata
     * supplied by the current detail stage instead of querying for every row.
     * @param object $source Imported detail record.
     * @param array<string,mixed> $columns Installed target table columns.
     * @return object Schema-compatible insert record.
     */
    private function filterSourceFields(object $source, array $columns): object
    {
        return XmlImportFieldFilter::filterSourceFields($source, $columns, ['id', 'checked_out', 'checked_out_time', 'modified', 'modified_by'], false);
    }

    /**
     * Build an escaped HTML success message identifying the imported source record and its target match.
     * @param string $label Record type.
     * @param int $oldId Source record identifier.
     * @param int $matchId Target match identifier.
     * @return string HTML success message.
     */
    private function createdMessage(string $label, int $oldId, int $matchId): string
    {
        return '<span style="color:green">Created new ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . ' data: </span><strong>' . htmlspecialchars((string) $oldId, ENT_QUOTES, 'UTF-8')
            . '</strong> / Match <strong>' . htmlspecialchars((string) $matchId, ENT_QUOTES, 'UTF-8')
            . '</strong><br />';
    }

    /**
     * Build an escaped HTML warning identifying a source detail record skipped because a required relation could not be resolved.
     * @param string $label Record type.
     * @param int $oldId Source record identifier.
     * @return string HTML warning message.
     */
    private function skippedMessage(string $label, int $oldId): string
    {
        return '<span style="color:red">Skipping ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . ' ID <strong>' . htmlspecialchars((string) $oldId, ENT_QUOTES, 'UTF-8')
            . '</strong>; a required imported relation could not be resolved, its team is inconsistent or its position is invalid.</span><br />';
    }
}
