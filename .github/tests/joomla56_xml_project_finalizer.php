<?php
/**
 * Regression test for XML project finalizer scoped writes.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectFinalizerService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectFinalizerService.php';

    final class FinalizerQuery
    {
        public string $operation;
        public string $table;
        public string $assignment = '';
        public array $conditions = [];
        public array $bindings = [];
        public array $projection = [];
        public array $joins = [];
        public array $groups = [];
        public array $ordering = [];

        /** Accept a read projection for a simulated lookup. */
        public function select(string|array $fields): self { $this->projection = array_merge($this->projection, (array) $fields); return $this; }

        /** Accept a read table. */
        public function from(string $table): self { $this->table = $table; return $this; }

        /** Accept a join for a scoped lookup. */
        public function join(string $type, string $condition): self { $this->joins[] = [$type, $condition]; return $this; }

        /** Capture the grouping columns of the aggregate query. */
        public function group(string $field): self { $this->groups[] = $field; return $this; }

        /** Capture the historical round traversal order. */
        public function order(string $field): self { $this->ordering[] = $field; return $this; }

        /** Capture the update operation and target table. */
        public function update(string $table): self
        {
            $this->operation = 'update';
            $this->table = $table;
            return $this;
        }

        /** Capture the deletion operation and target table. */
        public function delete(string $table): self
        {
            $this->operation = 'delete';
            $this->table = $table;
            return $this;
        }

        /** Record the reference assignment. */
        public function set(string $assignment): self
        {
            $this->assignment = $assignment;
            return $this;
        }

        /** Record every query scope condition. */
        public function where(string $condition): self
        {
            $this->conditions[] = $condition;
            return $this;
        }

        /** Record the bound identifier and parameter type. */
        public function bind(string $name, mixed $value, string $type): self
        {
            $this->bindings[$name] = [$value, $type];
            return $this;
        }
    }

    final class FinalizerDatabase implements DatabaseInterface
    {
        public array $executed = [];
        public array $column = [];
        public mixed $result = null;
        public mixed $insertId = '0042';
        public array $inserts = [];
        public int $resultReads = 0;
        public array $resultQueries = [];
        public int $schemaReads = 0;
        public array $rounds = [];
        public array $scriptedLists = [];
        public array $listLimits = [];
        private int $limit = 0;
        public array $listQueries = [];
        public array $updates = [];
        public ?string $failUpdateTable = null;
        public bool $success = true;
        public bool $insertSuccess = true;
        public ?Throwable $failure = null;
        private FinalizerQuery $query;

        /** Return a fresh fixture query. */
        public function createQuery(): FinalizerQuery { return new FinalizerQuery(); }

        /** Quote the supplied fixture identifier. */
        public function quoteName(string $name, ?string $alias = null): string { return '[' . $name . ']' . ($alias === null ? '' : ' AS ' . $alias); }

        /** Capture the query awaiting execution. */
        public function setQuery(FinalizerQuery $query, int $offset = 0, int $limit = 0): void { $this->query = $query; $this->limit = $limit; }

        /** Record the grouped query and return the scripted round aggregates. */
        public function loadObjectList(): array { $this->listQueries[] = $this->query; $this->listLimits[] = $this->limit; return $this->scriptedLists !== [] ? array_shift($this->scriptedLists) : $this->rounds; }

        /** Capture round/project updates and allow a controlled write failure. */
        public function updateObject(string $table, object $row, string $key): bool
        {
            $this->updates[] = [$table, clone $row, $key];
            return $this->failUpdateTable !== $table;
        }

        /** Return the scripted match identifiers. */
        public function loadColumn(): array { return $this->column; }

        /** Return the scripted seasonal assignment lookup. */
        public function loadResult(): mixed { ++$this->resultReads; $this->resultQueries[] = $this->query; return $this->result; }

        /** Supply columns required by seasonal assignments. */
        public function getTableColumns(string $table): array
        {
            ++$this->schemaReads;
            return array_fill_keys(['person_id', 'season_id', 'team_id', 'project_id', 'persontype', 'picture', 'position_id', 'project_position_id', 'published', 'jerseynumber', 'active', 'notes', 'extended', 'ordering', 'market_value', 'market_text', 'played_time', 'checked_out', 'picture_blob'], 'varchar');
        }

        /** Capture a seasonal assignment insert. */
        public function insertObject(string $table, object $row): bool
        {
            $this->inserts[] = [$table, clone $row];
            return $this->insertSuccess;
        }

        /** Return a scripted generated identifier. */
        public function insertid(): mixed { return $this->insertId; }

        /** Record a write and simulate success, false or a driver exception. */
        public function execute(): bool
        {
            $this->executed[] = $this->query;
            if ($this->failure !== null) {
                throw $this->failure;
            }
            return $this->success;
        }
    }

    /** Assert a scoped write invariant with a descriptive failure message. */
    function verifyFinalizer(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $update = new ReflectionMethod(XmlProjectFinalizerService::class, 'remapMemberReferences');
    $delete = new ReflectionMethod(XmlProjectFinalizerService::class, 'deleteProjectStagingRows');
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $update->invoke($service, '#__sportsmanagement_match_player', 'teamplayer_id', [7 => 42], []);
    $delete->invoke($service, '#__sportsmanagement_team_player', []);
    verifyFinalizer($database->executed === [], 'Empty scope must not perform writes');

    $cases = [
        [$update, ['#__sportsmanagement_match_player', 'teamplayer_id', [7 => 42], [12, 19]], 'Unable to remap imported match member references.'],
        [$delete, ['#__sportsmanagement_team_player', [3, 5]], 'Unable to remove processed project staging records.'],
    ];

    foreach ($cases as [$method, $args, $message]) {
        $database = new FinalizerDatabase();
        $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
        verifyFinalizer(count($database->executed) === 1, 'Expected exactly one write');
        $query = $database->executed[0];
        verifyFinalizer($query->table === '[' . $args[0] . ']', 'Wrong target table');
        if ($method === $update) {
            verifyFinalizer($query->operation === 'update', 'Wrong update operation');
            verifyFinalizer($query->assignment === '[teamplayer_id] = CASE [teamplayer_id] WHEN 7 THEN 42 ELSE [teamplayer_id] END', 'Wrong reference assignment');
            verifyFinalizer($query->conditions === ['[teamplayer_id] IN (7)', '[match_id] IN (12,19)'], 'Incorrect match scope');
            verifyFinalizer($query->bindings === [], 'Incorrect identifier bindings');
        } else {
            verifyFinalizer($query->operation === 'delete', 'Wrong delete operation');
            verifyFinalizer($query->conditions === ['[projectteam_id] IN (3,5)'], 'Incorrect staging deletion scope');
        }

        $database = new FinalizerDatabase();
        $database->success = false;
        try {
            $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
            throw new LogicException('False execution result ignored');
        } catch (RuntimeException $exception) {
            verifyFinalizer($exception->getCode() === 500 && $exception->getMessage() === $message, 'Incorrect write failure');
            verifyFinalizer(count($database->executed) === 1, 'Unexpected additional write');
        }

        $database = new FinalizerDatabase();
        $database->failure = new RuntimeException('Simulated driver exception');
        try {
            $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
            throw new LogicException('Driver exception ignored');
        } catch (RuntimeException $exception) {
            verifyFinalizer($exception === $database->failure, 'Original driver exception replaced');
        }
    }

    $database = new FinalizerDatabase();
    $database->column = ['0012', 19, '12', '19bad', [], true, -1, 0];
    $method = new ReflectionMethod(XmlProjectFinalizerService::class, 'loadProjectMatchIds');
    verifyFinalizer($method->invoke(new XmlProjectFinalizerService($database), 3) === [12, 19], 'Malformed or duplicate match IDs escaped scope validation');

    $seasonPerson = new ReflectionMethod(XmlProjectFinalizerService::class, 'resolveSeasonPerson');
    $seasonMember = new ReflectionMethod(XmlProjectFinalizerService::class, 'resolveSeasonTeamPerson');
    foreach ([[$seasonPerson, [7, 5, 1, '', 0]], [$seasonMember, [(object) [], 7, 5, 9, 1, 0, 0]]] as [$method, $args]) {
        $database = new FinalizerDatabase();
        $database->result = '0042';
        verifyFinalizer($method->invokeArgs(new XmlProjectFinalizerService($database), $args) === 42 && $database->inserts === [], 'Existing seasonal assignment was not reused');
        $database->result = null;
        verifyFinalizer($method->invokeArgs(new XmlProjectFinalizerService($database), $args) === 42 && count($database->inserts) === 1, 'Generated seasonal identifier was not resolved');
        foreach ([0, '42bad', [], true] as $invalid) {
            $database = new FinalizerDatabase();
            $database->insertId = $invalid;
            try {
                $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
                throw new LogicException('Expected invalid seasonal ID failure');
            } catch (RuntimeException $exception) {
                verifyFinalizer($exception->getCode() === 500 && count($database->inserts) === 1 && $database->executed === [], 'Invalid seasonal ID did not abort');
            }
        }
    }

    // Portable fields survive staging finalization, without local metadata.
    foreach ([1, 2] as $role) {
        $database = new FinalizerDatabase();
        $service = new XmlProjectFinalizerService($database);
        $member = (object) [
            'published' => 0, 'active' => 0, 'notes' => 'Notiz', 'extended' => '{"mode":1}', 'ordering' => 9,
            'picture' => 'images/com_joomleague/person.png', 'jerseynumber' => 12, 'market_value' => 100,
            'market_text' => 'Value', 'played_time' => 90, 'checked_out' => 17, 'picture_blob' => 'binary',
        ];
        $seasonMember->invoke($service, $member, 7, 5, 9, $role, 4, 8);
        $row = $database->inserts[0][1];
        verifyFinalizer($row->published === 0 && $row->active === 0 && $row->notes === 'Notiz'
            && $row->extended === '{"mode":1}' && $row->ordering === 9
            && $row->picture === 'images/com_sportsmanagement/person.png', 'Portable seasonal member fields lost');
        foreach (['jerseynumber', 'market_value', 'market_text', 'played_time'] as $field) {
            verifyFinalizer(property_exists($row, $field) === ($role === 1), 'Player-only field reached wrong role');
        }
        verifyFinalizer(!property_exists($row, 'checked_out') && !property_exists($row, 'picture_blob'), 'Local metadata reached seasonal insert');
        $database->result = 42;
        $seasonMember->invoke($service, $member, 7, 5, 9, $role, 4, 8);
        verifyFinalizer(count($database->inserts) === 1, 'Existing seasonal assignment was overwritten');
    }

    // Successful reads and writes are reused only within the current cache scope.
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $database->result = '0042';
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 1, '', 0) === 42, 'Initial seasonal lookup failed');
    $database->result = '0043';
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 1, '', 0) === 42 && $database->resultReads === 1, 'Seasonal person lookup was repeated');
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 2, '', 0) === 43 && $database->resultReads === 2, 'Seasonal person roles shared a cache entry');
    verifyFinalizer($seasonPerson->invoke($service, 7, 6, 1, '', 0) === 43 && $database->resultReads === 3, 'Different seasons shared a cache entry');

    $reset = new ReflectionMethod(XmlProjectFinalizerService::class, 'resetLookupCaches');
    $reset->invoke($service);
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 1, '', 0) === 43 && $database->resultReads === 4, 'Seasonal cache survived reset');

    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $database->result = null;
    $seasonPerson->invoke($service, 7, 5, 1, '', 0);
    $seasonPerson->invoke($service, 7, 5, 1, '', 0);
    $seasonPerson->invoke($service, 8, 5, 1, '', 0);
    verifyFinalizer(count($database->inserts) === 2 && $database->resultReads === 2 && $database->schemaReads === 1, 'Inserted person or schema lookup was not cached');

    // Seasonal team lookups cache hits and misses separately by season and assignment.
    $resolveTeam = new ReflectionMethod(XmlProjectFinalizerService::class, 'resolveTeamId');
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $database->result = '0017';
    verifyFinalizer($resolveTeam->invoke($service, 9, 5) === 17, 'Season team lookup failed');
    $database->result = 18;
    verifyFinalizer($resolveTeam->invoke($service, 9, 5) === 17 && $database->resultReads === 1, 'Season team hit not cached');
    verifyFinalizer($resolveTeam->invoke($service, 9, 6) === 18, 'Season team cache ignored season');
    verifyFinalizer($resolveTeam->invoke($service, 10, 5) === 18, 'Season team cache ignored assignment');
    $database->result = null;
    verifyFinalizer($resolveTeam->invoke($service, 11, 5) === 0, 'Missing season team not detected');
    $database->result = 19;
    verifyFinalizer($resolveTeam->invoke($service, 11, 5) === 0 && $database->resultReads === 4, 'Season team miss not cached');
    $reset->invoke($service);
    verifyFinalizer($resolveTeam->invoke($service, 11, 5) === 19 && $database->resultReads === 5, 'Season team cache survived reset');

    // Every component of the seasonal member identity must participate in its cache key.
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $member = (object) [];
    $database->result = 42;
    verifyFinalizer($seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0) === 42, 'Season member lookup failed');
    $database->result = 43;
    for ($i = 0; $i < 100; ++$i) {
        verifyFinalizer($seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0) === 42, 'Repeated member lookup changed ID');
    }
    verifyFinalizer($database->resultReads === 1, 'Repeated member lookups reached SQL');
    foreach ([[8, 5, 9, 1], [7, 6, 9, 1], [7, 5, 10, 1], [7, 5, 9, 2]] as [$person, $season, $team, $role]) {
        verifyFinalizer($seasonMember->invoke($service, $member, $person, $season, $team, $role, 0, 0) === 43, 'Distinct member identity shared a cache entry');
    }
    verifyFinalizer($database->resultReads === 5 && $database->inserts === [], 'Member cache identity or write behavior changed');
    $reset->invoke($service);
    verifyFinalizer($seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0) === 43 && $database->resultReads === 6, 'Member cache survived reset');

    // Failed inserts and invalid generated IDs must never become cached successes.
    foreach ([false, true] as $invalidId) {
        $database = new FinalizerDatabase();
        $service = new XmlProjectFinalizerService($database);
        $database->insertSuccess = $invalidId;
        $database->insertId = 0;
        try {
            $seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0);
            throw new LogicException('Expected member insert failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500, 'Wrong member insert failure status');
        }
        $database->insertSuccess = true;
        $database->insertId = 73;
        verifyFinalizer($seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0) === 73, 'Failed member insert poisoned cache');
        verifyFinalizer($seasonMember->invoke($service, $member, 7, 5, 9, 1, 0, 0) === 73 && $database->resultReads === 2 && count($database->inserts) === 2, 'Successful member insert was not cached');
    }

    $ensure = new ReflectionMethod(XmlProjectFinalizerService::class, 'ensureProjectPosition');
    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $ensure->invoke($service, 7, 3, 0, 1);
    verifyFinalizer($database->resultReads === 0, 'Absent project position triggered lookup');
    $database->result = '007';
    $ensure->invoke($service, 7, 3, 4, 1);
    $ensure->invoke($service, 7, 3, 4, 1);
    verifyFinalizer($database->resultReads === 1 && $database->inserts === [], 'Existing project position was not cached');
    $database->result = null;
    $ensure->invoke($service, 7, 3, 4, 2);
    $ensure->invoke($service, 7, 3, 4, 2);
    $ensure->invoke($service, 7, 3, 5, 2);
    verifyFinalizer($database->resultReads === 3 && count($database->inserts) === 2 && $database->schemaReads === 1, 'Project position cache ignored role or position');
    $reset->invoke($service);
    $ensure->invoke($service, 7, 3, 4, 2);
    verifyFinalizer($database->resultReads === 4 && $database->schemaReads === 2, 'Project position or schema cache survived reset');

    // Staged members are read in bounded pages without losing reference mappings.
    $finalizeMembers = new ReflectionMethod(XmlProjectFinalizerService::class, 'finalizeMembers');
    foreach ([1, 2] as $role) {
        $database = new FinalizerDatabase();
        $database->result = 42;
        $firstPage = [];
        foreach (range(1, 500) as $id) {
            $firstPage[] = (object) ['id' => $id, 'person_id' => 7];
        }
        $database->scriptedLists = [$firstPage, [(object) ['id' => 501, 'person_id' => 7]]];
        $map = [];
        $table = $role === 1 ? '#__sportsmanagement_team_player' : '#__sportsmanagement_team_staff';
        $args = [$table, 3, 4, 5, 9, $role, &$map];
        $finalizeMembers->invokeArgs(new XmlProjectFinalizerService($database), $args);
        verifyFinalizer($map === array_fill_keys(range(1, 501), 42), 'Paged finalization lost member mappings');
        verifyFinalizer($database->listLimits === [500, 500] && $database->resultReads === 2 && $database->inserts === [], 'Member pages or seasonal caches changed');
        foreach ([0, 500] as $index => $cursor) {
            $query = $database->listQueries[$index];
            verifyFinalizer($query->table === '[' . $table . '] AS s' && $query->conditions === ['[s.projectteam_id] = :projectTeamId', '[s.id] > :cursor'] && $query->ordering === ['[s.id] ASC'], 'Member page escaped team scope');
            verifyFinalizer($query->bindings === [':projectTeamId' => [3, 'integer'], ':cursor' => [$cursor, 'integer']], 'Member page cursor changed');
        }
    }

    $database = new FinalizerDatabase();
    $database->result = 42;
    $database->scriptedLists = [[(object) ['id' => 2, 'person_id' => 7], (object) ['id' => 1, 'person_id' => 7]]];
    $map = [];
    try {
        $finalizeMembers->invokeArgs(new XmlProjectFinalizerService($database), ['#__sportsmanagement_team_player', 3, 4, 5, 9, 1, &$map]);
        throw new LogicException('Expected invalid staged member cursor failure');
    } catch (RuntimeException $error) {
        verifyFinalizer($error->getCode() === 500 && $map === [2 => 42], 'Invalid member cursor accepted');
    }

    // Referee pagination uses immutable IDs even though person references are updated.
    $finalizeReferees = new ReflectionMethod(XmlProjectFinalizerService::class, 'finalizeReferees');
    foreach ([0, 500, 501] as $count) {
        $database = new FinalizerDatabase();
        $database->result = 42;
        $rows = [];
        for ($id = 1; $id <= $count; ++$id) {
            $rows[] = (object) ['id' => $id, 'person_id' => 7, 'picture' => ''];
        }
        $database->scriptedLists = array_chunk($rows, 500);
        if ($count % 500 === 0) {
            $database->scriptedLists[] = [];
        }
        $finalizeReferees->invoke(new XmlProjectFinalizerService($database), 3, 5);
        verifyFinalizer(count($database->updates) === $count && $database->resultReads === ($count > 0 ? 1 : 0), 'Referee pagination lost rows or repeated seasonal lookup');
        verifyFinalizer($database->listLimits === array_fill(0, intdiv($count, 500) + 1, 500), 'Referee pagination limit changed');
        foreach ($database->listQueries as $index => $query) {
            verifyFinalizer($query->table === '[#__sportsmanagement_project_referee]' && $query->conditions === ['[project_id] = :projectId', '[id] > :cursor'] && $query->ordering === ['[id] ASC'], 'Referee page escaped project scope');
            verifyFinalizer($query->bindings === [':projectId' => [3, 'integer'], ':cursor' => [$index * 500, 'integer']], 'Referee cursor changed');
        }
        foreach ($database->updates as $index => [$table, $row, $key]) {
            verifyFinalizer($table === '#__sportsmanagement_project_referee' && $key === 'id' && $row->id === $index + 1 && $row->person_id === 42, 'Referee update changed identity or assignment');
        }
        if ($count > 0) {
            verifyFinalizer($database->resultQueries[0]->bindings[':personType'] === [3, 'integer'], 'Referee role changed');
        }
    }

    foreach (['cursor', 'person', 'write'] as $failureMode) {
        $database = new FinalizerDatabase();
        $database->result = 42;
        $database->scriptedLists = [[(object) ['id' => 1, 'person_id' => 7], (object) ['id' => $failureMode === 'cursor' ? 1 : 2, 'person_id' => $failureMode === 'person' ? 0 : 7]]];
        if ($failureMode === 'write') {
            $database->failUpdateTable = '#__sportsmanagement_project_referee';
        }
        try {
            $finalizeReferees->invoke(new XmlProjectFinalizerService($database), 3, 5);
            throw new LogicException('Expected referee finalization failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500 && count($database->updates) === 1 && count($database->listQueries) === 1, 'Referee failure did not stop processing');
        }
    }

    // Project team pages are lazy and remain safe when nested queries use the connection.
    $loadTeams = new ReflectionMethod(XmlProjectFinalizerService::class, 'loadProjectTeams');
    foreach ([0, 500, 501, 1001] as $count) {
        $database = new FinalizerDatabase();
        $rows = [];
        for ($id = 1; $id <= $count; ++$id) {
            $rows[] = (object) ['id' => $id, 'team_id' => 17];
        }
        $database->scriptedLists = array_chunk($rows, 500);
        if ($count % 500 === 0) {
            $database->scriptedLists[] = [];
        }
        $service = new XmlProjectFinalizerService($database);
        $teams = $loadTeams->invoke($service, 3);
        verifyFinalizer($teams instanceof Generator && $database->listQueries === [], 'Project team generator is not lazy');
        $ids = [];
        $database->result = 42;
        foreach ($teams as $team) {
            $ids[] = $team->id;
            $resolveTeam->invoke($service, $team->team_id, 5);
        }
        verifyFinalizer($ids === ($count > 0 ? range(1, $count) : []), 'Project team pagination lost or repeated IDs');
        verifyFinalizer($database->listLimits === array_fill(0, intdiv($count, 500) + 1, 500), 'Project team page size changed');
        foreach ($database->listQueries as $index => $query) {
            verifyFinalizer($query->table === '[#__sportsmanagement_project_team]' && $query->conditions === ['[project_id] = :projectId', '[id] > :cursor'] && $query->ordering === ['[id] ASC'], 'Project team page escaped project scope');
            verifyFinalizer($query->bindings === [':projectId' => [3, 'integer'], ':cursor' => [$index * 500, 'integer']], 'Project team page cursor changed');
        }
        verifyFinalizer($database->resultReads === ($count > 0 ? 1 : 0) && $database->inserts === [] && $database->updates === [], 'Project team iterator caused unexpected database operations');
    }
    $database = new FinalizerDatabase();
    $database->scriptedLists = [[(object) ['id' => 2, 'team_id' => 17], (object) ['id' => 2, 'team_id' => 17]]];
    try {
        iterator_to_array($loadTeams->invoke(new XmlProjectFinalizerService($database), 3));
        throw new LogicException('Expected invalid project team cursor failure');
    } catch (RuntimeException $error) {
        verifyFinalizer($error->getCode() === 500 && count($database->listQueries) === 1, 'Invalid project team cursor accepted');
    }

    // Large public finalizations retain all writes but summarize excess success messages.
    $database = new FinalizerDatabase();
    $database->result = 42;
    $service = new XmlProjectFinalizerService($database);
    $rows = [];
    foreach (range(1, 1501) as $id) {
        $rows[] = (object) ['id' => $id, 'person_id' => 7, 'picture' => ''];
    }
    $database->scriptedLists = array_merge(array_chunk($rows, 500), [[], []]);
    $report = $service->finalize(3, 5)['messages']['Finalizing project member data:'];
    verifyFinalizer(substr_count($report, '>Prepared referee seasonal assignment:') === 1000, 'Detailed success report exceeded limit');
    verifyFinalizer(str_contains($report, 'Additional prepared referee seasonal assignment: </span><strong>501</strong>'), 'Omitted success count incorrect');
    verifyFinalizer(count(array_filter($database->updates, static fn (array $update): bool => $update[0] === '#__sportsmanagement_project_referee')) === 1501, 'Report limit affected referee writes');

    $database->scriptedLists = [[(object) ['id' => 1, 'person_id' => 7]], [], []];
    $report = $service->finalize(3, 5)['messages']['Finalizing project member data:'];
    verifyFinalizer(substr_count($report, '>Prepared referee seasonal assignment:') === 1 && !str_contains($report, 'Additional prepared'), 'Report counters leaked across finalizations');

    $createMessage = new ReflectionMethod(XmlProjectFinalizerService::class, 'createdMessage');
    $skipMessage = new ReflectionMethod(XmlProjectFinalizerService::class, 'skippedMessage');
    $service = new XmlProjectFinalizerService(new FinalizerDatabase());
    for ($i = 1; $i <= 1000; ++$i) {
        verifyFinalizer($createMessage->invoke($service, 'player seasonal assignment', $i) !== '', 'Success report truncated too early');
    }
    verifyFinalizer($createMessage->invoke($service, 'staff seasonal assignment', 1001) === '', 'Excess success report was not summarized');
    verifyFinalizer(str_contains($skipMessage->invoke($service, 'project-team finalization', 17), '<strong>17</strong>'), 'Warning lost after success report limit');

    // A single project-scoped aggregate read replaces per-round lookups.
    $roundDates = new ReflectionMethod(XmlProjectFinalizerService::class, 'updateRoundDates');
    $roundRows = [
        (object) ['id' => 34, 'roundcode' => 4, 'first_match' => '2026-10-04 10:00:00', 'last_match' => '2026-10-05 18:00:00', 'has_unfinished' => '1'],
        (object) ['id' => 33, 'roundcode' => 3, 'first_match' => '2026-09-27 12:00:00', 'last_match' => '2026-09-27 16:00:00', 'has_unfinished' => 1],
        (object) ['id' => 32, 'roundcode' => 2, 'first_match' => null, 'last_match' => null, 'has_unfinished' => 0],
        (object) ['id' => 31, 'roundcode' => 1, 'first_match' => '2026-09-13 12:00:00', 'last_match' => '2026-09-13 16:00:00', 'has_unfinished' => 0],
    ];
    $database = new FinalizerDatabase();
    $database->rounds = $roundRows;
    $roundDates->invoke(new XmlProjectFinalizerService($database), 3);
    verifyFinalizer(count($database->listQueries) === 1 && $database->resultReads === 0, 'Round dates required repeated reads');
    $query = $database->listQueries[0];
    verifyFinalizer($query->table === '[#__sportsmanagement_round] AS r' && $query->joins === [['LEFT', '[#__sportsmanagement_match] AS m ON [m.round_id] = [r.id]']], 'Round aggregation lost empty rounds or match scope');
    verifyFinalizer($query->conditions === ['[r.project_id] = :projectId'] && $query->bindings === [':projectId' => [3, 'integer']], 'Round aggregation project scope missing');
    verifyFinalizer($query->groups === ['[r.id]', '[r.roundcode]'] && $query->ordering === ['[r.roundcode] DESC'], 'Round grouping or ordering changed');
    verifyFinalizer(in_array('MIN([m.match_date]) AS [first_match]', $query->projection, true) && in_array('MAX([m.match_date]) AS [last_match]', $query->projection, true) && in_array('MAX(CASE WHEN [m.id] IS NOT NULL AND [m.team1_result] IS NULL THEN 1 ELSE 0 END) AS [has_unfinished]', $query->projection, true), 'Round aggregation expressions incomplete');
    verifyFinalizer(count($database->updates) === 4 && $database->updates[0][1]->round_date_first === '2026-10-04' && $database->updates[0][1]->round_date_last === '2026-10-05', 'Round date boundaries changed');
    verifyFinalizer($database->updates[3][0] === '#__sportsmanagement_project' && $database->updates[3][1]->current_round === 33, 'Historical unfinished round selection changed');

    foreach ([[[], 0], [[(object) ['id' => 31, 'first_match' => null, 'last_match' => null, 'has_unfinished' => 0]], 31], [[(object) ['id' => 32, 'first_match' => null, 'last_match' => null, 'has_unfinished' => 1], (object) ['id' => 31, 'first_match' => null, 'last_match' => null, 'has_unfinished' => 0]], 31]] as [$rows, $expected]) {
        $database = new FinalizerDatabase();
        $database->rounds = $rows;
        $roundDates->invoke(new XmlProjectFinalizerService($database), 3);
        verifyFinalizer(count($database->listQueries) === 1 && count($database->updates) === 1 && $database->updates[0][1]->current_round === $expected, 'Empty or undated round fallback changed');
    }

    foreach (['#__sportsmanagement_round', '#__sportsmanagement_project'] as $table) {
        $database = new FinalizerDatabase();
        $database->rounds = $roundRows;
        $database->failUpdateTable = $table;
        try {
            $roundDates->invoke(new XmlProjectFinalizerService($database), 3);
            throw new LogicException('Expected round update failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500, 'Wrong round update failure code');
        }
    }

    // A simultaneous CASE update must not cascade overlapping member IDs.
    $remap = new ReflectionMethod(XmlProjectFinalizerService::class, 'remapMemberReferences');
    foreach ([[12 => 15, 15 => 27], [12 => 15, 15 => 12]] as $mapping) {
        $database = new FinalizerDatabase();
        $service = new XmlProjectFinalizerService($database);
        $remap->invoke($service, '#__sportsmanagement_match_player', 'teamplayer_id', $mapping, [81, 82]);
        verifyFinalizer(count($database->executed) === 1, 'Overlapping IDs required sequential updates');
        $query = $database->executed[0];
        verifyFinalizer($query->assignment === '[teamplayer_id] = CASE [teamplayer_id] WHEN 12 THEN 15 WHEN 15 THEN ' . $mapping[15] . ' ELSE [teamplayer_id] END', 'Incorrect simultaneous ID mapping');
        verifyFinalizer($query->conditions === ['[teamplayer_id] IN (12,15)', '[match_id] IN (81,82)'], 'Simultaneous remapping escaped project scope');
    }
    foreach ([[[], [81]], [[12 => 15], []], [[12 => 12], [81]]] as [$mapping, $matches]) {
        $database = new FinalizerDatabase();
        $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_player', 'in_for', $mapping, $matches);
        verifyFinalizer($database->executed === [], 'Empty or identity mapping issued an unnecessary update');
    }
    foreach ([[0 => 15], [12 => 0], [12 => '15bad'], ['12bad' => 15]] as $mapping) {
        $database = new FinalizerDatabase();
        try {
            $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_player', 'teamplayer_id', $mapping, [81]);
            throw new LogicException('Expected invalid mapping failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500 && $database->executed === [], 'Invalid mapping reached SQL');
        }
    }
    $database = new FinalizerDatabase();
    $database->success = false;
    try {
        $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_staff', 'team_staff_id', [12 => 15], [81]);
        throw new LogicException('Expected remapping write failure');
    } catch (RuntimeException $error) {
        verifyFinalizer($error->getCode() === 500 && count($database->executed) === 1, 'Remapping write failure not propagated');
    }

    // Match batches must be disjoint even when input IDs repeat.
    $database = new FinalizerDatabase();
    $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_player', 'teamplayer_id', [12 => 15, 15 => 27], array_merge(range(1, 501), [1, '0501']));
    verifyFinalizer(count($database->executed) === 2, 'Match scope was not batched or deduplicated');
    verifyFinalizer($database->executed[0]->conditions[1] === '[match_id] IN (' . implode(',', range(1, 500)) . ')' && $database->executed[1]->conditions[1] === '[match_id] IN (501)', 'Match batches overlap or omit IDs');

    // More than 1,000 mappings use immutable relation IDs, not member IDs.
    $mapping = [];
    foreach (range(1, 1001) as $id) {
        $mapping[$id] = $id + 1;
    }
    $firstPage = [];
    foreach (range(1, 500) as $id) {
        $firstPage[] = (object) ['id' => $id, 'teamplayer_id' => $id];
    }
    $database = new FinalizerDatabase();
    $database->scriptedLists = [$firstPage, [(object) ['id' => 501, 'teamplayer_id' => 501], (object) ['id' => 502, 'teamplayer_id' => 9000]]];
    $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_player', 'teamplayer_id', $mapping, [81]);
    verifyFinalizer(count($database->listQueries) === 2 && $database->listLimits === [500, 500] && count($database->executed) === 2, 'Large remapping did not use bounded pages');
    verifyFinalizer($database->listQueries[0]->bindings === [':cursor' => [0, 'integer']] && $database->listQueries[1]->bindings === [':cursor' => [500, 'integer']], 'Relation cursor did not advance');
    verifyFinalizer($database->executed[0]->conditions === ['[id] IN (' . implode(',', range(1, 500)) . ')', '[match_id] IN (81)'], 'First large mapping write not scoped by relation ID');
    verifyFinalizer($database->executed[1]->assignment === '[teamplayer_id] = CASE [id] WHEN 501 THEN 502 ELSE [teamplayer_id] END' && $database->executed[1]->conditions === ['[id] IN (501)', '[match_id] IN (81)'], 'Large mapping changed an unrelated member or used mutable key');

    foreach ([[81, 0], [81, '82bad']] as $invalidScope) {
        $database = new FinalizerDatabase();
        try {
            $remap->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_match_player', 'teamplayer_id', [12 => 15], $invalidScope);
            throw new LogicException('Expected invalid match scope failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500 && $database->executed === [], 'Malformed match scope reached SQL');
        }
    }

    // New imports must resolve only the explicit role, never generic historical rows.
    foreach ([[$seasonPerson, [7, 5, 3, '', 0], 3], [$seasonMember, [(object) [], 7, 5, 9, 2, 0, 0], 2]] as [$method, $args, $role]) {
        $database = new FinalizerDatabase();
        $database->result = '0042';
        $method->invokeArgs(new XmlProjectFinalizerService($database), $args);
        $query = $database->resultQueries[0];
        verifyFinalizer($query->ordering === ['[id] ASC'], 'Seasonal role priority is not deterministic');
        verifyFinalizer(in_array('[persontype] = :personType', $query->conditions, true) && $query->bindings[':personType'] === [$role, 'integer'], 'Seasonal lookup allowed an ambiguous historical role');
    }

    $database = new FinalizerDatabase();
    $delete->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_team_staff', array_merge(range(1, 1001), ['0001', 501, 1001]));
    verifyFinalizer(count($database->executed) === 3, 'Large cleanup was not batched or deduplicated');
    foreach ([range(1, 500), range(501, 1000), [1001]] as $index => $ids) {
        verifyFinalizer($database->executed[$index]->conditions === ['[projectteam_id] IN (' . implode(',', $ids) . ')'], 'Cleanup batch escaped project team scope');
    }
    foreach ([0, '501bad', true, []] as $invalid) {
        $database = new FinalizerDatabase();
        try {
            $delete->invoke(new XmlProjectFinalizerService($database), '#__sportsmanagement_team_player', array_merge(range(1, 501), [$invalid]));
            throw new LogicException('Expected invalid cleanup scope failure');
        } catch (RuntimeException $error) {
            verifyFinalizer($error->getCode() === 500 && $database->executed === [], 'Malformed cleanup scope caused partial deletion');
        }
    }

    $database = new FinalizerDatabase();
    $service = new XmlProjectFinalizerService($database);
    $database->result = null;
    $database->insertId = 41;
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 1, '', 0) === 41, 'Player seasonal assignment not created');
    $database->insertId = 42;
    verifyFinalizer($seasonPerson->invoke($service, 7, 5, 2, '', 0) === 42, 'Staff seasonal assignment not created separately');
    verifyFinalizer(count($database->inserts) === 2 && $database->inserts[0][1]->persontype === 1 && $database->inserts[1][1]->persontype === 2, 'Seasonal person roles collapsed into a shared assignment');
    $database->insertId = 43;
    $seasonMember->invoke($service, (object) [], 7, 5, 9, 1, 0, 0);
    $database->insertId = 44;
    $seasonMember->invoke($service, (object) [], 7, 5, 9, 2, 0, 0);
    verifyFinalizer(count($database->inserts) === 4 && $database->inserts[2][1]->persontype === 1 && $database->inserts[3][1]->persontype === 2, 'Team memberships shared ambiguous role');
    $ensure->invoke($service, 7, 3, 4, 1);
    $ensure->invoke($service, 7, 3, 4, 2);
    verifyFinalizer(count($database->inserts) === 6 && $database->inserts[4][1]->persontype === 1 && $database->inserts[5][1]->persontype === 2, 'Project positions did not retain explicit roles');
    foreach ($database->resultQueries as $query) {
        verifyFinalizer(in_array('[persontype] = :personType', $query->conditions, true) && in_array($query->bindings[':personType'][0], [1, 2], true), 'Role-zero reference could be reused');
    }

    echo "XML project finalizer regression: OK\n";
}
