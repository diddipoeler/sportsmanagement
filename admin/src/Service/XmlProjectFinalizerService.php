<?php
/**
 * Joomla 5/6 native project XML import finalizer.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Converts imported staging members to the final seasonal data structure.
 */
final class XmlProjectFinalizerService
{
    /** @var array<string,int> Seasonal person IDs resolved during finalization. */
    private array $seasonPersonCache = [];

    /** Maximum detailed success entries in one finalization report. */
    private const SUCCESS_DETAIL_LIMIT = 1000;

    private int $successDetails = 0;
    private array $omittedSuccesses = [];
    private array $seasonTeamCache = [];
    private array $seasonTeamPersonCache = [];

    /** @var array<string,bool> Verified person/project-position assignments. */
    private array $projectPositionCache = [];

    /** @var array<string,array> Installed columns per destination table. */
    private array $tableColumnCache = [];

    /**
     * Initialise the XML project finalizer with the database containing imported project and staging records.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Convert staged project members and referees to seasonal assignments, remap match references, remove processed team staging rows and recalculate round dates for the supplied project.
     * @param int $projectId Imported project identifier.
     * @param int $seasonId Associated season identifier.
     * @return array{messages:array<string,string>} Finalization report.
     * @throws RuntimeException If the scope is missing or a required write fails.
     */
    public function finalize(int $projectId, int $seasonId): array
    {
        if ($projectId <= 0 || $seasonId <= 0) {
            throw new RuntimeException('Missing project/season for XML import finalization.', 400);
        }

        $this->resetLookupCaches();
        $this->successDetails = 0;
        $this->omittedSuccesses = [];
        try {
            $message = '';
            $matchIds = $this->loadProjectMatchIds($projectId);
            $message .= $this->finalizeReferees($projectId, $seasonId);
            $projectTeamIds = [];
            $playerMap = [];
            $staffMap = [];

            foreach ($this->loadProjectTeams($projectId) as $projectTeam) {
                $projectTeamId = XmlImportIdentifier::positiveId($projectTeam->id ?? null);
                $seasonTeamId = XmlImportIdentifier::positiveId($projectTeam->team_id ?? null);

                if ($projectTeamId <= 0 || $seasonTeamId <= 0) {
                    continue;
                }

                $teamId = $this->resolveTeamId($seasonTeamId, $seasonId);

                if ($teamId <= 0) {
                    $message .= $this->skippedMessage('project-team finalization', $projectTeamId);
                    continue;
                }

                $projectTeamIds[] = $projectTeamId;
                $message .= $this->finalizeMembers(
                    '#__sportsmanagement_team_player',
                    $projectTeamId,
                    $projectId,
                    $seasonId,
                    $teamId,
                    1,
                    $playerMap
                );
                $message .= $this->finalizeMembers(
                    '#__sportsmanagement_team_staff',
                    $projectTeamId,
                    $projectId,
                    $seasonId,
                    $teamId,
                    2,
                    $staffMap
                );
            }

            // Apply each reference map simultaneously, preventing staging IDs
            // that overlap final seasonal IDs from being remapped a second time.
            foreach ([
                ['#__sportsmanagement_match_player', 'teamplayer_id', $playerMap],
                ['#__sportsmanagement_match_player', 'in_for', $playerMap],
                ['#__sportsmanagement_match_event', 'teamplayer_id', $playerMap],
                ['#__sportsmanagement_match_event', 'teamplayer_id2', $playerMap],
                ['#__sportsmanagement_match_staff', 'team_staff_id', $staffMap],
            ] as [$table, $field, $map]) {
                $this->remapMemberReferences($table, $field, $map, $matchIds);
            }

            $this->deleteProjectStagingRows('#__sportsmanagement_team_player', $projectTeamIds);
            $this->deleteProjectStagingRows('#__sportsmanagement_team_staff', $projectTeamIds);
            $this->updateRoundDates($projectId);

            foreach ($this->omittedSuccesses as $label => $count) {
                $message .= '<span style="color:green">Additional prepared '
                    . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ': </span><strong>'
                    . $count . '</strong><br />';
            }

            return ['messages' => ['Finalizing project member data:' => $message]];
        } finally {
            $this->successDetails = 0;
            $this->omittedSuccesses = [];
            $this->resetLookupCaches();
        }
    }

