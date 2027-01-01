<?php
/**
 * Native Joomla 5/6 mutation service for frontend match actions.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Native Joomla 5/6 data service for the frontend edit-match AJAX actions.
 *
 * The legacy match model mixed two database policies. Substitution writes used
 * sportsmanagementHelper::getDBConnection(), while event/comment writes used
 * Joomla's default database directly. Both connections are injected explicitly
 * here so the migration preserves that existing behaviour.
 */
final class MatchMutationService
{
    private const MATCH_ROSTER_SUBSTITUTE_IN = 1;
    private const MATCH_ROSTER_SUBSTITUTE_OUT = 2;

    /**
     * Initialise the match mutation service with authorised runtime context.
     * Retains Joomla and SportsManagement database connections along with the identity performing edits and the modification timestamp for subsequent event, substitution and commentary writes.
     * @param DatabaseInterface $joomlaDatabase Joomla-managed connection for event and commentary writes.
     * @param DatabaseInterface $sportsDatabase SportsManagement match data connection.
     * @param int $userId Authenticated actor responsible for edits.
     * @param string $modified Modification timestamp recorded on changed rows.
     */
    public function __construct(
        private readonly DatabaseInterface $joomlaDatabase,
        private readonly DatabaseInterface $sportsDatabase,
        private readonly int $userId,
        private readonly string $modified
    ) {
    }

    /**
     * Validate and persist an event associated with a match and project team.
     * Checks submitted identifiers and event values, stores an event row and creates the associated statistics entry when the event type requires one.
     * @param array $data Posted match, team, player, event and timing fields.
     * @return int|false Saved event identifier or false on validation/write failure.
     */
    public function saveEvent(array $data): int|false
    {
        $matchId = self::positiveId($data['match_id'] ?? null);
        $projectTeamId = self::positiveId($data['projectteam_id'] ?? null);
        $eventTypeId = self::positiveId($data['event_type_id'] ?? null);
        $teamPlayerId = self::positiveId($data['teamplayer_id'] ?? 0, true);

        if ($matchId === null || $projectTeamId === null
            || $eventTypeId === null || $teamPlayerId === null
            || !is_scalar($data['event_sum'] ?? null)
            || !is_scalar($data['event_time'] ?? '')
            || !is_scalar($data['notice'] ?? '')
            || !is_scalar($data['notes'] ?? '')) {
            return false;
        }

        if (!empty($data['useeventtime']) && empty($data['event_time'])) {
            return false;
        }

        if (empty($data['event_sum'])) {
            return false;
        }

        $db = $this->joomlaDatabase;
        $transactionStarted = false;

        try {
            if (empty($data['doubleevents'])) {
                $eventTime = (string) ($data['event_time'] ?? '');
                $eventSum = (string) ($data['event_sum'] ?? '');
                $query = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_match_event'))
                    ->where($db->quoteName('match_id') . ' = :matchId')
                    ->where($db->quoteName('projectteam_id') . ' = :projectTeamId')
                    ->where($db->quoteName('teamplayer_id') . ' = :teamPlayerId')
                    ->where($db->quoteName('event_time') . ' = :eventTime')
                    ->where($db->quoteName('event_sum') . ' = :eventSum')
                    ->bind(':matchId', $matchId, ParameterType::INTEGER)
                    ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
                    ->bind(':teamPlayerId', $teamPlayerId, ParameterType::INTEGER)
                    ->bind(':eventTime', $eventTime, ParameterType::STRING)
                    ->bind(':eventSum', $eventSum, ParameterType::STRING);
                $db->setQuery($query, 0, 1);

                if ($db->loadResult()) {
                    return false;
                }
            }

            $event = new \stdClass();
            $event->match_id = $matchId;
            $event->projectteam_id = $projectTeamId;
            $event->teamplayer_id = $teamPlayerId;
            $event->event_time = (string) ($data['event_time'] ?? '');
            $event->event_type_id = $eventTypeId;
            $event->event_sum = (string) ($data['event_sum'] ?? '');
            $event->notice = (string) ($data['notice'] ?? '');
            $event->notes = (string) ($data['notes'] ?? '');
            $event->modified = $this->modified;
            $event->modified_by = $this->userId;

            // The event and any derived match statistic form one logical write.
            // Roll both back when the statistic insert or lookup fails, rather
            // than reporting failure after persisting an orphan event.
            $db->transactionStart();
            $transactionStarted = true;
            $db->insertObject('#__sportsmanagement_match_event', $event);
            $eventId = (int) $db->insertid();

            if ($eventId <= 0) {
                throw new \RuntimeException('Match event insert returned no ID.');
            }

            $this->createEventStatisticIfNeeded($data);
            $db->transactionCommit();
            $transactionStarted = false;

            return $eventId;
        } catch (\Throwable $e) {
            if ($transactionStarted) {
                try {
                    $db->transactionRollback();
                } catch (\Throwable $rollbackError) {
                    $this->logFailure($rollbackError);
                }
            }

            $this->logFailure($e);
            return false;
        }
    }

