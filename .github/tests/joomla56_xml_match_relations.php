<?php
/**
 * Regression coverage for native XML match and member relation mappings.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; public const STRING = 'string'; }
}
namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Preserve the supplied name for isolated import alias checks. */
        public static function stringURLSafe(string $value): string { return $value; }
    }
}
namespace {
    use Joomla\Database\DatabaseInterface;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMatchImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMatchDetailImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMatchStatisticImportService;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportIdentifier;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectStructureImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectScheduleImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectPositionStatisticImportService;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectTournamentImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectTemplateImportService;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPositionEventTypeImportService;

    define('_JEXEC', 1);
    define('JPATH_COMPONENT_SITE', __DIR__ . '/nonexistent-template-fixture');
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportFieldFilter.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPositionRoleValidator.php';
    foreach (['XmlProjectMemberImportService', 'XmlImportMatchTeamValidator', 'XmlProjectMatchImportService', 'XmlProjectMatchDetailImportService', 'XmlProjectMatchStatisticImportService', 'XmlProjectStructureImportService', 'XmlProjectScheduleImportService', 'XmlProjectPositionStatisticImportService', 'XmlProjectTournamentImportService', 'XmlProjectTemplateImportService', 'XmlPositionEventTypeImportService'] as $service) {
        require dirname(__DIR__, 2) . '/admin/src/Service/' . $service . '.php';
    }

    final class RelationQuery {
        public array $values = [];
        public array $ordering = [];
        /** Accept the projection for a simulated seasonal member query. */
        public function select(string|array $field): self { return $this; }
        /** Accept the destination table. */
        public function from(string $table): self { return $this; }
        /** Accept the join without executing SQL. */
        public function join(string $type, string $condition): self { return $this; }
        /** Accept a bound lookup condition. */
        public function where(string $condition): self { return $this; }
        /** Capture role priority for final seasonal membership resolution. */
        public function order(string $field): self { $this->ordering[] = $field; return $this; }
        /** Capture integer and string lookup parameters for verification. */
        public function bind(string $key, int|string $value, string $type): self
        {
            $this->values[$key] = $value;
            return $this;
        }
    }

    final class RelationDatabase implements DatabaseInterface {
        public array $writes = [];
        public array $updates = [];
        public array $insertIds = [];
        public array $results = [];
        public array $objects = [];
        public array $queries = [];
        public array $queryOrders = [];
        public array $positionRoles = [204 => 1];
        public array $schemaReads = [];
        public array $schemaColumns = ['id' => 'int', 'note' => 'text', 'name' => 'varchar', 'parent_id' => 'int'];
        private array $lastBindings = [];
        public mixed $nextId = '00101';
        /** Record schema lookups and expose the currently installed fixture columns. */
        public function getTableColumns(string $table): array
        {
            $this->schemaReads[] = $table;
            return $this->schemaColumns;
        }
        /** Record the destination row without touching a real database. */
        public function insertObject(string $table, object $row): bool
        {
            $this->writes[] = [$table, clone $row];
            return true;
        }
        /** Simulate a driver returning an inserted ID as a string or invalid value. */
        public function insertid(): mixed { return $this->insertIds === [] ? $this->nextId : array_shift($this->insertIds); }
        /** Capture a hierarchy update without executing SQL. */
        public function updateObject(string $table, object $row, string $key): bool
        {
            $this->updates[] = [$table, clone $row, $key];
            return true;
        }
        /** Construct an isolated query object. */
        public function createQuery(): RelationQuery { return new RelationQuery(); }
        /** Return the identifier and optional alias without SQL quoting. */
        public function quoteName(string $name, ?string $alias = null): string
        {
            return $alias === null ? $name : $name . ' AS ' . $alias;
        }
        /** Record lookup parameters for the seasonal relation resolution. */
        public function setQuery(RelationQuery $query, int $offset, int $limit): void
        {
            $this->lastBindings = $query->values;
            $this->queries[] = $query->values;
            $this->queryOrders[] = $query->ordering;
        }
        /** Return the next scripted SQL result. */
        public function loadResult(): mixed {
            if (isset($this->lastBindings[':rolePositionId'])) {
                return $this->positionRoles[$this->lastBindings[':rolePositionId']] ?? null;
            }
            return array_shift($this->results);
        }
        /** Return the next scripted project lookup record. */
        public function loadObject(): ?object { return array_shift($this->objects); }
    }