    /**
     * Clear transient lookup results before and after each finalization.
     * Never reuse cached identifiers or schema metadata across imports, even
     * when a database failure interrupts the preceding finalization.
     * @return void
     */
    private function resetLookupCaches(): void
    {
        $this->seasonPersonCache = [];
        $this->seasonTeamCache = [];
        $this->seasonTeamPersonCache = [];
        $this->projectPositionCache = [];
        $this->tableColumnCache = [];
    }

    /**
     * Read the match identifiers belonging to rounds of the specified project to scope subsequent reference updates.
     * @param int $projectId Project identifier.
     * @return list<int> Match identifiers.
     */
    private function loadProjectMatchIds(int $projectId): array
    {
        $query = $this->database->createQuery()
            ->select($this->database->quoteName('m.id'))
            ->from($this->database->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $this->database->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $this->database->quoteName('r.id') . ' = ' . $this->database->quoteName('m.round_id')
            )
            ->where($this->database->quoteName('r.project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $this->database->setQuery($query);

        return array_values(array_unique(array_filter(
            array_map([XmlImportIdentifier::class, 'positiveId'], $this->database->loadColumn() ?: [])
        )));
    }

    /**
     * Yield project-team identifiers and seasonal references in ascending immutable ID order, loading at most 500 rows per query. Materialize each page before yielding so nested member queries can safely use the same connection.
     * @param int $projectId Project identifier.
     * @return \Generator<int,object> Project-team records.
     * @throws RuntimeException If the page cursor does not advance.
     */
    private function loadProjectTeams(int $projectId): \Generator
    {
        $cursor = 0;

        do {
            $query = $this->database->createQuery()
                ->select([
                    $this->database->quoteName('id'),
                    $this->database->quoteName('team_id'),
                ])
                ->from($this->database->quoteName('#__sportsmanagement_project_team'))
                ->where($this->database->quoteName('project_id') . ' = :projectId')
                ->where($this->database->quoteName('id') . ' > :cursor')
                ->order($this->database->quoteName('id') . ' ASC')
                ->bind(':projectId', $projectId, ParameterType::INTEGER)
                ->bind(':cursor', $cursor, ParameterType::INTEGER);
            $this->database->setQuery($query, 0, 500);
            $teams = $this->database->loadObjectList() ?: [];

            foreach ($teams as $team) {
                $id = XmlImportIdentifier::positiveId($team->id ?? null);

                if ($id <= $cursor) {
                    throw new RuntimeException('Invalid project team cursor during finalization.', 500);
                }

                $cursor = $id;
                yield $team;
            }
        } while (count($teams) === 500);
    }

    /**
     * Resolve each imported project referee to a season-person assignment of referee type and update the referee's person reference. Read up to 500 project-scoped rows in ascending immutable referee ID order per query so updating person_id cannot affect pagination.
     * @param int $projectId Project identifier.
     * @param int $seasonId Season identifier.
     * @return string HTML report of prepared assignments.
     * @throws RuntimeException If a referee update fails.
     */
    private function finalizeReferees(int $projectId, int $seasonId): string
    {
        $message = '';
        $cursor = 0;

        do {
            $query = $this->database->createQuery()
                ->select([
                    $this->database->quoteName('id'),
                    $this->database->quoteName('person_id'),
                    $this->database->quoteName('picture'),
                ])
                ->from($this->database->quoteName('#__sportsmanagement_project_referee'))
                ->where($this->database->quoteName('project_id') . ' = :projectId')
                ->bind(':projectId', $projectId, ParameterType::INTEGER)
                ->where($this->database->quoteName('id') . ' > :cursor')
                ->order($this->database->quoteName('id') . ' ASC')
                ->bind(':cursor', $cursor, ParameterType::INTEGER);
            $this->database->setQuery($query, 0, 500);
            $referees = $this->database->loadObjectList() ?: [];

            foreach ($referees as $referee) {
                $personId = XmlImportIdentifier::positiveId($referee->person_id ?? null);
                $refereeId = XmlImportIdentifier::positiveId($referee->id ?? null);

                if ($personId <= 0 || $refereeId <= $cursor) {
                    throw new RuntimeException('Invalid imported referee reference during finalization.', 500);
                }

                $cursor = $refereeId;

                $seasonPersonId = $this->resolveSeasonPerson(
                    $personId,
                    $seasonId,
                    3,
                    (string) ($referee->picture ?? ''),
                    0
                );

                $row = (object) [
                    'id' => $refereeId,
                    'person_id' => $seasonPersonId,
                ];

                if (!$this->database->updateObject('#__sportsmanagement_project_referee', $row, 'id')) {
                    throw new RuntimeException('Unable to finalize imported project referee.', 500);
                }

                $message .= $this->createdMessage('referee seasonal assignment', $seasonPersonId);
            }
        } while (count($referees) === 500);

        return $message;
    }

    /**
     * Find the underlying team identifier for a season-team assignment, requiring the assignment to belong to the supplied season. Cache hits and misses by season and assignment ID until finalization ends.
     * @param int $seasonTeamId Season-team assignment identifier.
     * @param int $seasonId Required season identifier.
     * @return int Team identifier or zero.
     */
    private function resolveTeamId(int $seasonTeamId, int $seasonId): int
    {
        $key = $seasonId . ':' . $seasonTeamId;

        if (array_key_exists($key, $this->seasonTeamCache)) {
            return $this->seasonTeamCache[$key];
        }

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('team_id'))
            ->from($this->database->quoteName('#__sportsmanagement_season_team_id'))
            ->where($this->database->quoteName('id') . ' = :seasonTeamId')
            ->where($this->database->quoteName('season_id') . ' = :seasonId')
            ->bind(':seasonTeamId', $seasonTeamId, ParameterType::INTEGER)
            ->bind(':seasonId', $seasonId, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        return $this->seasonTeamCache[$key] = XmlImportIdentifier::positiveId($this->database->loadResult());
    }

    /**
     * Convert staged players or staff for one project team to seasonal person and team assignments, ensure project-position membership and collect dependent match reference mappings for simultaneous project-scoped updates. Read at most 500 staging rows per query in ascending immutable staging ID order to bound the loaded member list.
     * @param string $stagingTable Player or staff staging table.
     * @param int $projectTeamId Project-team identifier.
     * @param int $projectId Project identifier.
     * @param int $seasonId Season identifier.
     * @param int $teamId Underlying team identifier.
     * @param int $personType Player or staff role identifier.
     * @param array $referenceMap Accumulated staging-to-seasonal member IDs for simultaneous remapping.
     * @return string HTML report of prepared members.
     */
    private function finalizeMembers(
        string $stagingTable,
        int $projectTeamId,
        int $projectId,
        int $seasonId,
        int $teamId,
        int $personType,
        array &$referenceMap
    ): string {
        $message = '';
        $cursor = 0;

        do {
            $query = $this->database->createQuery()
                ->select('s.*')
                ->select($this->database->quoteName('p.position_id'))
                ->from($this->database->quoteName($stagingTable, 's'))
                ->join(
                    'INNER',
                    $this->database->quoteName('#__sportsmanagement_person', 'p')
                    . ' ON ' . $this->database->quoteName('p.id') . ' = ' . $this->database->quoteName('s.person_id')
                )
                ->where($this->database->quoteName('s.projectteam_id') . ' = :projectTeamId')
                ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
                ->where($this->database->quoteName('s.id') . ' > :cursor')
                ->order($this->database->quoteName('s.id') . ' ASC')
                ->bind(':cursor', $cursor, ParameterType::INTEGER);
            $this->database->setQuery($query, 0, 500);
            $members = $this->database->loadObjectList() ?: [];

            foreach ($members as $member) {
                $stagingId = XmlImportIdentifier::positiveId($member->id ?? null);
                $personId = XmlImportIdentifier::positiveId($member->person_id ?? null);
                $positionId = XmlImportIdentifier::positiveId($member->position_id ?? null);
                $projectPositionId = XmlImportIdentifier::positiveId($member->project_position_id ?? null);

                if ($stagingId <= $cursor || $personId <= 0) {
                    throw new RuntimeException('Invalid staged member reference during finalization.', 500);
                }

                $cursor = $stagingId;

                $this->resolveSeasonPerson(
                    $personId,
                    $seasonId,
                    $personType,
                    (string) ($member->picture ?? ''),
                    $positionId
                );
                $seasonTeamPersonId = $this->resolveSeasonTeamPerson(
                    $member,
                    $personId,
                    $seasonId,
                    $teamId,
                    $personType,
                    $positionId,
                    $projectPositionId
                );
                $this->ensureProjectPosition($personId, $projectId, $projectPositionId, $personType);

                if (isset($referenceMap[$stagingId]) && $referenceMap[$stagingId] !== $seasonTeamPersonId) {
                    throw new RuntimeException('Ambiguous staged member mapping during finalization.', 500);
                }
                $referenceMap[$stagingId] = $seasonTeamPersonId;

                $message .= $this->createdMessage(
                    $personType === 1 ? 'player seasonal assignment' : 'staff seasonal assignment',
                    $seasonTeamPersonId
                );
            }
        } while (count($members) === 500);

        return $message;
    }

    /**
     * Resolve an explicit seasonal person role only, breaking ties by the lowest assignment ID. Do not reuse ambiguous historical role-zero rows. Insert a filtered record with picture and position when none exists. Cache the verified ID per person, season and role for this finalization.
     * @param int $personId Person identifier.
     * @param int $seasonId Season identifier.
     * @param int $personType Person role identifier.
     * @param string $picture Imported picture path.
     * @param int $positionId Position identifier.
     * @return int Seasonal person assignment identifier.
     * @throws RuntimeException If insertion fails.
     */
    private function resolveSeasonPerson(
        int $personId,
        int $seasonId,
        int $personType,
        string $picture,
        int $positionId
    ): int {
        $key = $personId . ':' . $seasonId . ':' . $personType;
        if (isset($this->seasonPersonCache[$key])) {
            return $this->seasonPersonCache[$key];
        }

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_season_person_id'))
            ->where($this->database->quoteName('person_id') . ' = :personId')
            ->where($this->database->quoteName('season_id') . ' = :seasonId')
            ->where($this->database->quoteName('persontype') . ' = :personType')
            ->bind(':personType', $personType, ParameterType::INTEGER)
            ->order($this->database->quoteName('id') . ' ASC')
            ->bind(':personId', $personId, ParameterType::INTEGER)
            ->bind(':seasonId', $seasonId, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);
        $existing = XmlImportIdentifier::positiveId($this->database->loadResult());

        if ($existing > 0) {
            return $this->seasonPersonCache[$key] = $existing;
        }

        $row = $this->filterTableFields(
            (object) [
                'person_id' => $personId,
                'season_id' => $seasonId,
                'persontype' => $personType,
                'picture' => XmlImportPicturePath::normalise($picture),
                'position_id' => $positionId,
            ],
            '#__sportsmanagement_season_person_id'
        );

        if (!$this->database->insertObject('#__sportsmanagement_season_person_id', $row)) {
            throw new RuntimeException('Unable to store imported seasonal person assignment.', 500);
        }

        $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($databaseId <= 0) {
            throw new RuntimeException('Imported seasonal assignment has no database ID.', 500);
        }

        return $this->seasonPersonCache[$key] = $databaseId;
    }

    /**
     * Reuse or create a seasonal team-person assignment for the specified person, season, team and role. Reuse only the explicit role and break ties by the lowest assignment ID. Leave historical role-zero assignments untouched. Cache only confirmed or successfully inserted assignments by season, team, person and role during finalization. Preserve imported position, picture, publication, activity, notes, extended settings, ordering and portable player details when supported by the schema.
     * @param object $member Imported staging record.
     * @param int $personId Person identifier.
     * @param int $seasonId Season identifier.
     * @param int $teamId Team identifier.
     * @param int $personType Person role identifier.
     * @param int $positionId Position identifier.
     * @param int $projectPositionId Project-position identifier.
     * @return int Seasonal team-person assignment identifier.
     * @throws RuntimeException If insertion fails.
     */
    private function resolveSeasonTeamPerson(
        object $member,
        int $personId,
        int $seasonId,
        int $teamId,
        int $personType,
        int $positionId,
        int $projectPositionId
    ): int {
        $key = $seasonId . ':' . $teamId . ':' . $personId . ':' . $personType;

        if (isset($this->seasonTeamPersonCache[$key])) {
            return $this->seasonTeamPersonCache[$key];
        }

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('id'))
            ->from($this->database->quoteName('#__sportsmanagement_season_team_person_id'))
            ->where($this->database->quoteName('person_id') . ' = :personId')
            ->where($this->database->quoteName('season_id') . ' = :seasonId')
            ->where($this->database->quoteName('team_id') . ' = :teamId')
            ->where($this->database->quoteName('persontype') . ' = :personType')
            ->bind(':personType', $personType, ParameterType::INTEGER)
            ->order($this->database->quoteName('id') . ' ASC')
            ->bind(':personId', $personId, ParameterType::INTEGER)
            ->bind(':seasonId', $seasonId, ParameterType::INTEGER)
            ->bind(':teamId', $teamId, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);
        $existing = XmlImportIdentifier::positiveId($this->database->loadResult());

        if ($existing > 0) {
            return $this->seasonTeamPersonCache[$key] = $existing;
        }

        $source = (object) [
            'person_id' => $personId,
            'season_id' => $seasonId,
            'team_id' => $teamId,
            'persontype' => $personType,
            'published' => (int) ($member->published ?? 1),
            'picture' => XmlImportPicturePath::normalise((string) ($member->picture ?? '')),
            'project_position_id' => $projectPositionId,
            'position_id' => $positionId,
        ];

        // Only fields shared by the staging and seasonal schemas are portable.
        $portableFields = ['active', 'notes', 'extended', 'ordering'];
        if ($personType === 1) {
            $source->jerseynumber = $member->jerseynumber ?? null;
            $portableFields = array_merge($portableFields, ['market_value', 'market_text', 'played_time']);
        }
        foreach ($portableFields as $field) {
            if (property_exists($member, $field) && (is_scalar($member->{$field}) || $member->{$field} === null)) {
                $source->{$field} = $member->{$field};
            }
        }

        $row = $this->filterTableFields($source, '#__sportsmanagement_season_team_person_id');

        if (!$this->database->insertObject('#__sportsmanagement_season_team_person_id', $row)) {
            throw new RuntimeException('Unable to store imported seasonal team/person assignment.', 500);
        }

        $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

        if ($databaseId <= 0) {
            throw new RuntimeException('Imported seasonal assignment has no database ID.', 500);
        }

        return $this->seasonTeamPersonCache[$key] = $databaseId;
    }

    /**
     * Create the person's project-position assignment when a positive project-position identifier is supplied and no matching role-specific assignment exists. Cache successful checks and writes by person, project, position and role.
     * @param int $personId Person identifier.
     * @param int $projectId Project identifier.
     * @param int $projectPositionId Project-position identifier.
     * @param int $personType Person role identifier.
     * @return void
     * @throws RuntimeException If insertion fails.
     */
    private function ensureProjectPosition(
        int $personId,
        int $projectId,
        int $projectPositionId,
        int $personType
    ): void {
        if ($projectPositionId <= 0) {
            return;
        }

        $key = $personId . ':' . $projectId . ':' . $projectPositionId . ':' . $personType;
        if (isset($this->projectPositionCache[$key])) {
            return;
        }

        $query = $this->database->createQuery()
            ->select($this->database->quoteName('person_id'))
            ->from($this->database->quoteName('#__sportsmanagement_person_project_position'))
            ->where($this->database->quoteName('person_id') . ' = :personId')
            ->where($this->database->quoteName('project_id') . ' = :projectId')
            ->where($this->database->quoteName('project_position_id') . ' = :projectPositionId')
            ->where($this->database->quoteName('persontype') . ' = :personType')
            ->bind(':personType', $personType, ParameterType::INTEGER)
            ->bind(':personId', $personId, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->bind(':projectPositionId', $projectPositionId, ParameterType::INTEGER);
        $this->database->setQuery($query, 0, 1);

        if (XmlImportIdentifier::positiveId($this->database->loadResult()) === $personId) {
            $this->projectPositionCache[$key] = true;
            return;
        }

        $row = $this->filterTableFields(
            (object) [
                'person_id' => $personId,
                'project_id' => $projectId,
                'project_position_id' => $projectPositionId,
                'persontype' => $personType,
            ],
            '#__sportsmanagement_person_project_position'
        );

        if (!$this->database->insertObject('#__sportsmanagement_person_project_position', $row)) {
            throw new RuntimeException('Unable to store imported person/project-position assignment.', 500);
        }
        $this->projectPositionCache[$key] = true;
    }

    /**
     * Remap staged IDs within disjoint batches of project matches. Keep the
     * complete member map in each CASE for ordinary projects. For very large
     * maps, page through relation primary keys and update by original row ID
     * instead, so no reference can be remapped twice across SQL batches.
     * @param string $table Trusted relation table.
     * @param string $field Trusted reference column.
     * @param array<int,int> $map Staging-to-final member identifiers.
     * @param list<int> $matchIds Project match identifiers.
     * @return void
     * @throws RuntimeException If an identifier is invalid or a write fails.
     */
    private function remapMemberReferences(string $table, string $field, array $map, array $matchIds): void
    {
        if ($map === [] || $matchIds === []) {
            return;
        }

        $mapping = [];
        foreach ($map as $old => $new) {
            $oldId = XmlImportIdentifier::positiveId($old);
            $newId = XmlImportIdentifier::positiveId($new);
            if (!$oldId || !$newId || isset($mapping[$oldId])) {
                throw new RuntimeException('Invalid staged member mapping during finalization.', 500);
            }
            $mapping[$oldId] = $newId;
        }
        foreach ($mapping as $oldId => $newId) {
            if ($oldId === $newId) {
                unset($mapping[$oldId]);
            }
        }
        if ($mapping === []) {
            return;
        }

        $scope = [];
        foreach ($matchIds as $value) {
            $id = XmlImportIdentifier::positiveId($value);
            if (!$id) {
                throw new RuntimeException('Invalid match scope during member finalization.', 500);
            }
            $scope[$id] = $id;
        }

        foreach (array_chunk(array_values($scope), 500) as $matches) {
            if (count($mapping) <= 1000) {
                $this->writeMemberReferenceCase($table, $field, $field, $mapping, $matches);
            } else {
                $this->remapLargeMemberBatch($table, $field, $mapping, $matches);
            }
        }
    }

    /**
     * Page through immutable relation IDs for a large mapping. Updating by
     * primary key rather than a mutable member reference prevents cascades
     * even when a new member ID equals an old ID in another batch.
     * @param string $table Trusted relation table.
     * @param string $field Trusted member reference column.
     * @param array<int,int> $mapping Validated member ID map.
     * @param list<int> $matches Disjoint match scope.
     * @return void
     */
    private function remapLargeMemberBatch(string $table, string $field, array $mapping, array $matches): void
    {
        $cursor = 0;
        do {
            $query = $this->database->createQuery()
                ->select([$this->database->quoteName('id'), $this->database->quoteName($field)])
                ->from($this->database->quoteName($table))
                ->where($this->database->quoteName('match_id') . ' IN (' . implode(',', $matches) . ')')
                ->where($this->database->quoteName('id') . ' > :cursor')
                ->order($this->database->quoteName('id') . ' ASC')
                ->bind(':cursor', $cursor, ParameterType::INTEGER);
            $this->database->setQuery($query, 0, 500);
            $rows = $this->database->loadObjectList() ?: [];
            $updates = [];
            foreach ($rows as $row) {
                $rowId = XmlImportIdentifier::positiveId($row->id ?? null);
                if ($rowId <= $cursor) {
                    throw new RuntimeException('Invalid relation cursor during member finalization.', 500);
                }
                $cursor = $rowId;
                $oldId = XmlImportIdentifier::positiveId($row->{$field} ?? null);
                if (isset($mapping[$oldId])) {
                    $updates[$rowId] = $mapping[$oldId];
                }
            }
            $this->writeMemberReferenceCase($table, $field, 'id', $updates, $matches);
        } while (count($rows) === 500);
    }

    /**
     * Apply a bounded CASE update using either original member IDs or
     * immutable relation IDs as keys. Restrict every write to project matches.
     * @param string $table Trusted relation table.
     * @param string $field Trusted destination column.
     * @param string $keyField Trusted CASE key column.
     * @param array<int,int> $mapping Validated positive integer keys and values.
     * @param list<int> $matches Validated positive match IDs.
     * @return void
     * @throws RuntimeException If the database rejects the write.
     */
    private function writeMemberReferenceCase(string $table, string $field, string $keyField, array $mapping, array $matches): void
    {
        if ($mapping === []) {
            return;
        }

        $column = $this->database->quoteName($field);
        $key = $this->database->quoteName($keyField);
        $cases = [];
        foreach ($mapping as $oldId => $newId) {
            $cases[] = 'WHEN ' . $oldId . ' THEN ' . $newId;
        }
        $query = $this->database->createQuery()
            ->update($this->database->quoteName($table))
            ->set($column . ' = CASE ' . $key . ' ' . implode(' ', $cases) . ' ELSE ' . $column . ' END')
            ->where($key . ' IN (' . implode(',', array_keys($mapping)) . ')')
            ->where($this->database->quoteName('match_id') . ' IN (' . implode(',', $matches) . ')');
        $this->database->setQuery($query);
        if (!$this->database->execute()) {
            throw new RuntimeException('Unable to remap imported match member references.', 500);
        }
    }

    /**
     * Remove staging records only for validated, processed project teams. Deduplicate IDs and bound each delete to 500 teams; validate the entire scope before the first write.
     * @param string $table Target staging table.
     * @param list<int> $projectTeamIds Processed project-team identifiers.
     * @return void
     * @throws RuntimeException If the database write fails.
     */
    private function deleteProjectStagingRows(string $table, array $projectTeamIds): void
    {
        $scope = [];
        foreach ($projectTeamIds as $value) {
            $id = XmlImportIdentifier::positiveId($value);
            if (!$id) {
                throw new RuntimeException('Invalid project-team scope for staging cleanup.', 500);
            }
            $scope[$id] = $id;
        }

        foreach (array_chunk(array_values($scope), 500) as $ids) {
            $query = $this->database->createQuery()
                ->delete($this->database->quoteName($table))
                ->where($this->database->quoteName('projectteam_id') . ' IN (' . implode(',', $ids) . ')');
            $this->database->setQuery($query);
            if (!$this->database->execute()) {
                throw new RuntimeException('Unable to remove processed project staging records.', 500);
            }
        }
    }

    /**
     * Recalculate first and last match dates for all project rounds with one grouped SQL read. Retain empty rounds and the historical descending round-code traversal: select the last dated unfinished round, or the last traversed round if none is unfinished.
     * @param int $projectId Project identifier.
     * @return void
     * @throws RuntimeException If a round or project update fails.
     */
    private function updateRoundDates(int $projectId): void
    {
        // Aggregate only matches in the selected project, retaining empty rounds.
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('r.id'),
                $this->database->quoteName('r.roundcode'),
                'MIN(' . $this->database->quoteName('m.match_date') . ') AS ' . $this->database->quoteName('first_match'),
                'MAX(' . $this->database->quoteName('m.match_date') . ') AS ' . $this->database->quoteName('last_match'),
                'MAX(CASE WHEN ' . $this->database->quoteName('m.id') . ' IS NOT NULL AND '
                    . $this->database->quoteName('m.team1_result') . ' IS NULL THEN 1 ELSE 0 END) AS '
                    . $this->database->quoteName('has_unfinished'),
            ])
            ->from($this->database->quoteName('#__sportsmanagement_round', 'r'))
            ->join(
                'LEFT',
                $this->database->quoteName('#__sportsmanagement_match', 'm')
                . ' ON ' . $this->database->quoteName('m.round_id') . ' = ' . $this->database->quoteName('r.id')
            )
            ->where($this->database->quoteName('r.project_id') . ' = :projectId')
            ->group($this->database->quoteName('r.id'))
            ->group($this->database->quoteName('r.roundcode'))
            ->order($this->database->quoteName('r.roundcode') . ' DESC')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $this->database->setQuery($query);
        $rounds = $this->database->loadObjectList() ?: [];
        $currentRound = 0;
        $lastRound = 0;

        foreach ($rounds as $round) {
            $roundId = XmlImportIdentifier::positiveId($round->id ?? null);

            if ($roundId <= 0) {
                continue;
            }

            $lastRound = $roundId;
            $first = trim((string) ($round->first_match ?? ''));
            $last = trim((string) ($round->last_match ?? ''));

            if ($first !== '' && $last !== '') {
                $update = (object) [
                    'id' => $roundId,
                    'round_date_first' => substr($first, 0, 10),
                    'round_date_last' => substr($last, 0, 10),
                ];

                if (!$this->database->updateObject('#__sportsmanagement_round', $update, 'id')) {
                    throw new RuntimeException('Unable to update imported round dates.', 500);
                }

                if ((int) ($round->has_unfinished ?? 0) === 1) {
                    $currentRound = $roundId;
                }
            }
        }

        if ($currentRound <= 0) {
            $currentRound = $lastRound;
        }

        $row = (object) [
            'id' => $projectId,
            'current_round' => $currentRound,
        ];

        if (!$this->database->updateObject('#__sportsmanagement_project', $row, 'id')) {
            throw new RuntimeException('Unable to update imported project current round.', 500);
        }
    }