    /** Zeilen-ID der zuletzt gespeicherten Auswechslung; das Skript braucht sie für „Löschen". */
    private int $lastSubstitutionId = 0;

    /** Zeilen-ID der zuletzt gespeicherten Auswechslung. */
    public function lastSubstitutionId(): int
    {
        return $this->lastSubstitutionId;
    }

    /**
     * Save an incoming/outgoing player substitution for a match.
     * Validates both player identifiers and relation context before persisting the linked substitution records needed by SportsManagement match statistics.
     * @param array $data Substitution, match and player identifiers submitted by the editor.
     * @return bool Whether the substitution was stored successfully.
     */
    public function saveSubstitution(array $data): bool
    {
        $this->lastSubstitutionId = 0;
        // Preserve the legacy validation contract. Although the historical
        // implementation contains fallback branches for zero values, they are
        // unreachable after these checks and therefore are not broadened here.
        $playerIn = self::positiveId($data['in'] ?? null);
        $playerOut = self::positiveId($data['out'] ?? null);
        $matchId = self::positiveId($data['matchid'] ?? null);
        $positionId = self::positiveId($data['project_position_id'] ?? null);

        if ($playerIn === null || $playerOut === null
            || $playerIn === $playerOut || $matchId === null || $positionId === null
            || !is_scalar($data['in_out_time'] ?? null)
            || (string) $data['in_out_time'] === '') {
            return false;
        }

        $inOutTime = (string) $data['in_out_time'];
        $db = $this->sportsDatabase;

        try {
            // Both roster players must belong to the same participating project team,
            // and the selected project position must belong to this fixture's project.
            $scope = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__sportsmanagement_match', 'm'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.project_id') . ' = ' . $db->quoteName('r.project_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'pi') . ' ON ' . $db->quoteName('pi.id') . ' = :playerIn AND ' . $db->quoteName('pi.team_id') . ' = ' . $db->quoteName('st.team_id') . ' AND ' . $db->quoteName('pi.season_id') . ' = ' . $db->quoteName('st.season_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'po') . ' ON ' . $db->quoteName('po.id') . ' = :playerOut AND ' . $db->quoteName('po.team_id') . ' = ' . $db->quoteName('st.team_id') . ' AND ' . $db->quoteName('po.season_id') . ' = ' . $db->quoteName('st.season_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'pp') . ' ON ' . $db->quoteName('pp.project_id') . ' = ' . $db->quoteName('r.project_id'))
                ->where($db->quoteName('m.id') . ' = :matchId')
                ->where($db->quoteName('pp.id') . ' = :positionId')
                ->where($db->quoteName('pt.id') . ' IN (' . $db->quoteName('m.projectteam1_id') . ', ' . $db->quoteName('m.projectteam2_id') . ')')
                ->bind(':playerIn', $playerIn, ParameterType::INTEGER)
                ->bind(':playerOut', $playerOut, ParameterType::INTEGER)
                ->bind(':matchId', $matchId, ParameterType::INTEGER)
                ->bind(':positionId', $positionId, ParameterType::INTEGER);
            $db->setQuery($scope);
            if ((int) $db->loadResult() !== 1) {
                return false;
            }

            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_match_player'))
                ->where($db->quoteName('match_id') . ' = :matchId')
                ->where($db->quoteName('teamplayer_id') . ' = :playerIn')
                ->where($db->quoteName('in_for') . ' = :playerOut')
                ->where($db->quoteName('in_out_time') . ' = :inOutTime')
                ->where($db->quoteName('came_in') . ' = ' . self::MATCH_ROSTER_SUBSTITUTE_IN)
                ->bind(':matchId', $matchId, ParameterType::INTEGER)
                ->bind(':playerIn', $playerIn, ParameterType::INTEGER)
                ->bind(':playerOut', $playerOut, ParameterType::INTEGER)
                ->bind(':inOutTime', $inOutTime, ParameterType::STRING);
            $db->setQuery($query, 0, 1);

            if ($db->loadResult()) {
                return false;
            }

            $incoming = new \stdClass();
            $incoming->match_id = $matchId;
            $incoming->came_in = self::MATCH_ROSTER_SUBSTITUTE_IN;
            $incoming->teamplayer_id = $playerIn;
            $incoming->in_for = $playerOut > 0 ? $playerOut : 0;
            $incoming->in_out_time = $inOutTime;
            $incoming->project_position_id = $positionId;
            $incoming->modified = $this->modified;
            $incoming->modified_by = $this->userId;
            if ($db->insertObject('#__sportsmanagement_match_player', $incoming, 'id') === false) {
                return false;
            }
            $this->lastSubstitutionId = (int) ($incoming->id ?? $db->insertid());

            // Kept for parity with the historic method even though the legacy
            // validation above makes this branch unreachable for current calls.
            if ($playerOut > 0 && $playerIn === 0) {
                $outgoing = new \stdClass();
                $outgoing->match_id = $matchId;
                $outgoing->came_in = self::MATCH_ROSTER_SUBSTITUTE_OUT;
                $outgoing->teamplayer_id = $playerOut;
                $outgoing->in_out_time = $inOutTime;
                $outgoing->project_position_id = $positionId;
                $outgoing->out = 1;
                $outgoing->modified = $this->modified;
                $outgoing->modified_by = $this->userId;
                $db->insertObject('#__sportsmanagement_match_player', $outgoing);
            }

            return $this->lastSubstitutionId > 0;
        } catch (\Throwable $e) {
            $this->lastSubstitutionId = 0;
            $this->logFailure($e);
            return false;
        }
    }

