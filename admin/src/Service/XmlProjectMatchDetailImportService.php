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
     * Execute the requested cumulative XML import stages 26 through 29 for match players, staff, referees and events using resolved source-to-target relation maps. Collect an HTML report for each executed stage.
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

        if (version_compare($step, '26', 'ge')) {
            $messages['Importing match-player data:'] = $this->importMatchPlayers(
                $parsedData,
                $matchMap,
                $teamPlayerMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '27', 'ge')) {
            $messages['Importing match-staff data:'] = $this->importMatchStaff(
                $parsedData,
                $matchMap,
                $teamStaffMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '28', 'ge')) {
            $messages['Importing match-referee data:'] = $this->importMatchReferees(
                $parsedData,
                $matchMap,
                $projectRefereeMap,
                $projectPositionMap
            );
        }

        if (version_compare($step, '29', 'ge')) {
            $messages['Importing match-event data:'] = $this->importMatchEvents(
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
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $teamPlayerMap Team-player identifier map.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchPlayers(
        array $parsedData,
        array $matchMap,
        array $teamPlayerMap,
        array $projectPositionMap
    ): string {
        $message = '';

        foreach (array_values((array) ($parsedData['matchplayer'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = self::positiveId($source->id ?? null);
            $oldMatchId = self::positiveId($source->match_id ?? null);
            $oldTeamPlayerId = self::positiveId($source->teamplayer_id ?? null);
            $matchId = self::positiveId($matchMap[$oldMatchId] ?? null);
            $teamPlayerId = self::positiveId($teamPlayerMap[$oldTeamPlayerId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldTeamPlayerId <= 0 || $teamPlayerId <= 0) {
                $message .= $this->skippedMessage('match-player', $oldId);
                continue;
            }

            $row = $this->filterSourceFields($source, '#__sportsmanagement_match_player');
            $row->match_id = $matchId;
            $row->teamplayer_id = $teamPlayerId;

            $oldPositionId = self::positiveId($source->project_position_id ?? null);
            $row->project_position_id = $oldPositionId > 0
                ? self::positiveId($projectPositionMap[$oldPositionId] ?? null)
                : 0;

            $oldInForId = self::positiveId($source->in_for ?? null);
            $row->in_for = $oldInForId > 0
                ? (self::positiveId($teamPlayerMap[$oldInForId] ?? null) ?: null)
                : null;

            $this->insert('#__sportsmanagement_match_player', $row, 'match-player', $oldId);
            $message .= $this->createdMessage('match-player', $oldId, $matchId);
        }

        return $message;
    }

    /**
     * Insert match-staff records with mapped match, staff and optional project-position identifiers, skipping records whose required references cannot be resolved.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $teamStaffMap Team-staff identifier map.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchStaff(
        array $parsedData,
        array $matchMap,
        array $teamStaffMap,
        array $projectPositionMap
    ): string {
        $message = '';

        foreach (array_values((array) ($parsedData['matchstaff'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = self::positiveId($source->id ?? null);
            $oldMatchId = self::positiveId($source->match_id ?? null);
            $oldTeamStaffId = self::positiveId($source->team_staff_id ?? null);
            $matchId = self::positiveId($matchMap[$oldMatchId] ?? null);
            $teamStaffId = self::positiveId($teamStaffMap[$oldTeamStaffId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldTeamStaffId <= 0 || $teamStaffId <= 0) {
                $message .= $this->skippedMessage('match-staff', $oldId);
                continue;
            }

            $row = $this->filterSourceFields($source, '#__sportsmanagement_match_staff');
            $row->match_id = $matchId;
            $row->team_staff_id = $teamStaffId;

            $oldPositionId = self::positiveId($source->project_position_id ?? null);
            $row->project_position_id = $oldPositionId > 0
                ? self::positiveId($projectPositionMap[$oldPositionId] ?? null)
                : 0;

            $this->insert('#__sportsmanagement_match_staff', $row, 'match-staff', $oldId);
            $message .= $this->createdMessage('match-staff', $oldId, $matchId);
        }

        return $message;
    }

    /**
     * Insert match-referee assignments using mapped match and project-referee identifiers and optional position mappings. Report unresolved required references without inserting those records.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $projectRefereeMap Project-referee identifier map.
     * @param array<int,int> $projectPositionMap Project-position identifier map.
     * @return string HTML import report.
     */
    private function importMatchReferees(
        array $parsedData,
        array $matchMap,
        array $projectRefereeMap,
        array $projectPositionMap
    ): string {
        $message = '';

        foreach (array_values((array) ($parsedData['matchreferee'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = self::positiveId($source->id ?? null);
            $oldMatchId = self::positiveId($source->match_id ?? null);
            $oldRefereeId = self::positiveId($source->project_referee_id ?? null);
            $matchId = self::positiveId($matchMap[$oldMatchId] ?? null);
            $refereeId = self::positiveId($projectRefereeMap[$oldRefereeId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0 || $oldRefereeId <= 0 || $refereeId <= 0) {
                $message .= $this->skippedMessage('match-referee', $oldId);
                continue;
            }

            $row = $this->filterSourceFields($source, '#__sportsmanagement_match_referee');
            $row->match_id = $matchId;
            $row->project_referee_id = $refereeId;

            $oldPositionId = self::positiveId($source->project_position_id ?? null);
            $row->project_position_id = $oldPositionId > 0
                ? self::positiveId($projectPositionMap[$oldPositionId] ?? null)
                : 0;

            $this->insert('#__sportsmanagement_match_referee', $row, 'match-referee', $oldId);
            $message .= $this->createdMessage('match-referee', $oldId, $matchId);
        }

        return $message;
    }

    /**
     * Insert match events with mapped match, project-team, event-type and optional player references. Skip events with missing required mappings or unresolved nonzero player references.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $matchMap Match identifier map.
     * @param array<int,int> $projectTeamMap Project-team identifier map.
     * @param array<int,int> $teamPlayerMap Team-player identifier map.
     * @param array<int,int> $eventMap Event-type identifier map.
     * @return string HTML import report.
     */
    private function importMatchEvents(
        array $parsedData,
        array $matchMap,
        array $projectTeamMap,
        array $teamPlayerMap,
        array $eventMap
    ): string {
        $message = '';

        foreach (array_values((array) ($parsedData['matchevent'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = self::positiveId($source->id ?? null);
            $oldMatchId = self::positiveId($source->match_id ?? null);
            $oldProjectTeamId = self::positiveId($source->projectteam_id ?? null);
            $oldTeamPlayerId = self::positiveId($source->teamplayer_id ?? null);
            $oldTeamPlayerId2 = self::positiveId($source->teamplayer_id2 ?? null);
            $oldEventId = self::positiveId($source->event_type_id ?? null);

            $matchId = self::positiveId($matchMap[$oldMatchId] ?? null);
            $projectTeamId = self::positiveId($projectTeamMap[$oldProjectTeamId] ?? null);
            $teamPlayerId = $oldTeamPlayerId > 0 ? self::positiveId($teamPlayerMap[$oldTeamPlayerId] ?? null) : 0;
            $teamPlayerId2 = $oldTeamPlayerId2 > 0 ? self::positiveId($teamPlayerMap[$oldTeamPlayerId2] ?? null) : 0;
            $eventId = self::positiveId($eventMap[$oldEventId] ?? null);

            if ($oldMatchId <= 0 || $matchId <= 0
                || $oldProjectTeamId <= 0 || $projectTeamId <= 0
                || (!self::isAbsentId($source->teamplayer_id ?? null) && $teamPlayerId <= 0)
                || (!self::isAbsentId($source->teamplayer_id2 ?? null) && $teamPlayerId2 <= 0)
                || $oldEventId <= 0 || $eventId <= 0
            ) {
                $message .= $this->skippedMessage('match-event', $oldId);
                continue;
            }

            $row = $this->filterSourceFields($source, '#__sportsmanagement_match_event');
            $row->match_id = $matchId;
            $row->projectteam_id = $projectTeamId;
            $row->teamplayer_id = $teamPlayerId;
            $row->teamplayer_id2 = $teamPlayerId2;
            $row->event_type_id = $eventId;

            $this->insert('#__sportsmanagement_match_event', $row, 'match-event', $oldId);
            $message .= $this->createdMessage('match-event', $oldId, $matchId);
        }

        return $message;
    }

    /**
     * Parse positive integer identifiers without implicit PHP type coercion.
     * Accept zero-padded decimal strings and reject malformed or overflowing values.
     * @param mixed $value Source or resolved database identifier.
     * @return int Positive identifier, or zero when absent or invalid.
     */
    private static function positiveId(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }

        if (!is_string($value) || strlen($value) > 128 || preg_match('/^[0-9]+$/D', $value) !== 1) {
            return 0;
        }

        $id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Distinguish an optional empty ID from a malformed nonempty reference.
     * @param mixed $value Original optional XML identifier.
     * @return bool Whether the reference is absent.
     */
    private static function isAbsentId(mixed $value): bool
    {
        return $value === null || $value === '' || $value === 0
            || (is_string($value) && preg_match('/^0+$/D', $value) === 1);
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
     * Copy scalar or null source properties supported by the installed target table while excluding the source primary key.
     * @param object $source Imported detail record.
     * @param string $table Target table name.
     * @return object Schema-compatible insert record.
     */
    private function filterSourceFields(object $source, string $table): object
    {
        $columns = $this->database->getTableColumns($table);
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            if ($field === 'id' || (!is_scalar($value) && $value !== null)) {
                continue;
            }

            if (array_key_exists((string) $field, $columns)) {
                $row->{$field} = $value;
            }
        }

        return $row;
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
            . '</strong>; a required imported relation could not be resolved.</span><br />';
    }
}