    /**
     * Copy only source properties that exist as columns in the target table so imported records remain compatible with the installed database schema. Inspect each destination table only once per finalization.
     * @param object $source Proposed record.
     * @param string $table Target table name.
     * @return object Filtered record.
     */
    private function filterTableFields(object $source, string $table): object
    {
        if (!isset($this->tableColumnCache[$table])) {
            $columns = $this->database->getTableColumns($table);
            if (!is_array($columns)) {
                throw new RuntimeException('Unable to inspect seasonal assignment table fields.', 500);
            }
            $this->tableColumnCache[$table] = $columns;
        }
        $columns = $this->tableColumnCache[$table];
        $row = new \stdClass();

        foreach ($source as $field => $value) {
            if (array_key_exists((string) $field, $columns)) {
                $row->{$field} = $value;
            }
        }

        return $row;
    }

    /**
     * Render the first 1000 escaped success entries per finalization. Count later entries by assignment type for the final summary; skipped records and exceptions remain unaffected.
     * @param string $label Assignment description.
     * @param int $id Assignment identifier.
     * @return string HTML report entry or empty string when summarized.
     */
    private function createdMessage(string $label, int $id): string
    {
        if ($this->successDetails >= self::SUCCESS_DETAIL_LIMIT) {
            $this->omittedSuccesses[$label] = ($this->omittedSuccesses[$label] ?? 0) + 1;

            return '';
        }

        ++$this->successDetails;

        return '<span style="color:green">Prepared ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . ': </span><strong>' . htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8') . '</strong><br />';
    }

    /**
     * Render an escaped HTML warning identifying a record skipped because its season/team mapping is unavailable.
     * @param string $label Operation description.
     * @param int $id Skipped record identifier.
     * @return string HTML report entry.
     */
    private function skippedMessage(string $label, int $id): string
    {
        return '<span style="color:red">Skipping ' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . ' for ID <strong>' . htmlspecialchars((string) $id, ENT_QUOTES, 'UTF-8')
            . '</strong>; season/team mapping is unavailable.</span><br />';
    }
}