    /**
     * Remove a substitution without accidentally deleting unrelated player rows.
     * Validates the substitution identifier, resolves its actual linked incoming/outgoing records and removes only the relevant match player relations.
     * @param int $substitutionId Existing substitution record identifier.
     * @return bool Whether removal succeeded.
     */
    public function removeSubstitution(int $substitutionId): bool
    {
        if ($substitutionId <= 0) {
            return false;
        }

        $db = $this->sportsDatabase;

        try {
            // Deleting id + 1 is unsafe: another edit may have inserted a
            // different match player's row between the two substitutions.
            $incomingQuery = $db->createQuery()
                ->select([
                    $db->quoteName('match_id'),
                    $db->quoteName('in_for'),
                    $db->quoteName('in_out_time'),
                    $db->quoteName('project_position_id'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_player'))
                ->where($db->quoteName('id') . ' = :substitutionId')
                ->where($db->quoteName('came_in') . ' = ' . self::MATCH_ROSTER_SUBSTITUTE_IN)
                ->bind(':substitutionId', $substitutionId, ParameterType::INTEGER);
            $db->setQuery($incomingQuery, 0, 1);
            $incoming = $db->loadObject();

            if (!$incoming) {
                return false;
            }

            $ids = [$substitutionId];
            $matchId = (int) ($incoming->match_id ?? 0);
            $outPlayerId = (int) ($incoming->in_for ?? 0);
            $positionId = (int) ($incoming->project_position_id ?? 0);
            $substitutionTime = (string) ($incoming->in_out_time ?? '');

            if ($matchId > 0 && $outPlayerId > 0 && $positionId > 0 && $substitutionTime !== '') {
                $outgoingQuery = $db->createQuery()
                    ->select($db->quoteName('id'))
                    ->from($db->quoteName('#__sportsmanagement_match_player'))
                    ->where($db->quoteName('match_id') . ' = :matchId')
                    ->where($db->quoteName('teamplayer_id') . ' = :outPlayerId')
                    ->where($db->quoteName('project_position_id') . ' = :positionId')
                    ->where($db->quoteName('in_out_time') . ' = :substitutionTime')
                    ->where($db->quoteName('came_in') . ' = ' . self::MATCH_ROSTER_SUBSTITUTE_OUT)
                    ->bind(':matchId', $matchId, ParameterType::INTEGER)
                    ->bind(':outPlayerId', $outPlayerId, ParameterType::INTEGER)
                    ->bind(':positionId', $positionId, ParameterType::INTEGER)
                    ->bind(':substitutionTime', $substitutionTime, ParameterType::STRING);
                $db->setQuery($outgoingQuery, 0, 2);
                $outgoingIds = array_values(array_unique(array_map('intval', $db->loadColumn() ?: [])));

                // Ambiguous legacy substitutions must be resolved manually.
                if (count($outgoingIds) > 1) {
                    return false;
                }

                if ($outgoingIds !== []) {
                    $ids[] = $outgoingIds[0];
                }
            }

            $db->transactionStart();
            try {
                $query = $db->createQuery()
                    ->delete($db->quoteName('#__sportsmanagement_match_player'))
                    ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
                $db->setQuery($query);
                $db->execute();
                $db->transactionCommit();
            } catch (\Throwable $error) {
                $db->transactionRollback();
                throw $error;
            }

            return true;
        } catch (\Throwable $error) {
            $this->logFailure($error);
            return false;
        }
    }

    /**
     * Create a validated match timeline or commentary entry.
     * Requires match, event time and note values, sanitises the remaining submitted fields and writes the resulting commentary record through Joomla's database API.
     * @param array $data Match ID, time, note and optional commentary metadata.
     * @return int|false Saved commentary ID or false when rejected or unsuccessful.
     */
    public function saveComment(array $data): int|false
    {
        $matchId = self::positiveId($data['match_id'] ?? null);

        if ($matchId === null
            || !is_scalar($data['event_time'] ?? null)
            || !is_scalar($data['notes'] ?? null)
            || !is_scalar($data['type'] ?? '')
            || empty($data['event_time']) || empty($data['notes'])) {
            return false;
        }

        $db = $this->joomlaDatabase;

        try {
            $comment = new \stdClass();
            $comment->event_time = (string) ($data['event_time'] ?? '');
            $comment->match_id = $matchId;
            $comment->type = (string) ($data['type'] ?? '');
            $comment->notes = (string) ($data['notes'] ?? '');
            $comment->modified = $this->modified;
            $comment->modified_by = $this->userId;

            $db->insertObject('#__sportsmanagement_match_commentary', $comment);
            $commentId = (int) $db->insertid();

            return $commentId > 0 ? $commentId : false;
        } catch (\Throwable $e) {
            $this->logFailure($e);
            return false;
        }
    }

    /**
     * Remove one SportsManagement match event by its explicit identifier.
     * Uses the shared bounded deletion method against the match-event table rather than building a database query from untrusted table input.
     * @param int $eventId Existing event identifier.
     * @return bool Whether the event deletion succeeded.
     */
    public function deleteEvent(int $eventId): bool
    {
        return $this->deleteById($this->joomlaDatabase, '#__sportsmanagement_match_event', $eventId);
    }

    /**
     * Remove a single match commentary record by identifier.
     * Delegates to the shared parameter-bound deletion routine for the match commentary table.
     * @param int $commentaryId Existing commentary record identifier.
     * @return bool Whether the commentary deletion succeeded.
     */
    public function deleteCommentary(int $commentaryId): bool
    {
        return $this->deleteById($this->joomlaDatabase, '#__sportsmanagement_match_commentary', $commentaryId);
    }

    /**
     * Maintain match statistics when saving an event that carries a statistic.
     * Looks up the event type's statistic mapping, resolves the affected player and match, and creates the corresponding statistic record only when required.
     * @param array $data Saved event identifiers and statistic-related values.
     * @return void
     */
    private function createEventStatisticIfNeeded(array $data): void
    {
        $db = $this->joomlaDatabase;
        $matchId = (int) ($data['match_id'] ?? 0);
        $teamPlayerId = (int) ($data['teamplayer_id'] ?? 0);
        $eventTypeId = (int) ($data['event_type_id'] ?? 0);
        $statisticId = 0;
        $statisticValue = 0;

        $query = $db->createQuery()
            ->select([
                $db->quoteName('st.id'),
                $db->quoteName('st.params'),
                $db->quoteName('st.class'),
            ])
            ->from($db->quoteName('#__sportsmanagement_statistic', 'st'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_position_statistic', 'possta')
                . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('possta.statistic_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_match_player', 'matplay')
                . ' ON ' . $db->quoteName('matplay.project_position_id') . ' = ' . $db->quoteName('possta.position_id')
            )
            ->where($db->quoteName('matplay.match_id') . ' = :matchId')
            ->where($db->quoteName('matplay.teamplayer_id') . ' = :teamPlayerId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind(':teamPlayerId', $teamPlayerId, ParameterType::INTEGER);
        $db->setQuery($query);
        $statistics = $db->loadObjectList() ?: [];

        foreach ($statistics as $statistic) {
            if ((string) ($statistic->class ?? '') !== 'basic') {
                continue;
            }

            $params = json_decode((string) ($statistic->params ?? ''), true);

            if (!is_array($params) || (int) ($params['event_id'] ?? 0) !== $eventTypeId) {
                continue;
            }

            $statisticId = (int) ($statistic->id ?? 0);
            $statisticValue = $params['event_value'] ?? 0;
        }

        if (!$statisticId || !$statisticValue) {
            return;
        }

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_match_statistic'))
            ->where($db->quoteName('match_id') . ' = :matchId')
            ->where($db->quoteName('teamplayer_id') . ' = :teamPlayerId')
            ->where($db->quoteName('statistic_id') . ' = :statisticId')
            ->bind(':matchId', $matchId, ParameterType::INTEGER)
            ->bind(':teamPlayerId', $teamPlayerId, ParameterType::INTEGER)
            ->bind(':statisticId', $statisticId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        if ($db->loadResult()) {
            return;
        }

        $record = new \stdClass();
        $record->match_id = $matchId;
        $record->projectteam_id = (int) ($data['projectteam_id'] ?? 0);
        $record->teamplayer_id = $teamPlayerId;
        $record->statistic_id = $statisticId;
        $record->value = $statisticValue;
        $record->modified = $this->modified;
        $record->modified_by = $this->userId;
        $db->insertObject('#__sportsmanagement_match_statistic', $record);
    }

    /**
     * Delete one validated row using Joomla's parameter-bound query builder.
     * Rejects nonpositive IDs, quotes the fixed target table, binds the record identifier and logs database errors without disclosing them in responses.
     * @param DatabaseInterface $db Database connection owning the target record.
     * @param string $table Internal SportsManagement table name.
     * @param int $id Positive identifier of the row to remove.
     * @return bool Whether the deletion was successful.
     */
    private function deleteById(DatabaseInterface $db, string $table, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        try {
            $query = $db->createQuery()
                ->delete($db->quoteName($table))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query);
            $db->execute();

            return true;
        } catch (\Throwable $e) {
            $this->logFailure($e);
            return false;
        }
    }

    /** Prevent malformed POST values from being silently cast to unrelated IDs. */
    private static function positiveId(mixed $value, bool $allowZero = false): ?int
    {
        $minimum = $allowZero ? 0 : 1;

        if (is_int($value)) {
            return $value >= $minimum ? $value : null;
        }

        if (!is_string($value)
            || !preg_match($allowZero ? '/^(?:0|[1-9][0-9]*)$/D' : '/^[1-9][0-9]*$/D', $value)) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);

        return $id === false ? null : $id;
    }

    /**
     * Record an unexpected match-write failure in the component's error log.
     * Logs the exception details for server-side diagnostics while allowing mutation callers to return safe public errors.
     * @param \Throwable $e Exception raised during a database mutation.
     * @return void
     */
    private function logFailure(\Throwable $e): void
    {
        Log::add($e->getMessage(), Log::ERROR, 'jsmerror');
    }
}
