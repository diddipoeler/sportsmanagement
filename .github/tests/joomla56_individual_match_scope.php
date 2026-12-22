<?php
/**
 * Joomla 5/6 scoped individual-match writer security and integrity regression.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType {
        public const INTEGER = 'integer';
    }
}
namespace {
    \define('_JEXEC', 1);

    class QueryStub {
        public string $table = '';
        public array $columns = [];
        public array $conditions = [];
        public array $ids = [];
        public array $bindings = [];
        public string $setting = '';
        public function update(string $table): self { $this->table = $table; return $this; }
        public function set(string $setting): self { $this->setting = $setting; return $this; }
        public function select(string|array $columns): self {
            $this->columns = (array) $columns;
            return $this;
        }
        public function from(string $table): self {
            $this->table = $table;
            return $this;
        }
        public function join(string $type, string $expression): self {
            $this->conditions[] = $type . ':' . $expression;
            return $this;
        }
        public function where(string $condition): self {
            $this->conditions[] = $condition;
            return $this;
        }
        public function whereIn(string $field, array $ids, mixed $type): self {
            $this->ids[$field] = $ids;
            return $this;
        }
        public function bind(string $key, mixed $value, mixed $type): self {
            $this->bindings[$key] = $value;
            return $this;
        }
        public function order(string $ordering): self { return $this; }
    }
    class DbStub implements \Joomla\Database\DatabaseInterface {
        public array $singleMatches = [
            101 => ['id' => 101, 'match_id' => 50, 'team1_result' => 0, 'team2_result' => 0],
            102 => ['id' => 102, 'match_id' => 50, 'team1_result' => 0, 'team2_result' => 0],
            201 => ['id' => 201, 'match_id' => 60, 'team1_result' => 0, 'team2_result' => 0],
        ];
        public array $matches = [
            50 => ['round_id' => 5, 'project' => 8, 'projectteam1_id' => 401, 'projectteam2_id' => 402],
            60 => ['round_id' => 6, 'project' => 9, 'projectteam1_id' => 601, 'projectteam2_id' => 602],
        ];
        public array $golfRows = [];
        public ?string $golfFailure = null;
        private array $golfSnapshot = [];
        private array $singleSnapshot = [];
        public string $sport = 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD';
        public ?int $failUpdateId = null;
        public bool $failAfterLock = false;
        public int $resultLocks = 0;
        public int $scoreEventId = 0;
        public int $scoreEventValue = 0;
        public int $updateCalls = 0;
        public int $transactions = 0;
        public int $commits = 0;
        public int $rollbacks = 0;
        public array $writes = [];
        public bool $failSelection = false;
        private QueryStub|string|null $query = null;

        public function createQuery(): QueryStub { return new QueryStub(); }
        public function quoteName(string $field, string $alias = ''): string { return $field; }
        public function setQuery(QueryStub|string $query, int $offset = 0, int $limit = 0): self {
            $this->query = $query;
            return $this;
        }
        public function loadObject(): ?object {
            $q = $this->query;
            if ($q->table === '#__sportsmanagement_match') {
                $matchId = (int) ($q->bindings[':singleParentMatchId'] ?? 0);
                $projectId = (int) ($q->bindings[':singleParentProjectId'] ?? 0);
                if (!isset($this->matches[$matchId])
                    || $this->matches[$matchId]['project'] !== $projectId
                    || !in_array('r.project_id = :singleParentProjectId', $q->conditions, true)) {
                    return null;
                }
                return (object) $this->matches[$matchId];
            }
            if ($q->table === '#__sportsmanagement_project') {
                return (object) ['season_id' => 13, 'sports_type_id' => 3, 'use_tie_break' => false, 'game_parts' => 3];
            }
            return null;
        }
        public function loadResult(): mixed {
            $q = $this->query;
            if (is_string($q)) {
                if ($this->transactions !== $this->commits + $this->rollbacks + 1) {
                    throw new \RuntimeException('Expected scoped parent lock inside transaction.');
                }
                if ($q === 'SELECT id FROM #__sportsmanagement_match WHERE id = 50 AND round_id = 5 AND projectteam1_id = 401 AND projectteam2_id = 402 FOR UPDATE') {
                    ++$this->resultLocks;
                    return 50;
                }
                if ($q !== 'SELECT id FROM #__sportsmanagement_match WHERE id = 70 AND round_id = 7 AND projectteam1_id = 701 AND projectteam2_id = 702 FOR UPDATE') {
                    throw new \RuntimeException('Expected actual fixture scope.');
                }
                return 70;
            }
            if ($q->table === '#__sportsmanagement_match_single') {
                if (isset($q->bindings[':matchId'])) {
                    return count(array_filter($this->golfRows, static fn (object $row): bool =>
                        $row->match_id === $q->bindings[':matchId']));
                }
                if ($this->failAfterLock && $this->transactions === $this->commits + $this->rollbacks + 1) {
                    return 0;
                }
                if ($this->failSelection) {
                    throw new \RuntimeException('Query failure');
                }
                if (!in_array('ms.match_id = :singleParentId', $q->conditions, true)
                    || ($q->bindings[':singleParentId'] ?? null) === null) {
                    throw new \RuntimeException('Missing bound parent-match scope.');
                }
                if (($q->bindings[':singleParentId'] ?? 0) <= 0
                    || !str_contains(implode(',', $q->columns), 'COUNT(DISTINCT ms.id)')) {
                    throw new \RuntimeException('Individual-match batch count missing.');
                }
                return count(array_filter($q->ids['ms.id'] ?? [], fn (int $id): bool =>
                    ($this->singleMatches[$id]['match_id'] ?? 0) === $q->bindings[':singleParentId']));
            }
            if ($q->table === '#__sportsmanagement_sports_type') {
                return $this->sport;
            }
            if ($q->table === '#__sportsmanagement_eventtype') {
                return $this->scoreEventId ? 99 : 0;
            }
            if ($q->table === '#__sportsmanagement_match_event') {
                if (!in_array('match_id = 50', $q->conditions, true) || !in_array('projectteam_id = 401', $q->conditions, true)
                    || !in_array('teamplayer_id = 4011', $q->conditions, true) || !in_array('event_type_id = 99', $q->conditions, true)) {
                    throw new \RuntimeException('Unscoped score event lookup.');
                }
                return $this->scoreEventId;
            }
            throw new \RuntimeException('Unexpected scalar SELECT: ' . $q->table);
        }
        public function execute(): bool {
            $q = $this->query;
            if ($q->table !== '#__sportsmanagement_match_event' || !in_array('id = 88', $q->conditions, true)
                || !in_array('match_id = 50', $q->conditions, true) || !in_array('projectteam_id = 401', $q->conditions, true)
                || !in_array('teamplayer_id = 4011', $q->conditions, true) || !in_array('event_type_id = 99', $q->conditions, true)
                || $q->setting !== 'event_sum = 5') {
                throw new \RuntimeException('Unscoped score event correction.');
            }
            $this->scoreEventValue = 5;
            return true;
        }
        public function loadObjectList(): array {
            $q = $this->query;
            if ($q->table === '#__sportsmanagement_season_team_person_id') {
                if (($q->bindings[':seasonId'] ?? 0) !== 13 || ($q->bindings[':projectId'] ?? 0) !== 8
                    || !in_array('pt.project_id = :projectId', $q->conditions, true)
                    || !in_array('tp.persontype = 1', $q->conditions, true)
                    || $this->transactions !== $this->commits + $this->rollbacks + 1) {
                    throw new \RuntimeException('Missing registered player scope or result lock.');
                }
                $team = $q->bindings[':projectTeamId'] ?? 0;
                $ids = match ($team) { 401 => [4011, 4012], 402 => [4021, 4022], default => [] };
                return array_map(static fn (int $id): object => (object) ['id' => $id], $ids);
            }
            if ($q->table === '#__sportsmanagement_match_player') {
                if (($q->bindings[':matchId'] ?? 0) !== 70
                    || !in_array('mp.came_in = 0', $q->conditions, true)
                    || !in_array('mp.trikot_number BETWEEN 1 AND 5', $q->conditions, true)) {
                    throw new \RuntimeException('Missing golf starter scope.');
                }
                $team = $q->bindings[':projectTeamId'] ?? 0;
                $numbers = match ($team) { 701 => [1, 2, 5], 702 => [1, 3, 5], default => [] };
                return array_map(static fn (int $number): object => (object) [
                    'trikot_number' => $number, 'teamplayer_id' => $team * 10 + $number,
                ], $numbers);
            }
            if ($q->table !== '#__sportsmanagement_match_single') {
                return [];
            }
            if (isset($q->bindings[':matchId'])) {
                return array_values(array_filter($this->golfRows, static fn (object $row): bool =>
                    $row->match_id === $q->bindings[':matchId']));
            }
            $matchId = 0;
            foreach ($q->conditions as $condition) {
                if (preg_match('/ms\.match_id = (\d+)/', $condition, $hit)) {
                    $matchId = (int) $hit[1];
                }
            }
            return array_values(array_map(static fn (array $v): object => (object) $v,
                array_filter($this->singleMatches,
                    static fn (array $value): bool => $value['match_id'] === $matchId)));
        }
        /**
         * Mirror Joomla's by-reference record argument and capture scoped updates.
         * @param string $table Target database table.
         * @param object $row Record passed by reference as in the Joomla driver.
         * @param string $key Primary key column.
         * @param bool $nulls Whether null columns are written.
         * @return bool Whether the update succeeded.
         */
        public function updateObject(string $table, object &$row, string $key, bool $nulls = false): bool {
            if ($key !== 'id') {
                throw new \RuntimeException('Invalid update key.');
            }
            if ((int) $row->id === $this->failUpdateId) {
                return false;
            }
            $this->writes[] = ['table' => $table, 'row' => clone $row];
            $this->updateCalls++;
            if ($table === '#__sportsmanagement_match_single') {
                $id = (int) $row->id;
                if (!isset($this->singleMatches[$id])) {
                    throw new \RuntimeException('Unexpected single-match ID.');
                }
                $this->singleMatches[$id] = array_merge($this->singleMatches[$id], (array) $row);
            }
            return true;
        }
        /**
         * Capture golf single inserts using the actual Joomla reference contract.
         * @param string $table Target database table.
         * @param object $row Individual game record passed by reference.
         * @return bool Whether insertion succeeded.
         */
        public function insertObject(string $table, object &$row): bool {
            if ($table !== '#__sportsmanagement_match_single') {
                throw new \RuntimeException('Unexpected golf insert table.');
            }
            if ($row->match_number === '5' && $this->golfFailure !== null) {
                if ($this->golfFailure === 'exception') {
                    throw new \RuntimeException('Simulated golf insert exception.');
                }
                return false;
            }
            $this->golfRows[] = clone $row;
            return true;
        }

        /** Start a fixture transaction and retain the prior golf records for rollback. */
        public function transactionStart(): void {
            $this->transactions++;
            $this->golfSnapshot = $this->golfRows;
            $this->singleSnapshot = $this->singleMatches;
        }
        public function transactionCommit(): void { $this->commits++; }
        /** Restore the fixture golf records when an insertion fails. */
        public function transactionRollback(): void {
            $this->rollbacks++;
            $this->golfRows = $this->golfSnapshot;
            $this->singleMatches = $this->singleSnapshot;
        }
    }

    $root = dirname(__DIR__, 2);
    require_once $root . '/admin/src/Service/IndividualMatchWriteService.php';
    require_once $root . '/admin/src/Service/IndividualMatchRosterReadService.php';
    $db = new DbStub();
    $writer = new \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService($db);
    $payload = [
        'match_id' => 50, 'project_id' => 8,
        'rid' => 777,
        'division_id' => 998,
        'projectteam1_id' => 995,
        'projectteam2_id' => 996,
        'team1_result_split101' => ['2', '3'],
        'team2_result_split101' => ['0', '1'],
    ];

    // A malicious cid[] must not update a child owned by a different match.
    foreach ([[101, 201], [201], [101, 999]] as $ids) {
        if ($writer->saveShort($payload, $ids, 7, '2026-10-11 12:00:00')) {
            throw new \RuntimeException('Foreign or missing individual-match ID was accepted.');
        }
    }
    if ($db->updateCalls !== 0 || $db->transactions !== 0) {
        throw new \RuntimeException('Rejected batch performed database writes.');
    }

    // A forged project reference must not authorize this parent match.
    $differentProject = $payload;
    $differentProject['project_id'] = 9;
    if ($writer->saveShort($differentProject, [101], 7, '2026-10-11 12:00:00')) {
        throw new \RuntimeException('Forged project ID was accepted.');
    }

    $unknownMatch = $payload;
    $unknownMatch['match_id'] = 999;
    if ($writer->saveShort($unknownMatch, [101], 7, '2026-10-11 12:00:00')) {
        throw new \RuntimeException('Unknown parent match ID was accepted.');
    }

    if (!$writer->saveShort($payload, [101, 101, -1, 0], 7, '2026-10-11 12:00:00')) {
        throw new \RuntimeException('Valid selected child did not save.');
    }
    if ($db->updateCalls !== 2 || $db->transactions !== 1 || $db->commits !== 1 || $db->resultLocks !== 1) {
        throw new \RuntimeException('Expected one child and one parent update within a transaction.');
    }
    $savedSingle = $db->writes[0]['row'];
    if ((int) $savedSingle->id !== 101
        || (int) $savedSingle->team1_result !== 5
        || (int) $savedSingle->team2_result !== 1) {
        throw new \RuntimeException('Valid individual result was not calculated or persisted.');
    }
    foreach (['round_id', 'division_id', 'projectteam1_id', 'projectteam2_id'] as $field) {
        if (property_exists($savedSingle, $field)) {
            throw new \RuntimeException('Individual results reassigned protected field: ' . $field);
        }
    }
    $parent = $db->writes[1]['row'];
    if ((int) $parent->id !== 50
        || (int) $parent->team1_result !== 5
        || (int) $parent->team2_result !== 1) {
        throw new \RuntimeException('Parent match result aggregation did not run.');
    }

    if (!$writer->saveShort($payload, [], 7, '2026-10-11 12:00:00')
        || $db->updateCalls !== 2) {
        throw new \RuntimeException('Empty selection did not preserve legacy no-op behavior.');
    }

    $db->failSelection = true;
    try {
        $writer->saveShort($payload, [101], 7, '2026-10-11 12:00:00');
        throw new \RuntimeException('A child selection failure was silently accepted.');
    } catch (\RuntimeException $error) {
        if ($error->getMessage() !== 'Query failure') {
            throw $error;
        }
    }
    if ($db->updateCalls !== 2) {
        throw new \RuntimeException('A failed lookup performed an unauthorized write.');
    }

    // All nonempty player assignments must belong to the correct season/team.
    $checkedDb = new DbStub();
    $checkedWriter = new \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService($checkedDb);
    $valid = $payload + ['teamplayer1_id101' => '04011', 'teamplayer2_id101' => '4021', 'match_type101' => 'SINGLE'];
    foreach ([
        array_replace($valid, ['teamplayer1_id101' => '4021']),
        array_replace($valid, ['teamplayer2_id101' => ['4021']]),
        array_replace($valid, ['team1_result_split101' => ['2', ['3']]]),
        array_replace($valid, ['team2_result_split101' => [1 => '0', 2 => '1']]),
        array_replace($valid, ['team2_result_split101' => ['oops', '1']]),
        array_replace($valid, ['project_id' => ['8']]),
        array_replace($valid, ['match_id' => '50wrong']),
    ] as $invalid) {
        if ($checkedWriter->saveShort($invalid, [101], 7, 'now')) {
            throw new \RuntimeException('Malformed result or foreign player accepted.');
        }
    }
    if ($checkedWriter->saveShort($valid, [['101'], true, '101bad'], 7, 'now')
        || $checkedDb->updateCalls !== 0) {
        throw new \RuntimeException('Malformed selection wrote result data.');
    }
    if (!$checkedWriter->saveShort($valid, [101], 7, 'now')
        || $checkedDb->singleMatches[101]['teamplayer1_id'] !== 4011
        || $checkedDb->singleMatches[101]['teamplayer2_id'] !== 4021) {
        throw new \RuntimeException('Registered participant not saved.');
    }
    if (!$checkedWriter->saveShort($payload, [101], 7, 'now')
        || $checkedDb->singleMatches[101]['teamplayer1_id'] !== 4011
        || $checkedDb->singleMatches[101]['match_type'] !== 'SINGLE') {
        throw new \RuntimeException('Score-only save cleared persisted participant metadata.');
    }
    $snapshot = $checkedDb->singleMatches;
    $beforeWrites = $checkedDb->updateCalls;
    $checkedDb->failAfterLock = true;
    if ($checkedWriter->saveShort($valid, [101], 7, 'now') || $checkedDb->updateCalls !== $beforeWrites) {
        throw new \RuntimeException('Selection was not rechecked under the parent lock.');
    }
    $checkedDb->failAfterLock = false;
    $checkedDb->failUpdateId = 50;
    try {
        $checkedWriter->saveShort(array_replace($valid, ['team1_result_split101' => ['5', '7']]), [101], 7, 'now');
        throw new \LogicException('False parent update was reported as success.');
    } catch (\RuntimeException $expected) {
        if ($expected->getMessage() !== 'Individual match record update failed.') { throw $expected; }
    }
    if ($checkedDb->singleMatches !== $snapshot) {
        throw new \RuntimeException('False parent update did not roll back child score.');
    }

    $rifleDb = new DbStub();
    $rifleDb->sport = 'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION';
    $rifleDb->singleMatches[102]['team1_result'] = 7;
    $rifleDb->scoreEventId = 88;
    $rifleDb->scoreEventValue = 7;
    $rifleWriter = new \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchWriteService($rifleDb);
    if (!$rifleWriter->saveShort($payload + ['team1_result101' => 5, 'teamplayer1_id101' => 4011], [101], 7, 'now')
        || $rifleDb->writes[1]['row']->team1_result !== 12 || $rifleDb->writes[1]['row']->ringetotal !== 12
        || $rifleDb->scoreEventValue !== 5) {
        throw new \RuntimeException('Rifle subtotal omitted previously stored single results.');
    }

    require_once $root . '/admin/src/Service/IndividualMatchGolfSetupService.php';
    $golfDb = new DbStub();
    $golf = new \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchGolfSetupService($golfDb);
    if ($golf->ensureSingles(0, 7, 701, 702, 9, '2026-12-05 10:00:00')
        || $golfDb->transactions !== 0) {
        throw new \RuntimeException('Invalid golf fixture started a write.');
    }
    if (!$golf->ensureSingles(70, 7, 701, 702, 9, '2026-12-05 10:00:00')
        || $golfDb->transactions !== 1 || $golfDb->commits !== 1
        || count($golfDb->golfRows) !== 2) {
        throw new \RuntimeException('Golf starter pairing failed.');
    }
    foreach ($golfDb->golfRows as $index => $row) {
        $number = [1, 5][$index];
        if ($row->match_id !== 70 || $row->round_id !== 7
            || $row->match_number !== (string) $number
            || $row->projectteam1_id !== 701 || $row->projectteam2_id !== 702
            || $row->teamplayer1_id !== 7010 + $number || $row->teamplayer2_id !== 7020 + $number
            || $row->modified_by !== 9) {
            throw new \RuntimeException('Golf individual game contains incorrect assignments.');
        }
    }
    if (!$golf->ensureSingles(70, 7, 701, 702, 9, '2026-12-05 10:00:00')
        || count($golfDb->golfRows) !== 2 || $golfDb->transactions !== 2 || $golfDb->commits !== 2) {
        throw new \RuntimeException('Repeated golf setup created duplicate games.');
    }

    // The second insert must roll back the first for both driver failure modes.
    foreach (['false', 'exception'] as $failureMode) {
        $failureDb = new DbStub();
        $failureDb->golfFailure = $failureMode;
        $failureGolf = new \Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchGolfSetupService($failureDb);
        $expectedError = $failureMode === 'false'
            ? 'Unable to create individual golf match.'
            : 'Simulated golf insert exception.';
        try {
            $failureGolf->ensureSingles(70, 7, 701, 702, 9, '2026-12-05 10:00:00');
            throw new \LogicException('Golf insert failure was reported as success.');
        } catch (\RuntimeException $error) {
            if ($error->getMessage() !== $expectedError) {
                throw $error;
            }
        }
        if ($failureDb->transactions !== 1 || $failureDb->commits !== 0
            || $failureDb->rollbacks !== 1 || $failureDb->golfRows !== []) {
            throw new \RuntimeException('Failed golf setup did not roll back its partial writes.');
        }
        $failureDb->golfFailure = null;
        if (!$failureGolf->ensureSingles(70, 7, 701, 702, 9, '2026-12-05 10:00:00')
            || count($failureDb->golfRows) !== 2 || $failureDb->commits !== 1
            || $failureDb->transactions !== 2) {
            throw new \RuntimeException('Golf setup could not retry after rollback.');
        }
    }

    echo "Joomla 5/6 individual-match child scope, project scope and transaction integrity OK\n";
}