    /** Assert a mapping invariant with a descriptive failure. */
    function verifyRelation(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    foreach ([1, '1', '0001', PHP_INT_MAX, (string) PHP_INT_MAX] as $valid) {
        verifyRelation(XmlImportIdentifier::positiveId($valid) === (int) $valid, 'Shared identifier rejected a valid ID');
    }
    foreach ([null, '', 0, '000', -1, '-1', true, false, 1.5, [], new stdClass(), '1bad', ' 1', '1e2', str_repeat('9', 40)] as $invalid) {
        verifyRelation(XmlImportIdentifier::positiveId($invalid) === 0, 'Shared identifier accepted an invalid ID');
    }
    foreach ([null, '', 0, '0', '000'] as $absent) {
        verifyRelation(XmlImportIdentifier::isAbsentId($absent), 'Optional empty ID not recognised');
    }
    foreach ([false, [], -1, 'bad', '1'] as $present) {
        verifyRelation(!XmlImportIdentifier::isAbsentId($present), 'Nonempty or malformed ID treated as absent');
    }

    $match = ['match' => [(object) ['id' => '007', 'round_id' => '8', 'projectteam1_id' => '9', 'projectteam2_id' => '10']]];
    $teams = [9 => 209, 10 => 210];
    $db = new RelationDatabase();
    $result = (new XmlProjectMatchImportService($db))->import($match, [8 => 108], $teams, [], [], '1');
    verifyRelation($result['maps']['_convertMatchID'] === [7 => 101], 'Match ID mapping failed');
    $row = $db->writes[0][1];
    verifyRelation($row->round_id === 108 && $row->projectteam1_id === 209 && $row->projectteam2_id === 210, 'Match relations changed');

    foreach ([0, '101bad', [], true, str_repeat('9', 40)] as $invalid) {
        $db = new RelationDatabase();
        $db->nextId = $invalid;
        try {
            (new XmlProjectMatchImportService($db))->import($match, [8 => 108], $teams, [], [], '1');
            throw new LogicException('Expected invalid inserted match ID failure');
        } catch (RuntimeException $exception) {
            verifyRelation($exception->getCode() === 500, 'Wrong inserted ID error status');
        }
    }

    $db = new RelationDatabase();
    (new XmlProjectMatchImportService($db))->import($match, [8 => '108bad'], $teams, [], [], '1');
    verifyRelation($db->writes === [] && $db->schemaReads === [], 'Malformed round mapping reached match schema lookup or insert');

    // Reject malformed nonempty IDs but retain explicit unscheduled team placeholders.
    foreach (['round_id', 'projectteam1_id', 'projectteam2_id', 'matchpart1', 'matchpart2'] as $field) {
        foreach (['8bad', [], true, -1] as $invalid) {
            $db = new RelationDatabase();
            $source = clone $match['match'][0];
            $source->{$field} = $invalid;
            (new XmlProjectMatchImportService($db))->import(['match' => [$source]], [8 => 108], $teams, [], [], '1');
            verifyRelation($db->writes === [] && $db->schemaReads === [], 'Malformed match reference reached SQL');
        }
    }

    foreach ([
        [null, '0000-00-00 00:00:00'], ['0000-00-00', '0000-00-00 00:00:00'],
        ['2028-02-29', '2028-02-29 00:00:00'], ['2026-12-03 15:30', '2026-12-03 15:30:00'],
        ['2026-12-03T15:30:45', '2026-12-03 15:30:45'],
        ['2026-02-29', null], ['2026-12-03 24:00', null], ['tomorrow', null], [[], null], [true, null],
    ] as [$date, $expected]) {
        $db = new RelationDatabase();
        $source = clone $match['match'][0];
        $source->match_date = $date;
        $source->projectteam2_id = 0;
        (new XmlProjectMatchImportService($db))->import(['match' => [$source]], [8 => 108], $teams, [], [], '1');
        verifyRelation(count($db->writes) === (int) ($expected !== null), 'Invalid date accepted or valid date skipped');
        if ($expected !== null) {
            $row = $db->writes[0][1];
            verifyRelation($row->match_date === $expected && $row->projectteam2_id === 0
                && $row->match_timestamp === (str_starts_with($expected, '0000') ? 0 : strtotime($expected)), 'Match date or placeholder changed');
        } else {
            verifyRelation($db->schemaReads === [], 'Invalid date triggered schema lookup');
        }
    }

    $db = new RelationDatabase();
    $db->schemaColumns += array_fill_keys(['old_match_id', 'new_match_id', 'next_match_id', 'checked_out', 'modified_by', 'content_id', 'team1_result', 'team2_result'], 'int');
    $db->insertIds = [101, 102];
    $first = clone $match['match'][0];
    $first->next_match_id = 8;
    $first->new_match_id = 999;
    $first->checked_out = 77;
    $first->modified_by = 78;
    $first->content_id = 79;
    $first->matchpart1_result = '2';
    $first->matchpart2_result = ['nested'];
    $second = clone $first;
    $second->id = 8;
    $second->old_match_id = 7;
    $second->next_match_id = 0;
    $result = (new XmlProjectMatchImportService($db))->import(['match' => [$first, $second]], [8 => 108], $teams, [], [], '1');
    verifyRelation($result['maps']['_convertMatchID'] === [7 => 101, 8 => 102] && count($db->updates) === 2, 'Match link mapping failed');
    verifyRelation($db->writes[0][1]->next_match_id === 0 && $db->writes[0][1]->new_match_id === 0
        && $db->updates[0][1]->next_match_id === 102 && $db->updates[1][1]->old_match_id === 101
        && !property_exists($db->updates[0][1], 'new_match_id'), 'Foreign match IDs escaped two-pass mapping');
    verifyRelation($db->writes[0][1]->team1_result === '2' && !property_exists($db->writes[0][1], 'team2_result')
        && !property_exists($db->writes[0][1], 'checked_out') && !property_exists($db->writes[0][1], 'modified_by')
        && !property_exists($db->writes[0][1], 'content_id'), 'Match local metadata or nested results reached SQL');

    // Winner/loser are project-team IDs, never source database IDs or score flags.
    foreach ([
        [9, 10, 209, 210], ['0010', '009', 210, 209],
        [11, 10, 0, 210], ['9bad', 9, 0, 209], [9, 9, 0, 0],
        [[], true, 0, 0], [0, null, 0, 0],
    ] as [$won, $lost, $expectedWon, $expectedLost]) {
        $db = new RelationDatabase();
        $db->schemaColumns += array_fill_keys(['team_won', 'team_lost', 'team1_result', 'team2_result'], 'int');
        $source = clone $match['match'][0];
        $source->team_won = $won;
        $source->team_lost = $lost;
        $source->team1_result = 1;
        $source->team2_result = 3;
        (new XmlProjectMatchImportService($db))->import(['match' => [$source]], [8 => 108], $teams + [11 => 211], [], [], '1');
        $row = $db->writes[0][1];
        verifyRelation($row->team_won === $expectedWon && $row->team_lost === $expectedLost
            && $row->team1_result === 1 && $row->team2_result === 3, 'Outcome mapping changed scores or retained a foreign ID');
    }
    $db = new RelationDatabase();
    $db->schemaColumns += ['team_won' => 'int', 'team_lost' => 'int'];
    $source = clone $match['match'][0];
    $source->matchpart1 = 10;
    $source->matchpart2 = 9;
    $source->team_won = 10;
    $source->team_lost = 9;
    (new XmlProjectMatchImportService($db))->import(['match' => [$source]], [8 => 108], $teams, [], [], '1');
    verifyRelation($db->writes[0][1]->team_won === 210 && $db->writes[0][1]->team_lost === 209, 'Legacy participant precedence was lost');

    // Match, member and round schema reads are local to each import invocation.
    $matchRows = $match;
    $matchRows['match'][] = (object) ['id' => 8, 'round_id' => 8, 'projectteam1_id' => 9, 'projectteam2_id' => 10, 'note' => 'Second match'];
    $memberRows = [
        'teamplayer' => [
            (object) ['id' => 1, 'projectteam_id' => 9, 'person_id' => 3, 'note' => 'Player one'],
            (object) ['id' => 2, 'projectteam_id' => 9, 'person_id' => 4, 'note' => ['nested']],
        ],
        'teamstaff' => [
            (object) ['id' => 3, 'projectteam_id' => 9, 'person_id' => 3, 'note' => 'Staff one'],
            (object) ['id' => 4, 'projectteam_id' => 9, 'person_id' => 4, 'note' => 'Staff two'],
        ],
    ];
    $roundRows = ['round' => [
        (object) ['id' => 1, 'name' => 'Round one', 'note' => 'First round'],
        (object) ['id' => 2, 'name' => 'Round two', 'note' => 'Second round'],
    ]];
    $db = new RelationDatabase();
    $matchService = new XmlProjectMatchImportService($db);
    $memberService = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMemberImportService($db);
    $roundService = new XmlProjectScheduleImportService($db);
    $expectedReads = [
        '#__sportsmanagement_match',
        '#__sportsmanagement_team_player',
        '#__sportsmanagement_team_staff',
        '#__sportsmanagement_round',
    ];
    foreach ([true, false] as $hasNote) {
        $db->writes = [];
        $db->schemaReads = [];
        if (!$hasNote) {
            unset($db->schemaColumns['note']);
        }
        $db->insertIds = range(101, 108);
        $matchResult = $matchService->import($matchRows, [8 => 108], $teams, [], [], '1');
        $memberResult = $memberService->import($memberRows, $teams, [3 => 303, 4 => 304], [], '22');
        $roundResult = $roundService->import($roundRows, 10, [], '24');
        verifyRelation(count($db->writes) === 8 && $db->schemaReads === $expectedReads, 'Match/member/round schema lookups repeated or survived a new invocation');
        verifyRelation($matchResult['maps']['_convertMatchID'] === [7 => 101, 8 => 102], 'Cached match schema changed ID mapping');
        verifyRelation($memberResult['maps']['_convertTeamPlayerID'] === [1 => 103, 2 => 104]
            && $memberResult['maps']['_convertTeamStaffID'] === [3 => 105, 4 => 106], 'Cached member schema changed ID mapping');
        verifyRelation($roundResult['maps']['_convertRoundID'] === [1 => 107, 2 => 108], 'Cached round schema changed ID mapping');
        foreach ([1, 2, 4, 5, 6, 7] as $index) {
            verifyRelation(isset($db->writes[$index][1]->note) === $hasNote, 'Schema refresh did not preserve the current allowed columns');
        }
        verifyRelation(!isset($db->writes[3][1]->note), 'Nested member value reached SQL');
    }
    $db->schemaReads = [];
    $db->writes = [];
    $matchService->import([], [], [], [], [], '1');
    $memberService->import($memberRows, [], [], [], '22');
    $roundService->import([], 10, [], '24');
    verifyRelation($db->schemaReads === [] && $db->writes === [], 'Empty or unresolved collections reached schema lookup');

    $details = $match + [
        'teamplayer' => [(object) ['id' => 2, 'projectteam_id' => 9], (object) ['id' => 3, 'projectteam_id' => 9]],
        'teamstaff' => [(object) ['id' => 5, 'projectteam_id' => 9]],
        'matchplayer' => [(object) ['match_id' => '007', 'teamplayer_id' => '2', 'in_for' => '3', 'project_position_id' => '4', 'note' => ['nested']]],
        'matchstaff' => [(object) ['match_id' => 7, 'team_staff_id' => 5]],
        'matchreferee' => [(object) ['match_id' => 7, 'project_referee_id' => 6]],
        'matchevent' => [(object) ['match_id' => 7, 'projectteam_id' => 9, 'event_type_id' => 8, 'teamplayer_id' => '000']],
    ];
    $db = new RelationDatabase();
    (new XmlProjectMatchDetailImportService($db))->import($details, [7 => 101], [2 => 202, 3 => 203], [5 => 205], [6 => 206], [4 => 204], $teams, [8 => 208], '29');
    verifyRelation(count($db->writes) === 4, 'Expected all four match detail stages');
    $row = $db->writes[0][1];
    verifyRelation($row->match_id === 101 && $row->teamplayer_id === 202 && $row->in_for === 203 && $row->project_position_id === 204 && !isset($row->note), 'Player mapping or nested value filter failed');
    verifyRelation($db->writes[1][1]->team_staff_id === 205 && $db->writes[2][1]->project_referee_id === 206, 'Staff or referee mapping failed');
    verifyRelation($db->writes[3][1]->teamplayer_id === 0 && $db->writes[3][1]->event_type_id === 208, 'Optional event player mapping failed');

    // Each detail stage reads its installed columns once, even across multiple matches.
    $repeatedDetails = $details;
    $secondMatch = clone $match['match'][0];
    $secondMatch->id = 8;
    $repeatedDetails['match'][] = $secondMatch;
    foreach (['matchplayer', 'matchstaff', 'matchreferee', 'matchevent'] as $collection) {
        $second = clone $details[$collection][0];
        $second->id = 99;
        $second->match_id = 8;
        $second->note = 'Supported scalar note';
        $second->uninstalled_field = 'Must not be copied';
        $second->checked_out = 99;
        $second->modified_by = 98;
        $second->published = 0;
        $repeatedDetails[$collection][] = $second;
    }
    $db = new RelationDatabase();
    $service = new XmlProjectMatchDetailImportService($db);
    $db->schemaColumns += array_fill_keys(['checked_out', 'modified_by', 'published'], 'int');
    $service->import($repeatedDetails, [7 => 101, 8 => 102], [2 => 202, 3 => 203], [5 => 205], [6 => 206], [4 => 204], $teams, [8 => 208], '29');
    $expectedSchemaReads = [
        '#__sportsmanagement_match_player',
        '#__sportsmanagement_match_staff',
        '#__sportsmanagement_match_referee',
        '#__sportsmanagement_match_event',
    ];
    verifyRelation(count($db->writes) === 8 && $db->schemaReads === $expectedSchemaReads, 'Detail schema metadata was not reused per table');
    foreach ([1, 3, 5, 7] as $index) {
        $row = $db->writes[$index][1];
        verifyRelation($row->match_id === 102 && $row->note === 'Supported scalar note' && !isset($row->id) && !isset($row->uninstalled_field) && !isset($row->checked_out) && !isset($row->modified_by) && $row->published === 0, 'Detail column filtering changed during reuse');
    }

    // Reusing a service for a new import must not retain an outdated schema.
    $db->schemaReads = [];
    $db->writes = [];
    unset($db->schemaColumns['note']);
    $service->import($repeatedDetails, [7 => 101, 8 => 102], [2 => 202, 3 => 203], [5 => 205], [6 => 206], [4 => 204], $teams, [8 => 208], '29');
    verifyRelation(count($db->writes) === 8 && $db->schemaReads === $expectedSchemaReads, 'Detail schema metadata survived a new invocation');
    foreach ($db->writes as $write) {
        verifyRelation(!isset($write[1]->note), 'Removed column was copied by a stale schema cache');
    }

    foreach (['2bad', [], true, -2, str_repeat('9', 40)] as $invalid) {
        $db = new RelationDatabase();
        $bad = ['matchplayer' => [(object) ['match_id' => 7, 'teamplayer_id' => $invalid]], 'matchevent' => [(object) ['match_id' => 7, 'projectteam_id' => 9, 'event_type_id' => 8, 'teamplayer_id' => $invalid]]];
        (new XmlProjectMatchDetailImportService($db))->import($bad, [7 => 101], [2 => 202, 1 => 201], [], [], [], $teams, [8 => 208], '29');
        verifyRelation($db->writes === [] && $db->schemaReads === [], 'Malformed player reference reached schema lookup or insert');
    }

    $statistics = $match + [
        'teamplayer' => [(object) ['id' => '002', 'projectteam_id' => 9, 'person_id' => 3]],
        'matchstatistic' => [(object) ['match_id' => 7, 'projectteam_id' => 9, 'teamplayer_id' => 2, 'statistic_id' => 8, 'value' => 4]],
    ];
    $db = new RelationDatabase();
    $db->results = ['301', '00401'];
    (new XmlProjectMatchStatisticImportService($db))->import($statistics, 5, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
    verifyRelation(count($db->writes) === 1 && $db->writes[0][1]->teamplayer_id === 401, 'Statistic did not use final seasonal member ID');
    verifyRelation($db->queries[1][':teamId'] === 301 && $db->queries[1][':personId'] === 303, 'Seasonal member query mapping failed');
    verifyRelation($db->queryOrders[1] === ['id ASC'] && $db->queries[1][':personType'] === 1, 'Statistic role restriction differs from finalizer');

    $db = new RelationDatabase();
    $db->results = ['301bad', '401'];
    (new XmlProjectMatchStatisticImportService($db))->import($statistics, 5, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
    verifyRelation($db->writes === [] && count($db->queries) === 1, 'Invalid SQL result reached statistic insert');

    // Numeric statistics accept finite signed/decimal values only, and retain publication.
    foreach ([0, '-2.5', '1e2', 4.25, null, [], true, INF, NAN, '1e999', '4bad', ''] as $value) {
        $db = new RelationDatabase();
        $db->results = [301, 401];
        $graph = $statistics;
        $graph['matchstatistic'] = [(object) ['match_id' => 7, 'projectteam_id' => 9, 'teamplayer_id' => 2, 'statistic_id' => 8, 'value' => $value, 'published' => 0]];
        $result = (new XmlProjectMatchStatisticImportService($db))->import($graph, 5, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
        $valid = $value === null || (is_numeric($value) && is_finite((float) $value));
        verifyRelation(count($db->writes) === (int) $valid && count($db->queries) === ($valid ? 2 : 0), 'Invalid numeric statistic reached SQL');
        if ($valid) {
            verifyRelation($db->writes[0][1]->value === ($value ?? 0) && $db->writes[0][1]->published === 0, 'Statistic value or publication state was lost');
        } else {
            verifyRelation(str_contains(implode('', $result['messages']), 'Skipping'), 'Invalid statistic was not reported');
        }
    }

    // Reject invalid teams before querying or writing imported match details.
    foreach ([['projectteam1_id' => 9, 'projectteam2_id' => 10], ['matchpart1' => '009', 'matchpart2' => 10]] as $participants) {
        $graph = [
            'match' => [(object) (['id' => 7] + $participants)],
            'teamplayer' => [
                (object) ['id' => 2, 'projectteam_id' => 9, 'person_id' => 3],
                (object) ['id' => 3, 'projectteam_id' => 10],
                (object) ['id' => 4, 'projectteam_id' => 11],
            ],
            'teamstaff' => [(object) ['id' => 5, 'projectteam_id' => 11, 'person_id' => 3]],
        ];
        $map = [9 => 209, 10 => 210, 11 => 211];
        foreach ([
            ['matchplayer', ['teamplayer_id' => 2, 'in_for' => 3], false],
            ['matchplayer', ['teamplayer_id' => 4], false],
            ['matchplayer', ['teamplayer_id' => 2, 'in_for' => 0], true],
            ['matchstaff', ['team_staff_id' => 5], false],
            ['matchevent', ['projectteam_id' => 9, 'teamplayer_id' => 2, 'teamplayer_id2' => 3, 'event_type_id' => 8], true],
            ['matchevent', ['projectteam_id' => 11, 'event_type_id' => 8], false],
            ['matchevent', ['projectteam_id' => 9, 'teamplayer_id' => 4, 'event_type_id' => 8], false],
        ] as [$collection, $fields, $valid]) {
            $db = new RelationDatabase();
            $report = (new XmlProjectMatchDetailImportService($db))->import(
                $graph + [$collection => [(object) (['id' => 77, 'match_id' => 7] + $fields)]],
                [7 => 101], [2 => 202, 3 => 203, 4 => 204], [5 => 205], [], [], $map, [8 => 208], '29'
            );
            verifyRelation(count($db->writes) === (int) $valid && $db->queries === [], 'Incorrect match detail team validation');
            verifyRelation(str_contains(implode('', $report['messages']), $valid ? 'Created new' : 'Skipping'), 'Missing match detail import report');
        }
        foreach ([
            ['matchstatistic', ['projectteam_id' => 10, 'teamplayer_id' => 2]],
            ['matchstatistic', ['projectteam_id' => 11, 'teamplayer_id' => 4]],
            ['matchstaffstatistic', ['projectteam_id' => 9, 'team_staff_id' => 5]],
        ] as [$collection, $fields]) {
            $db = new RelationDatabase();
            $db->results = [301, 401];
            $report = (new XmlProjectMatchStatisticImportService($db))->import(
                $graph + [$collection => [(object) (['id' => 78, 'match_id' => 7, 'statistic_id' => 8] + $fields)]],
                5, [7 => 101], $map, [3 => 303], [8 => 208], '32'
            );
            verifyRelation($db->writes === [] && $db->queries === [], 'Invalid statistic team reached SQL');
            verifyRelation(str_contains(implode('', $report['messages']), 'Skipping'), 'Missing statistic rejection report');
        }
    }

    // Ambiguous source IDs must never be resolved through a last-record-wins map.
    $sourceGraph = [
        'match' => [(object) ['id' => 7, 'projectteam1_id' => 9, 'projectteam2_id' => 10]],
        'teamplayer' => [(object) ['id' => 2, 'projectteam_id' => 9, 'person_id' => 3]],
        'teamstaff' => [(object) ['id' => 5, 'projectteam_id' => 9, 'person_id' => 3]],
    ];
    $validatorClass = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportMatchTeamValidator::class;
    foreach ([
        ['match', (object) ['id' => '007', 'projectteam1_id' => 9, 'projectteam2_id' => 10], 'teamplayer', 'teamplayer_id', 2],
        ['teamplayer', (object) ['id' => '002', 'projectteam_id' => 9], 'teamplayer', 'teamplayer_id', 2],
        ['teamstaff', (object) ['id' => '005', 'projectteam_id' => 10], 'teamstaff', 'team_staff_id', 5],
    ] as [$duplicateCollection, $duplicate, $memberCollection, $field, $memberId]) {
        $graph = $sourceGraph;
        $graph[$duplicateCollection][] = $duplicate;
        $graph[$duplicateCollection][] = clone $duplicate;
        $validator = new $validatorClass($graph);
        $source = (object) ['match_id' => '007', 'projectteam_id' => 9, $field => $memberId];
        verifyRelation(!$validator->accepts($source, $memberCollection, [$field], true), 'Duplicate source identifier became valid again');
        $db = new RelationDatabase();
        $collection = $memberCollection === 'teamstaff' ? 'matchstaffstatistic' : 'matchstatistic';
        $source->statistic_id = 8;
        $graph[$collection] = [$source];
        (new XmlProjectMatchStatisticImportService($db))->import($graph, 5, [7 => 101], [9 => 209, 10 => 210], [3 => 303], [8 => 208], '32');
        verifyRelation($db->queries === [] && $db->writes === [], 'Ambiguous source identifier reached statistic SQL');
    }

    $validator = new $validatorClass($sourceGraph);
    foreach ([null, '', 0, '000'] as $absent) {
        verifyRelation($validator->accepts((object) ['match_id' => 7, 'projectteam_id' => 9, 'teamplayer_id' => $absent], 'teamplayer', ['teamplayer_id'], false), 'Optional absent event member rejected');
    }
    foreach ([99, true, false, [], '2bad', -1] as $invalid) {
        verifyRelation(!$validator->accepts((object) ['match_id' => 7, 'projectteam_id' => 9, 'teamplayer_id' => $invalid], 'teamplayer', ['teamplayer_id'], false), 'Invalid optional member accepted');
    }
    foreach ([0, 99, '7bad', true, null] as $invalidMatch) {
        verifyRelation(!$validator->accepts((object) ['match_id' => $invalidMatch, 'teamplayer_id' => 2], 'teamplayer', ['teamplayer_id'], true), 'Missing or invalid match accepted');
    }
    $db = new RelationDatabase();
    $graph = $sourceGraph;
    $graph['teamplayer'][] = (object) ['id' => '002', 'projectteam_id' => 9];
    $graph['matchplayer'] = [(object) ['id' => 77, 'match_id' => 7, 'teamplayer_id' => 2]];
    $report = (new XmlProjectMatchDetailImportService($db))->import($graph, [7 => 101], [2 => 202], [], [], [], [9 => 209], [], '26');
    verifyRelation($db->writes === [] && str_contains(implode('', $report['messages']), 'Skipping'), 'Duplicate player reached lineup insert');

    // Optional positions must be absent or resolve to a valid imported ID.
    $positionGraph = [
        'match' => [(object) ['id' => 7, 'projectteam1_id' => 9, 'projectteam2_id' => 10]],
        'teamplayer' => [(object) ['id' => 2, 'projectteam_id' => 9, 'person_id' => 3]],
        'teamstaff' => [(object) ['id' => 5, 'projectteam_id' => 9, 'person_id' => 3]],
    ];
    $positionCases = [
        [4, [4 => 204], 204], ['004', [4 => '0204'], 204],
        [null, [], 0], ['', [], 0], [0, [], 0], ['000', [], 0],
        [4, [], null], [4, [4 => '204bad'], null], [4, [4 => 0], null],
        ['4bad', [4 => 204], null], [true, [1 => 204], null], [[], [], null],
    ];
    foreach ($positionCases as [$rawPosition, $positionMap, $expected]) {
        foreach ([
            ['matchplayer', ['teamplayer_id' => 2]],
            ['matchstaff', ['team_staff_id' => 5]],
            ['matchreferee', ['project_referee_id' => 6]],
        ] as [$collection, $fields]) {
            $db = new RelationDatabase();
            $db->positionRoles = [204 => ['matchplayer' => 1, 'matchstaff' => 2, 'matchreferee' => 3][$collection]];
            $graph = $positionGraph + [$collection => [(object) (['id' => 88, 'match_id' => 7, 'project_position_id' => $rawPosition] + $fields)]];
            $report = (new XmlProjectMatchDetailImportService($db))->import(
                $graph, [7 => 101], [2 => 202], [5 => 205], [6 => 206], $positionMap, [9 => 209, 10 => 210], [], '29'
            );
            verifyRelation(count($db->writes) === (int) ($expected !== null), 'Invalid match position write: ' . $collection);
            if ($expected !== null) {
                verifyRelation($db->writes[0][1]->project_position_id === $expected, 'Incorrect match position mapping');
            } else {
                verifyRelation(str_contains(implode('', $report['messages']), 'Skipping'), 'Missing invalid match position report');
            }
        }
        foreach (['teamplayer', 'teamstaff'] as $collection) {
            $db = new RelationDatabase();
            $db->positionRoles = [204 => $collection === 'teamplayer' ? 1 : 2];
            $graph = [$collection => [(object) ['id' => 88, 'projectteam_id' => 9, 'person_id' => 3, 'project_position_id' => $rawPosition]]];
            $report = (new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMemberImportService($db))->import(
                $graph, [9 => 209], [3 => 303], $positionMap, '22'
            );
            verifyRelation(count($db->writes) === (int) ($expected !== null), 'Invalid member position write: ' . $collection);
            if ($expected !== null) {
                verifyRelation($db->writes[0][1]->project_position_id === $expected, 'Incorrect member position mapping');
            } else {
                verifyRelation(str_contains(implode('', $report['messages']), 'Skipping'), 'Missing invalid member position report');
            }
        }
    }

    // Referee positions are optional, but populated references must resolve.
    foreach ($positionCases as [$rawPosition, $positionMap, $expected]) {
        $db = new RelationDatabase();
        $db->positionRoles = [204 => 3];
        $service = new XmlProjectStructureImportService($db);
        $method = new ReflectionMethod($service, 'importProjectReferees');
        $result = $method->invoke($service, [
            'projectreferee' => [(object) ['id' => 6, 'person_id' => 3, 'project_position_id' => $rawPosition]],
        ], 10, [3 => 303], $positionMap);
        verifyRelation(count($db->writes) === (int) ($expected !== null), 'Invalid project referee position write');
        if ($expected !== null) {
            verifyRelation($db->writes[0][1]->project_position_id === $expected && $result['map'] === [6 => 101], 'Project referee mapping failed');
        } else {
            verifyRelation($result['map'] === [] && str_contains($result['message'], 'Skipping'), 'Missing invalid referee position report');
        }
    }

    $db = new RelationDatabase();
    $db->schemaColumns += array_fill_keys(['published', 'ordering', 'picture_blob', 'extendeduser', 'checked_out'], 'text');
    $service = new XmlProjectStructureImportService($db);
    $refereeImport = new ReflectionMethod($service, 'importProjectReferees');
    $refereeImport->invoke($service, ['projectreferee' => [(object) [
        'id' => 6, 'person_id' => 3, 'published' => 0, 'ordering' => 9, 'picture_blob' => 'binary', 'extendeduser' => 'local', 'checked_out' => 12,
    ]]], 10, [3 => 303], []);
    $row = $db->writes[0][1];
    verifyRelation($row->published === 0 && $row->ordering === 9 && !property_exists($row, 'picture_blob')
        && !property_exists($row, 'extendeduser') && !property_exists($row, 'checked_out'), 'Referee state or local metadata filtering changed');

    // Validate the installed role independently of the source XML position.
    foreach ([1, 2, 3, 0, null, '2bad'] as $installedRole) {
        $db = new RelationDatabase();
        $db->positionRoles = [204 => $installedRole];
        $validator = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportPositionRoleValidator($db);
        foreach ([1, 2, 3] as $expectedRole) {
            verifyRelation($validator->accepts('004', 204, $expectedRole) === ($installedRole === $expectedRole), 'Installed position role was not enforced');
        }
        verifyRelation(count($db->queries) === 1 && $db->queries[0] === [':rolePositionId' => 204], 'Position role cache did not reuse its lookup');
        verifyRelation($validator->accepts(null, 0, 3) && !$validator->accepts('4bad', 204, 2) && !$validator->accepts(4, 0, 2) && count($db->queries) === 1, 'Absent or invalid position performed SQL lookup');
    }

    $db = new RelationDatabase();
    $db->positionRoles = [204 => 2];
    $graph = $positionGraph + ['matchplayer' => [(object) ['id' => 88, 'match_id' => 7, 'teamplayer_id' => 2, 'project_position_id' => 4]]];
    $report = (new XmlProjectMatchDetailImportService($db))->import($graph, [7 => 101], [2 => 202], [5 => 205], [6 => 206], [4 => 204], [9 => 209, 10 => 210], [], '29');
    verifyRelation($db->writes === [] && str_contains(implode('', $report['messages']), 'Skipping'), 'Wrong installed player position role reached match insert');

    // Repeated statistics share lookups, but different roles remain isolated.
    $cachedStatistics = $statistics;
    $cachedStatistics['matchstatistic'][] = clone $cachedStatistics['matchstatistic'][0];
    $cachedStatistics['teamstaff'] = [(object) ['id' => 5, 'projectteam_id' => 9, 'person_id' => 3]];
    $cachedStatistics['matchstaffstatistic'] = [(object) ['match_id' => 7, 'projectteam_id' => 9, 'team_staff_id' => 5, 'statistic_id' => 8, 'value' => 2]];
    $db = new RelationDatabase();
    $db->results = [301, 501, 401];
    $service = new XmlProjectMatchStatisticImportService($db);
    $service->import($cachedStatistics, 5, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
    verifyRelation(count($db->queries) === 3 && count($db->writes) === 3, 'Statistic lookup cache failed');
    verifyRelation($db->writes[0][1]->team_staff_id === 501 && $db->writes[1][1]->teamplayer_id === 401 && $db->writes[2][1]->teamplayer_id === 401, 'Statistic cache mixed membership roles');
    $db->results = [302, 402];
    $db->writes = [];
    $db->queries = [];
    $service->import($statistics, 6, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
    verifyRelation(count($db->queries) === 2 && $db->writes[0][1]->teamplayer_id === 402, 'Cache leaked across imports');
    $repeated = $statistics;
    $repeated['matchstatistic'][] = clone $repeated['matchstatistic'][0];
    foreach ([[0], [301, 0]] as $results) {
        $db = new RelationDatabase();
        $db->results = $results;
        (new XmlProjectMatchStatisticImportService($db))->import($repeated, 5, [7 => 101], $teams, [3 => 303], [8 => 208], '32');
        verifyRelation($db->writes === [] && count($db->queries) === count($results), 'Missing lookup result was not cached');
    }

    // Aliased project positions share the local ID and preserve new publication state.
    $db = new RelationDatabase();
    $service = new XmlProjectStructureImportService($db);
    $positionImport = new ReflectionMethod($service, 'importProjectPositions');
    $positionRows = ['projectposition' => [
        (object) ['id' => 1, 'position_id' => 4, 'published' => 0],
        (object) ['id' => 2, 'position_id' => 5],
    ]];
    $result = $positionImport->invoke($service, $positionRows, 10, [4 => 204, 5 => 204]);
    verifyRelation($result['map'] === [1 => 101, 2 => 101] && count($db->queries) === 1
        && count($db->writes) === 1 && $db->writes[0][1]->published === 0, 'Project position alias or publication state was lost');
    $db->queries = [];
    $db->writes = [];
    $db->results = [102];
    $result = $positionImport->invoke($service, $positionRows, 10, [4 => 204, 5 => 204]);
    verifyRelation($result['map'] === [1 => 102, 2 => 102] && count($db->queries) === 1
        && $db->writes === [], 'Project position cache survived import or existing row was changed');

    // Native team data and legacy aliases remain distinct; foreign audit fields are omitted.
    $db = new RelationDatabase();
    $service = new XmlProjectStructureImportService($db);
    $db->schemaColumns += array_fill_keys(['info', 'reason', 'notes', 'picture', 'trikot_home', 'trikot_away', 'penalty_points', 'finaltablerank', 'champion', 'published', 'checked_out', 'modified_by', 'extended'], 'text');
    $db->results = [401, 402, 403];
    $db->insertIds = [101, 102, 103];
    $teamRows = ['projectteam' => [
        (object) ['id' => 1, 'team_id' => 6, 'season_team_id' => 8, 'info' => 'Information', 'reason' => 'Reason', 'notes' => 'Notes', 'description' => 'Legacy', 'picture' => 'images/com_joomleague/team.png', 'trikot_home' => 'images/com_joomleague/home.png', 'penalty_points' => 3, 'finaltablerank' => 2, 'champion' => 1, 'published' => 0, 'checked_out' => 91, 'modified_by' => 92, 'extended' => ['nested']],
        (object) ['id' => 2, 'team_id' => 7, 'info' => 'Legacy reason', 'description' => 'Legacy notes'],
        (object) ['id' => 3, 'team_id' => 8, 'season_team_id' => 9, 'info' => 'Native only'],
    ]];
    $teamImport = new ReflectionMethod($service, 'importProjectTeams');
    $result = $teamImport->invoke($service, $teamRows, 10, 5, 1, 'NEW', [6 => 306, 7 => 307, 8 => 308], [], []);
    $native = $db->writes[0][1];
    $legacy = $db->writes[1][1];
    verifyRelation($result['map'] === [1 => 101, 2 => 102, 3 => 103] && $native->team_id === 401, 'Project team ID mapping changed');
    verifyRelation($native->info === 'Information' && $native->reason === 'Reason' && $native->notes === 'Notes'
        && $native->penalty_points === 3 && $native->finaltablerank === 2 && $native->champion === 1 && $native->published === 0, 'Native team settings lost');
    verifyRelation($native->picture === 'images/com_sportsmanagement/team.png' && $native->trikot_home === 'images/com_sportsmanagement/home.png'
        && !property_exists($native, 'checked_out') && !property_exists($native, 'modified_by') && !property_exists($native, 'extended'), 'Project team media or local metadata filtering changed');
    verifyRelation($legacy->reason === 'Legacy reason' && $legacy->notes === 'Legacy notes'
        && !property_exists($db->writes[2][1], 'reason'), 'Legacy aliases overwrote native team information');

    // Structure stages share schema metadata only within a single invocation.
    $structureRows = [
        'division' => [(object) ['id' => 1, 'name' => 'A', 'note' => 'one'], (object) ['id' => 2, 'name' => 'B', 'parent_id' => 1, 'note' => 'two']],
        'person' => [(object) ['id' => 3]],
        'projectreferee' => [(object) ['id' => 4, 'person_id' => 3, 'note' => 'one'], (object) ['id' => 5, 'person_id' => 3, 'note' => 'two']],
        'team' => [(object) ['id' => 6], (object) ['id' => 7]],
        'projectteam' => [(object) ['id' => 8, 'team_id' => 6, 'division_id' => 1, 'note' => 'one'], (object) ['id' => 9, 'team_id' => 7, 'division_id' => 2, 'note' => 'two']],
    ];
    $structurePost = ['dbPersonID_0' => 303, 'dbTeamID_0' => 306, 'dbTeamID_1' => 307];
    $db = new RelationDatabase();
    $structureService = new XmlProjectStructureImportService($db);
    foreach ([true, false] as $hasNote) {
        $db->writes = [];
        $db->updates = [];
        $db->schemaReads = [];
        $db->insertIds = range(101, 106);
        $db->results = [401, 402];
        if (!$hasNote) {
            unset($db->schemaColumns['note']);
        }
        $result = $structureService->import($structurePost, $structureRows, 10, 5, 1, 'NEW', '19');
        verifyRelation(count($db->writes) === 6 && $db->schemaReads === [
            '#__sportsmanagement_division', '#__sportsmanagement_project_referee', '#__sportsmanagement_project_team',
        ], 'Structure schema lookups repeated or survived a new invocation');
        verifyRelation($result['maps']['_convertDivisionID'] === [1 => 101, 2 => 102]
            && $result['maps']['_convertProjectRefereeID'] === [4 => 103, 5 => 104]
            && $result['maps']['_convertProjectTeamID'] === [8 => 105, 9 => 106], 'Structure ID maps changed');
        verifyRelation(count($db->updates) === 1 && $db->updates[0][1]->parent_id === 101
            && $db->writes[4][1]->team_id === 401 && $db->writes[5][1]->division_id === 102, 'Structure relationships changed');
        foreach ($db->writes as $write) {
            verifyRelation(isset($write[1]->note) === $hasNote, 'Structure schema refresh failed');
        }
    }
    $db->writes = [];
    $db->schemaReads = [];
    $structureService->import([], [], 10, 5, 1, 'NEW', '19');
    verifyRelation($db->writes === [] && $db->schemaReads === [], 'Empty structure triggered schema lookup');

    $structure = ['division' => [
        (object) ['id' => '007', 'name' => 'Nord', 'parent_id' => 0],
        (object) ['id' => '008', 'name' => 'Nord A', 'parent_id' => '007'],
    ]];
    $db = new RelationDatabase();
    $db->insertIds = ['00101', '00102'];
    $result = (new XmlProjectStructureImportService($db))->import([], $structure, 10, 5, 1, '1', '16');
    verifyRelation($result['maps']['_convertDivisionID'] === [7 => 101, 8 => 102], 'Division mapping failed');
    verifyRelation(count($db->updates) === 1 && $db->updates[0][1]->id === 102 && $db->updates[0][1]->parent_id === 101, 'Division parent mapping failed');
    $db = new RelationDatabase();
    $db->insertIds = [101, '102bad'];
    try {
        (new XmlProjectStructureImportService($db))->import([], $structure, 10, 5, 1, '1', '16');
        throw new LogicException('Expected invalid division insert ID failure');
    } catch (RuntimeException $exception) {
        verifyRelation($exception->getCode() === 500 && $db->updates === [], 'Invalid division ID did not abort before hierarchy updates');
    }

    $schedule = [
        'teamtraining' => [(object) ['id' => 1, 'project_team_id' => '009', 'dayofweek' => 2]],
        'round' => [(object) ['id' => '007', 'name' => 'Spieltag 1', 'matchcode' => 3]],
    ];
    $db = new RelationDatabase();
    $db->results = ['00301', null];
    $result = (new XmlProjectScheduleImportService($db))->import($schedule, 10, [9 => 209], '24');
    verifyRelation(count($db->writes) === 2 && $db->writes[0][1]->team_id === 301 && $db->writes[0][1]->project_team_id === 209, 'Training team mapping failed');
    verifyRelation($result['maps']['_convertRoundID'] === [7 => 101] && $db->writes[1][1]->roundcode === 3, 'Round mapping failed');
    // Repeated training sessions reuse only the project-scoped master-team lookup.
    $trainingRows = ['teamtraining' => [
        (object) ['id' => 1, 'project_team_id' => 9, 'dayofweek' => 2, 'ordering' => 8, 'published' => 0],
        (object) ['id' => 2, 'project_team_id' => 19, 'dayofweek' => 4, 'ordering' => 9],
        (object) ['id' => 3, 'project_team_id' => 29, 'dayofweek' => 5],
    ]];
    $db = new RelationDatabase();
    $service = new XmlProjectScheduleImportService($db);
    $db->results = [301, null, null, null];
    $service->import($trainingRows, 10, [9 => 209, 19 => 209, 29 => 229], '23');
    verifyRelation(count($db->queries) === 4 && count($db->writes) === 2, 'Training master-team lookup was not reused');
    verifyRelation($db->queries[0] === [':projectTeamId' => 209, ':projectId' => 10]
        && $db->queries[3] === [':projectTeamId' => 229, ':projectId' => 10], 'Training master-team query lost project scope');
    verifyRelation($db->writes[0][1]->ordering === 8 && $db->writes[0][1]->published === 0
        && $db->writes[1][1]->ordering === 9 && $db->writes[1][1]->published === 1, 'Training portable settings were lost');
    $db->queries = [];
    $db->writes = [];
    $db->results = [302, null, 88, null];
    $service->import($trainingRows, 10, [9 => 209, 19 => 209, 29 => 229], '23');
    verifyRelation(count($db->queries) === 4 && count($db->writes) === 1
        && $db->writes[0][1]->team_id === 302, 'Training lookup cache survived import or duplicate checks were skipped');

    $db = new RelationDatabase();
    $db->results = ['301bad'];
    (new XmlProjectScheduleImportService($db))->import($schedule, 10, [9 => 209], '23');
    verifyRelation($db->writes === [] && count($db->queries) === 1, 'Malformed training team result reached insert');
    $db = new RelationDatabase();
    $db->nextId = 0;
    try {
        (new XmlProjectScheduleImportService($db))->import(['round' => $schedule['round']], 10, [], '24');
        throw new LogicException('Expected missing round ID failure');
    } catch (RuntimeException $exception) {
        verifyRelation($exception->getCode() === 500, 'Wrong round insert ID error status');
    }

    $links = ['positionstatistic' => [(object) ['id' => 1, 'position_id' => '002', 'statistic_id' => '003']]];
    $db = new RelationDatabase();
    (new XmlProjectPositionStatisticImportService($db))->import($links, [2 => 202], [3 => 303]);
    verifyRelation(count($db->writes) === 1 && $db->writes[0][1]->position_id === 202 && $db->writes[0][1]->statistic_id === 303, 'Position statistic mapping failed');
    verifyRelation($db->queries[0] === [':positionId' => 202, ':statisticId' => 303], 'Position statistic lookup differs from insert');
    $db = new RelationDatabase();
    $db->results = ['00401'];
    (new XmlProjectPositionStatisticImportService($db))->import($links, [2 => 202], [3 => 303]);
    verifyRelation($db->writes === [] && count($db->queries) === 1, 'Existing position statistic relation duplicated');
    $db = new RelationDatabase();
    (new XmlProjectPositionStatisticImportService($db))->import($links, [2 => '202bad'], [3 => 303]);
    verifyRelation($db->writes === [] && $db->queries === [], 'Malformed position mapping reached database');

    $tournament = [
        'treeto' => [(object) ['id' => '007', 'division_id' => '004', 'name' => 'Pokal', 'trophypic' => 'images/com_joomleague/cup.png', 'published' => '0', 'extended' => '{"mode":1}']],
        'treetonode' => [(object) ['id' => '008', 'treeto_id' => '007', 'team_id' => '009', 'roundcode' => '3']],
        'treetomatch' => [(object) ['id' => '010', 'node_id' => '008', 'match_id' => '011', 'published' => '0']],
    ];
    $db = new RelationDatabase();
    $db->insertIds = ['00101', '00102', '00103'];
    $result = (new XmlProjectTournamentImportService($db))->import($tournament, 10, [4 => 204], [9 => 209], [11 => 211], '35');
    verifyRelation($result['maps'] === ['_convertTreetoID' => [7 => 101], '_convertTreetonodeID' => [8 => 102], '_convertTreetomatchID' => [10 => 103]], 'Tournament hierarchy maps changed');
    verifyRelation($db->writes[0][1]->division_id === 204 && $db->writes[1][1]->treeto_id === 101 && $db->writes[1][1]->team_id === 209 && $db->writes[2][1]->node_id === 102 && $db->writes[2][1]->match_id === 211, 'Tournament relation mapping failed');

    verifyRelation($db->writes[0][1]->trophypic === 'images/com_sportsmanagement/cup.png', 'Tournament trophy path was not normalized');
    verifyRelation($db->writes[0][1]->published === 0 && $db->writes[0][1]->extended === '{"mode":1}'
        && $db->writes[1][1]->roundcode === 3 && $db->writes[2][1]->published === 0, 'Tournament portable settings were not restored');

    foreach ([0, '102bad', true, []] as $invalid) {
        $db = new RelationDatabase();
        $db->insertIds = [101, $invalid];
        try {
            (new XmlProjectTournamentImportService($db))->import($tournament, 10, [4 => 204], [9 => 209], [11 => 211], '35');
            throw new LogicException('Expected invalid tournament node ID failure');
        } catch (RuntimeException $exception) {
            verifyRelation($exception->getCode() === 500 && count($db->writes) === 2, 'Tournament import continued after invalid node ID');
        }
    }

    $db = new RelationDatabase();
    $db->insertIds = [101, 102];
    (new XmlProjectTournamentImportService($db))->import($tournament, 10, [4 => '204bad'], [9 => '209bad'], [11 => '211bad'], '35');
    verifyRelation(count($db->writes) === 2 && $db->writes[0][1]->division_id === 0 && $db->writes[1][1]->team_id === 0, 'Optional tournament or required match mapping changed');

    foreach (['0', '0042'] as $master) {
        $db = new RelationDatabase();
        $db->objects = [(object) ['id' => '007', 'master_template' => $master]];
        (new XmlProjectTemplateImportService($db))->import(['copyTemplate' => '007'], [], 10);
        verifyRelation(count($db->updates) === 1 && $db->updates[0][1]->id === 10 && $db->updates[0][1]->master_template === ($master === '0' ? 7 : 42), 'Master template resolution failed');
        verifyRelation($db->queries[0][':projectId'] === 7 && $db->writes === [], 'Master selection performed unexpected insert');
    }

    foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
        $db = new RelationDatabase();
        try {
            (new XmlProjectTemplateImportService($db))->import(['copyTemplate' => $invalid], [], 10);
            throw new LogicException('Expected invalid master template selection failure');
        } catch (RuntimeException $exception) {
            verifyRelation($exception->getCode() === 400 && $db->queries === [] && $db->updates === [], 'Invalid master selection reached database');
        }
    }

    foreach ([(object) ['id' => '7bad', 'master_template' => 0], (object) ['id' => 8, 'master_template' => 0], (object) ['id' => 7, 'master_template' => '42bad']] as $invalid) {
        $db = new RelationDatabase();
        $db->objects = [$invalid];
        try {
            (new XmlProjectTemplateImportService($db))->import(['copyTemplate' => 7], [], 10);
            throw new LogicException('Expected invalid master database reference failure');
        } catch (RuntimeException $exception) {
            verifyRelation($exception->getCode() === 500 && $db->updates === [], 'Invalid master database reference was stored');
        }
    }

    $db = new RelationDatabase();
    $templates = ['template' => [(object) ['template' => 'results', 'title' => 'Ergebnisse', 'params' => '{"show":1}', 'note' => ['nested']]]];
    (new XmlProjectTemplateImportService($db))->import(['copyTemplate' => '000'], $templates, 10);
    verifyRelation(count($db->writes) === 1 && $db->updates[0][1]->master_template === 0 && !isset($db->writes[0][1]->note), 'Local template import or nested field filtering failed');
    verifyRelation(json_decode($db->writes[0][1]->params, true) === ['show' => 1], 'JSON template configuration changed');

    // Template metadata is loaded only for new supported rows and refreshed per call.
    $templateRows = ['template' => [
        (object) ['template' => 'results', 'params' => '{"show":1}', 'note' => 'first', 'id' => 80, 'checked_out' => 9],
        (object) ['template' => 'ranking', 'params' => '{"show":2}', 'note' => 'second'],
        (object) ['template' => 'matches', 'params' => '{}'],
        (object) ['template' => 'table', 'params' => '{}'],
    ]];
    $db = new RelationDatabase();
    $service = new XmlProjectTemplateImportService($db);
    $db->schemaColumns['checked_out'] = 'int';
    foreach ([true, false] as $hasNote) {
        $db->schemaReads = [];
        $db->writes = [];
        $db->results = [null, null, 77];
        if (!$hasNote) {
            unset($db->schemaColumns['note'], $db->schemaColumns['checked_out']);
        }
        $service->import([], $templateRows, 10);
        verifyRelation(count($db->writes) === 2 && $db->schemaReads === ['#__sportsmanagement_template_config'], 'Template metadata was not reused or refreshed');
        foreach ($db->writes as [$table, $row]) {
            verifyRelation($row->project_id === 10 && !property_exists($row, 'id')
                && property_exists($row, 'note') === $hasNote
                && property_exists($row, 'checked_out') === $hasNote, 'Template schema or source metadata filtering changed');
            if ($hasNote) {
                verifyRelation($row->checked_out === 0, 'Imported template checkout was not reset');
            }
        }
        verifyRelation(json_decode($db->writes[1][1]->params, true) === ['show' => 2], 'Template parameter normalization changed');
    }
    $db->schemaReads = [];
    $db->writes = [];
    $db->results = [77, 78, 79];
    $service->import([], $templateRows, 10);
    verifyRelation($db->schemaReads === [] && $db->writes === [], 'Existing templates triggered schema lookup');

    // Duplicate and aliased source links must not cause repeated SQL lookups or writes.
    $statisticLinks = ['positionstatistic' => [
        (object) ['id' => 1, 'position_id' => 2, 'statistic_id' => 3, 'ordering' => 7, 'published' => 0],
        (object) ['id' => 2, 'position_id' => 4, 'statistic_id' => 5],
        (object) ['id' => 3, 'position_id' => 2, 'statistic_id' => 6],
        (object) ['id' => 4, 'position_id' => 4, 'statistic_id' => 6],
    ]];
    $db = new RelationDatabase();
    $service = new XmlProjectPositionStatisticImportService($db);
    $db->results = [null, 88];
    $report = $service->import($statisticLinks, [2 => 202, 4 => 202], [3 => 303, 5 => 303, 6 => 306]);
    verifyRelation($db->writes[0][1]->ordering === 7 && $db->writes[0][1]->published === 0, 'Position statistic settings lost');
    verifyRelation(count($db->writes) === 1 && count($db->queries) === 2
        && substr_count(implode('', $report['messages']), 'Using existing') === 3, 'Duplicate statistic association lookup or report changed');
    $db->queries = [];
    $db->writes = [];
    $db->results = [null, null];
    $service->import($statisticLinks, [2 => 202, 4 => 202], [3 => 303, 5 => 303, 6 => 306]);
    verifyRelation(count($db->writes) === 2 && count($db->queries) === 2, 'Statistic association cache survived import invocation');

    $eventGraph = [
        'position' => [(object) ['id' => '002']],
        'event' => [(object) ['id' => '003']],
        'positioneventtype' => [(object) ['position_id' => '002', 'eventtype_id' => '003', 'ordering' => 8, 'published' => 0]],
    ];
    $eventPost = ['dbPositionID_0' => '0202', 'dbEventID_0' => '0303'];
    $db = new RelationDatabase();
    (new XmlPositionEventTypeImportService($db))->import($eventPost, $eventGraph);
    verifyRelation(count($db->writes) === 1 && $db->writes[0][0] === '#__sportsmanagement_position_eventtype', 'Expected position event insert');
    verifyRelation($db->writes[0][1]->position_id === 202 && $db->writes[0][1]->eventtype_id === 303, 'Position event mapping failed');
    verifyRelation($db->queries === [[':positionId' => 202, ':eventId' => 303]], 'Position event query bindings differ from insert');
    verifyRelation($db->writes[0][1]->ordering === 8 && $db->writes[0][1]->published === 0, 'Position event settings lost');
    $db = new RelationDatabase();
    $db->results = [42];
    (new XmlPositionEventTypeImportService($db))->import($eventPost, $eventGraph);
    verifyRelation($db->writes === [] && count($db->queries) === 1, 'Existing position event link duplicated');

    $duplicateEvents = $eventGraph;
    $duplicateEvents['position'][] = (object) ['id' => 4];
    $duplicateEvents['event'][] = (object) ['id' => 5];
    $duplicateEvents['event'][] = (object) ['id' => 6];
    $duplicateEvents['positioneventtype'][] = (object) ['position_id' => 4, 'eventtype_id' => 5];
    $duplicateEvents['positioneventtype'][] = (object) ['position_id' => 2, 'eventtype_id' => 6];
    $duplicateEvents['positioneventtype'][] = (object) ['position_id' => 4, 'eventtype_id' => 6];
    $duplicateEventPost = $eventPost + ['dbPositionID_1' => 202, 'dbEventID_1' => 303, 'dbEventID_2' => 306];
    $db = new RelationDatabase();
    $service = new XmlPositionEventTypeImportService($db);
    $db->results = [null, 88];
    $service->import($duplicateEventPost, $duplicateEvents);
    verifyRelation(count($db->writes) === 1 && count($db->queries) === 2, 'Duplicate position event association reached database');
    $db->queries = [];
    $db->writes = [];
    $db->results = [null, null];
    $service->import($duplicateEventPost, $duplicateEvents);
    verifyRelation(count($db->writes) === 2 && count($db->queries) === 2, 'Position event association cache survived import invocation');
    foreach (['2bad', [], true, -2, str_repeat('9', 40)] as $invalid) {
        foreach (['dbPositionID_0', 'dbEventID_0'] as $field) {
            $db = new RelationDatabase();
            (new XmlPositionEventTypeImportService($db))->import(array_replace($eventPost, [$field => $invalid]), $eventGraph);
            verifyRelation($db->queries === [] && $db->writes === [], 'Malformed prepared position event ID reached database');
        }
        foreach (['position_id', 'eventtype_id'] as $field) {
            $db = new RelationDatabase();
            $invalidGraph = $eventGraph;
            $invalidGraph['positioneventtype'] = [ (object) array_replace(['position_id' => '002', 'eventtype_id' => '003'], [$field => $invalid]) ];
            (new XmlPositionEventTypeImportService($db))->import($eventPost, $invalidGraph);
            verifyRelation($db->queries === [] && $db->writes === [], 'Malformed source position event ID reached database');
        }
    }

    // Large member collections retain all mappings and warnings while bounding success details.
    $db = new RelationDatabase();
    $service = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectMemberImportService($db);
    $graph = ['teamplayer' => [], 'teamstaff' => []];
    foreach (['teamplayer', 'teamstaff'] as $collection) {
        for ($id = 1; $id <= 1002; ++$id) {
            $graph[$collection][] = (object) ['id' => $id, 'projectteam_id' => 9, 'person_id' => 3];
        }
        $graph[$collection][] = (object) ['id' => 1003, 'projectteam_id' => 0, 'person_id' => 3];
    }
    $db->insertIds = range(2001, 4004);
    $result = $service->import($graph, [9 => 209], [3 => 303], [], '22');
    verifyRelation(count($db->writes) === 2004, 'Member report limit affected inserts');
    foreach ([
        ['team-player', '_convertTeamPlayerID', 2001],
        ['team-staff', '_convertTeamStaffID', 3003],
    ] as [$label, $mapKey, $firstId]) {
        $message = $result['messages']['Importing ' . $label . ' data:'];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data from source ID:') === 1000, 'Member report detail limit changed');
        verifyRelation(str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Member summary count changed');
        verifyRelation(str_contains($message, 'Skipping ' . $label . ' source ID: </span><strong>1003</strong>'), 'Member warning was lost');
        verifyRelation($result['maps'][$mapKey] === array_combine(range(1, 1002), range($firstId, $firstId + 1001)), 'Member report limit affected mappings');
    }
    $result = $service->import(['teamplayer' => [$graph['teamplayer'][0]]], [9 => 209], [3 => 303], [], '21');
    verifyRelation(substr_count($result['messages']['Importing team-player data:'], 'Created new team-player data') === 1 && !str_contains($result['messages']['Importing team-player data:'], 'Additional created'), 'Member report state leaked between imports');

    // Each match detail stage keeps its own success limit and all skipped-row warnings.
    $db = new RelationDatabase();
    $service = new XmlProjectMatchDetailImportService($db);
    $graph = [
        'match' => [(object) ['id' => 1, 'projectteam1_id' => 9, 'projectteam2_id' => 10]],
        'teamplayer' => [(object) ['id' => 2, 'projectteam_id' => 9]],
        'teamstaff' => [(object) ['id' => 3, 'projectteam_id' => 9]],
    ];
    $detailCases = [
        ['matchplayer', 'match-player', ['teamplayer_id' => 2], 'teamplayer_id', 102],
        ['matchstaff', 'match-staff', ['team_staff_id' => 3], 'team_staff_id', 103],
        ['matchreferee', 'match-referee', ['project_referee_id' => 4], 'project_referee_id', 104],
        ['matchevent', 'match-event', ['projectteam_id' => 9, 'event_type_id' => 5, 'teamplayer_id' => 2], 'event_type_id', 105],
    ];
    foreach ($detailCases as [$collection, $label, $fields]) {
        $graph[$collection] = [];
        for ($id = 1; $id <= 1002; ++$id) {
            $graph[$collection][] = (object) (['id' => $id, 'match_id' => 1] + $fields);
        }
        $graph[$collection][] = (object) (['id' => 1003, 'match_id' => 999] + $fields);
    }
    $result = $service->import($graph, [1 => 101], [2 => 102], [3 => 103], [4 => 104], [], [9 => 109], [5 => 105], '29');
    verifyRelation(count($db->writes) === 4008, 'Match detail report limit affected inserts');
    foreach ($detailCases as $index => [$collection, $label, $fields, $targetField, $targetId]) {
        $message = $result['messages']['Importing ' . $label . ' data:'];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data:') === 1000, 'Match detail success limit changed');
        verifyRelation(str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Match detail summary count changed');
        verifyRelation(str_contains($message, 'Skipping ' . $label . ' ID <strong>1003</strong>'), 'Match detail warning was lost');
        foreach (array_slice($db->writes, $index * 1002, 1002) as [$table, $row]) {
            verifyRelation($table === '#__sportsmanagement_' . str_replace('-', '_', $label) && $row->match_id === 101 && $row->{$targetField} === $targetId, 'Match detail relation changed');
        }
    }
    foreach ($detailCases as [$collection]) {
        $graph[$collection] = [$graph[$collection][0]];
    }
    $result = $service->import($graph, [1 => 101], [2 => 102], [3 => 103], [4 => 104], [], [9 => 109], [5 => 105], '29');
    foreach ($result['messages'] as $message) {
        verifyRelation(substr_count($message, 'Created new ') === 1 && !str_contains($message, 'Additional created'), 'Match detail report leaked across imports');
    }

    // Large statistic collections retain all writes and warnings with bounded success details.
    $db = new RelationDatabase();
    $db->results = [301, 501, 401];
    $service = new XmlProjectMatchStatisticImportService($db);
    $graph = [
        'match' => [(object) ['id' => 7, 'projectteam1_id' => 9, 'projectteam2_id' => 10]],
        'teamplayer' => [(object) ['id' => 2, 'projectteam_id' => 9, 'person_id' => 3]],
        'teamstaff' => [(object) ['id' => 5, 'projectteam_id' => 9, 'person_id' => 3]],
    ];
    $cases = [
        ['matchstaffstatistic', 'match-staff-statistic', 'team_staff_id', 5, 501, 'Importing match staff statistic data:'],
        ['matchstatistic', 'match-statistic', 'teamplayer_id', 2, 401, 'Importing match statistic data:'],
    ];
    foreach ($cases as [$collection, $label, $field, $sourceId]) {
        for ($id = 1; $id <= 1003; ++$id) {
            $graph[$collection][] = (object) [
                'id' => $id, 'match_id' => 7, 'projectteam_id' => 9, $field => $sourceId,
                'statistic_id' => 8, 'value' => $id === 1003 ? 'invalid' : '2.5', 'published' => 0,
            ];
        }
    }
    $report = $service->import($graph, 5, [7 => 101], [9 => 209], [3 => 303], [8 => 208], '32');
    verifyRelation(count($db->writes) === 2004 && count($db->queries) === 3, 'Statistic report limit affected inserts or cached lookups');
    foreach ($cases as $index => [$collection, $label, $field, $sourceId, $targetId, $key]) {
        $message = $report['messages'][$key];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data:') === 1000, 'Statistic detail limit changed');
        verifyRelation(str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Statistic summary count changed');
        verifyRelation(str_contains($message, 'Skipping ' . $label . ' ID <strong>1003</strong>'), 'Statistic warning lost');
        foreach (array_slice($db->writes, $index * 1002, 1002) as [$table, $row]) {
            verifyRelation($row->{$field} === $targetId && $row->match_id === 101 && $row->statistic_id === 208 && $row->value === '2.5' && $row->published === 0, 'Statistic data changed');
        }
    }

    $db = new RelationDatabase();
    $service = new XmlProjectPositionStatisticImportService($db);
    $links = ['positionstatistic' => []];
    $positions = [];
    for ($id = 1; $id <= 1002; ++$id) {
        $positions[$id] = $id + 2000;
        $links['positionstatistic'][] = (object) ['id' => $id, 'position_id' => $id, 'statistic_id' => 3];
    }
    $links['positionstatistic'][] = clone $links['positionstatistic'][0];
    $links['positionstatistic'][] = (object) ['id' => 1004, 'position_id' => 0, 'statistic_id' => 3];
    $report = $service->import($links, $positions, [3 => 303]);
    $message = $report['messages']['Importing position statistic data:'];
    verifyRelation(count($db->writes) === 1002 && count($db->queries) === 1002, 'Position statistic report limit affected inserts or duplicate detection');
    verifyRelation(substr_count($message, 'Created new position-statistic data.') === 1000 && str_contains($message, 'Additional created position-statistic: </span><strong>2</strong>'), 'Position statistic summary incorrect');
    verifyRelation(substr_count($message, 'Using existing') === 1 && str_contains($message, 'Skipping position-statistic ID <strong>1004</strong>'), 'Existing link notice or warning lost');
    $report = $service->import(['positionstatistic' => [$links['positionstatistic'][0]]], $positions, [3 => 303]);
    verifyRelation(substr_count(implode('', $report['messages']), 'Created new position-statistic data.') === 1 && !str_contains(implode('', $report['messages']), 'Additional created'), 'Position statistic report state leaked');

    // Structure report limits must not truncate any conversion map or parent update.
    $db = new RelationDatabase();
    $service = new XmlProjectStructureImportService($db);
    $graph = ['division' => [], 'position' => [], 'projectposition' => [], 'person' => [], 'projectreferee' => [], 'team' => [], 'projectteam' => []];
    $post = [];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['division'][] = (object) ['id' => $id, 'name' => 'Division ' . $id, 'parent_id' => $id === 1 ? 0 : 1];
        $graph['position'][] = (object) ['id' => $id];
        $graph['projectposition'][] = (object) ['id' => $id, 'position_id' => $id];
        $post['dbPositionID_' . ($id - 1)] = 10000 + $id;
        $graph['projectreferee'][] = (object) ['id' => $id, 'person_id' => 1];
        $graph['projectteam'][] = (object) ['id' => $id, 'team_id' => 1, 'division_id' => $id];
    }
    $graph['person'][] = (object) ['id' => 1];
    $graph['team'][] = (object) ['id' => 1];
    $post['dbPersonID_0'] = 303;
    $post['dbTeamID_0'] = 404;
    $graph['projectposition'][] = (object) ['id' => 1003, 'position_id' => 1];
    $graph['projectposition'][] = (object) ['id' => 1004, 'position_id' => 0];
    $graph['projectreferee'][] = (object) ['id' => 1003, 'person_id' => 0];
    $graph['projectteam'][] = (object) ['id' => 1003, 'team_id' => 0];
    $db->results = array_merge(array_fill(0, 1002, null), [505]);
    $db->insertIds = range(2001, 6008);
    $report = $service->import($post, $graph, 10, 5, 1, 'NEW', '19');
    verifyRelation(count($db->writes) === 4008 && count($db->updates) === 1001, 'Structure report limit affected inserts or parent updates');
    foreach ([
        ['division', '_convertDivisionID', 2001],
        ['project-position', '_convertProjectPositionID', 3003],
        ['project-referee', '_convertProjectRefereeID', 4005],
        ['project-team', '_convertProjectTeamID', 5007],
    ] as [$label, $mapKey, $firstId]) {
        $message = $report['messages']['Importing ' . $label . ' data:'];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data:') === 1000, 'Structure detail limit changed');
        verifyRelation(str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Structure summary count changed');
        $expectedMap = array_combine(range(1, 1002), range($firstId, $firstId + 1001));
        if ($label === 'project-position') {
            $expectedMap[1003] = $firstId;
            verifyRelation(str_contains($message, 'Using existing project-position data:') && str_contains($message, 'Skipping project-position source ID: </span><strong>1004</strong>'), 'Position reuse notice or warning lost');
        } elseif ($label !== 'division') {
            verifyRelation(str_contains($message, 'Skipping ' . $label . ' source ID: </span><strong>1003</strong>'), 'Structure warning lost');
        }
        verifyRelation($report['maps'][$mapKey] === $expectedMap, 'Structure report limit affected conversion map');
    }
    verifyRelation($db->updates[1000][1]->parent_id === 2001 && $db->writes[4007][1]->division_id === 3002 && $db->writes[4007][1]->team_id === 505, 'Structure hierarchy or seasonal relation changed');
    $report = $service->import([], ['division' => [$graph['division'][0]]], 10, 5, 1, 'NEW', '16');
    verifyRelation(substr_count($report['messages']['Importing division data:'], 'Created new division data:') === 1 && !str_contains($report['messages']['Importing division data:'], 'Additional created'), 'Structure report state leaked');

    // Large schedule reports retain all round mappings and training writes.
    $db = new RelationDatabase();
    $service = new XmlProjectScheduleImportService($db);
    $graph = ['teamtraining' => [], 'round' => []];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['teamtraining'][] = (object) ['id' => $id, 'project_team_id' => 9, 'dayofweek' => 1, 'time_start' => $id, 'time_end' => $id + 1];
        $graph['round'][] = (object) ['id' => $id, 'name' => 'Round ' . $id, 'matchcode' => $id];
    }
    $graph['teamtraining'][] = (object) ['id' => 1003, 'project_team_id' => 9];
    $graph['teamtraining'][] = (object) ['id' => 1004, 'project_team_id' => 0];
    $db->results = array_merge([303], array_fill(0, 1002, null), [88]);
    $db->insertIds = range(2001, 3002);
    $report = $service->import($graph, 10, [9 => 209], '24');
    verifyRelation(count($db->writes) === 2004 && count($db->queries) === 1004, 'Schedule report limit affected inserts or lookups');
    verifyRelation($report['maps']['_convertRoundID'] === array_combine(range(1, 1002), range(2001, 3002)), 'Schedule report limit affected round mapping');
    foreach (['team-training', 'round'] as $label) {
        $message = $report['messages']['Importing ' . $label . ' data:'];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data:') === 1000 && str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Schedule success summary incorrect');
    }
    $message = $report['messages']['Importing team-training data:'];
    verifyRelation(str_contains($message, 'Using existing team-training data:') && str_contains($message, 'Skipping team-training source ID: </span><strong>1004</strong>'), 'Training notice or warning lost');
    verifyRelation($db->writes[2003][1]->roundcode === 1002 && $db->writes[1001][1]->team_id === 303, 'Schedule data changed');
    $report = $service->import(['round' => [$graph['round'][0]]], 10, [], '24');
    verifyRelation(substr_count($report['messages']['Importing round data:'], 'Created new round data:') === 1 && !str_contains($report['messages']['Importing round data:'], 'Additional created'), 'Schedule report state leaked');

    // Match success limits must preserve forward links and every conversion ID.
    $db = new RelationDatabase();
    $db->schemaColumns = ['id' => 'int', 'next_match_id' => 'int'];
    $db->insertIds = range(4001, 5002);
    $service = new XmlProjectMatchImportService($db);
    $graph = ['match' => []];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['match'][] = (object) ['id' => $id, 'round_id' => 1, 'projectteam1_id' => 9, 'projectteam2_id' => 10, 'match_date' => '2026-01-01', 'next_match_id' => $id < 1002 ? $id + 1 : 0];
    }
    $graph['match'][] = (object) ['id' => 1003, 'round_id' => 999];
    $graph['match'][] = (object) ['id' => 1004, 'match_date' => '2026-02-30'];
    $report = $service->import($graph, [1 => 201], [9 => 209, 10 => 210], [], [], 'NEW');
    $message = $report['messages']['Importing match data:'];
    verifyRelation(count($db->writes) === 1002 && count($db->updates) === 1001, 'Match report limit affected writes or forward links');
    verifyRelation($report['maps']['_convertMatchID'] === array_combine(range(1, 1002), range(4001, 5002)), 'Match report limit affected conversion map');
    verifyRelation(substr_count($message, 'Created new match data:') === 1000 && str_contains($message, 'Additional created match: </span><strong>2</strong>'), 'Match success summary incorrect');
    verifyRelation(str_contains($message, 'Skipping match ID <strong>1003</strong>') && str_contains($message, 'Skipping match ID <strong>1004</strong>; invalid match date.'), 'Match warning lost');
    verifyRelation($db->updates[1000][1]->id === 5001 && $db->updates[1000][1]->next_match_id === 5002 && $db->writes[1001][1]->round_id === 201, 'Late match links or round mapping changed');
    $report = $service->import(['match' => [$graph['match'][0]]], [1 => 201], [9 => 209, 10 => 210], [], [], 'NEW');
    verifyRelation(substr_count($report['messages']['Importing match data:'], 'Created new match data:') === 1 && !str_contains($report['messages']['Importing match data:'], 'Additional created'), 'Match report state leaked');

    // Tournament success limits must preserve every tree, node and match relation.
    $db = new RelationDatabase();
    $db->insertIds = range(2001, 5006);
    $service = new XmlProjectTournamentImportService($db);
    $graph = ['treeto' => [], 'treetonode' => [], 'treetomatch' => []];
    $matchMap = [];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['treeto'][] = (object) ['id' => $id, 'division_id' => 4, 'name' => 'Cup ' . $id, 'global_bestof' => 3, 'published' => 0];
        $graph['treetonode'][] = (object) ['id' => $id, 'treeto_id' => $id, 'team_id' => 9, 'roundcode' => 7];
        $graph['treetomatch'][] = (object) ['id' => $id, 'node_id' => $id, 'match_id' => $id, 'published' => 0];
        $matchMap[$id] = 6000 + $id;
    }
    $graph['treetonode'][] = (object) ['id' => 1003, 'treeto_id' => 9999];
    $graph['treetomatch'][] = (object) ['id' => 1003, 'node_id' => 9999, 'match_id' => 1];
    $graph['treetomatch'][] = (object) ['id' => 1004, 'node_id' => 1, 'match_id' => 9999];
    $report = $service->import($graph, 10, [4 => 204], [9 => 209], $matchMap, '35');
    verifyRelation(count($db->writes) === 3006 && $db->queries === [], 'Tournament report limit affected inserts');
    foreach ([
        ['treeto', '_convertTreetoID', 2001],
        ['treetonode', '_convertTreetonodeID', 3003],
        ['treetomatch', '_convertTreetomatchID', 4005],
    ] as [$label, $mapKey, $firstId]) {
        $message = $report['messages']['Importing ' . $label . ' data:'];
        verifyRelation(substr_count($message, 'Created new ' . $label . ' data:') === 1000 && str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Tournament success summary incorrect');
        verifyRelation($report['maps'][$mapKey] === array_combine(range(1, 1002), range($firstId, $firstId + 1001)), 'Tournament report limit affected conversion map');
        if ($label !== 'treeto') {
            verifyRelation(str_contains($message, 'Skipping ' . $label . ' ID <strong>1003</strong>'), 'Tournament warning lost');
        }
    }
    verifyRelation(str_contains($report['messages']['Importing treetomatch data:'], 'Skipping treetomatch ID <strong>1004</strong>'), 'Missing match warning lost');
    verifyRelation($db->writes[1001][1]->division_id === 204 && $db->writes[1001][1]->global_bestof === 3 && $db->writes[1001][1]->published === 0, 'Late tree settings changed');
    verifyRelation($db->writes[2003][1]->treeto_id === 3002 && $db->writes[2003][1]->team_id === 209 && $db->writes[2003][1]->roundcode === 7, 'Late tournament node references changed');
    verifyRelation($db->writes[3005][1]->node_id === 4004 && $db->writes[3005][1]->match_id === 7002 && $db->writes[3005][1]->published === 0, 'Late tournament match references changed');
    $report = $service->import(['treeto' => [$graph['treeto'][0]]], 10, [4 => 204], [], [], '33');
    verifyRelation(substr_count($report['messages']['Importing treeto data:'], 'Created new treeto data:') === 1 && !str_contains($report['messages']['Importing treeto data:'], 'Additional created'), 'Tournament report state leaked');

    // Large template imports retain every configuration and existing-template notice.
    $db = new RelationDatabase();
    $service = new XmlProjectTemplateImportService($db);
    $graph = ['template' => []];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['template'][] = (object) [
            'id' => $id, 'template' => 'fixture_' . $id, 'title' => 'Template ' . $id,
            'params' => json_encode(['show' => $id]), 'note' => 'Imported',
        ];
    }
    $graph['template'][] = (object) ['template' => 'existing_fixture'];
    $graph['template'][] = (object) ['template' => 'prediction_fixture'];
    $db->results = array_merge(array_fill(0, 1002, null), [77]);
    $report = $service->import([], $graph, 10);
    $message = $report['messages']['Importing template data:'];
    verifyRelation(count($db->writes) === 1002 && count($db->queries) === 1003, 'Template report limit affected inserts or lookups');
    verifyRelation(substr_count($message, 'Created new project template:') === 1000 && str_contains($message, 'Additional created project template: </span><strong>2</strong>'), 'Template report summary incorrect');
    verifyRelation(str_contains($message, 'Using existing project template: </span><strong>existing_fixture'), 'Existing template notice lost');
    verifyRelation(count($db->updates) === 1 && $db->updates[0][1]->master_template === 0, 'Local template master reset changed');
    verifyRelation($db->schemaReads === ['#__sportsmanagement_template_config'], 'Template report limit affected schema cache');
    foreach ($db->writes as $index => [$table, $row]) {
        $id = $index + 1;
        verifyRelation($table === '#__sportsmanagement_template_config' && $row->project_id === 10 && $row->template === 'fixture_' . $id && $row->title === 'Template ' . $id && json_decode($row->params, true) === ['show' => $id] && !property_exists($row, 'id'), 'Template configuration changed');
    }
    $report = $service->import([], ['template' => [$graph['template'][0]]], 10);
    verifyRelation(substr_count($report['messages']['Importing template data:'], 'Created new project template:') === 1 && !str_contains($report['messages']['Importing template data:'], 'Additional created'), 'Template report state leaked');
    $db->objects = [(object) ['id' => 7, 'master_template' => 42]];
    $writeCount = count($db->writes);
    $report = $service->import(['copyTemplate' => 7], $graph, 10);
    verifyRelation(count($db->writes) === $writeCount && str_contains($report['messages']['Importing template data:'], 'Using master template project: </span><strong>42</strong>'), 'Master template path changed');
    verifyRelation($db->updates[count($db->updates) - 1][1]->master_template === 42, 'Master template assignment changed');

    echo "XML project relation regression: OK\n";
}
