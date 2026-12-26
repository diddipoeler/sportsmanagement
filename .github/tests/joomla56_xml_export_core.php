<?php
/**
 * Regression coverage for shared XML export serialization and SQL reads.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
}
namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Simulate a permissive Joomla filename filter to test final sanitisation. */
        public static function stringURLSafe(string $value): string { return strtolower(str_replace(' ', '-', $value)); }
    }
}
namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType { public const INTEGER = 'integer'; public const STRING = 'string'; }
}
namespace {
    define('_JEXEC', 1);
    // The native model checks whether the historical helper has been loaded.
    class sportsmanagementHelper {}
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlExportSerializer.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlExportReferenceValidator.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectExportService.php';
    require dirname(__DIR__, 2) . '/admin/src/Model/XmlExportModelTrait.php';
    require dirname(__DIR__, 2) . '/admin/src/Legacy/LegacyModelAliases.php';
    \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyModelAliases::loadSpecialBridge('JlxmlexportsModel', 'sportsmanagementModelJLXMLExports');

    final class ExportQueryFixture
    {
        public array $projection = [];
        public array $conditions = [];
        public string $table = '';
        /** Reset the query between independent export collectors. */
        public function clear(): self { $this->projection = []; $this->bindings = []; $this->lists = []; $this->conditions = []; $this->joins = []; $this->table = ''; return $this; }
        public array $bindings = [];
        public array $lists = [];
        /** Capture selected columns to detect overlapping joined identifiers. */
        public function select(string $fields): self { $this->projection[] = $fields; return $this; }
        /** Accept the source table without executing SQL. */
        public function from(string $table): self { $this->table = $table; return $this; }
        public array $joins = [];
        /** Capture join conditions used to scope exported records. */
        public function join(string $type, string $condition): self { $this->joins[] = [$type, $condition]; return $this; }
        /** Accept the parameterized condition. */
        public function where(string $condition): self { $this->conditions[] = $condition; return $this; }
        /** Capture a typed scalar parameter for verification. */
        public function bind(string $key, int|string $value, string $type): self
        {
            $this->bindings[$key] = [$value, $type];
            return $this;
        }
        /** Capture validated ID lists and reject empty SQL IN predicates. */
        public function whereIn(string $field, array $values, string $type): self
        {
            if ($values === []) {
                throw new \LogicException('Empty export ID list');
            }
            $this->lists[$field] = [$values, $type];
            return $this;
        }
        /** Accept the existing export sort order. */
        public function order(string $field): self { return $this; }
    }

    final class ExportDatabaseFixture implements \Joomla\Database\DatabaseInterface
    {
        public array $rows = [];
        public array $scriptedRows = [];
        public int $reads = 0;
        public int $queries = 0;
        public mixed $scalar = null;
        public ?ExportQueryFixture $lastQuery = null;
        public int $lastLimit = 0;
        public array $querySnapshots = [];
        /** Create an independent query for filename lookup. */
        public function createQuery(): ExportQueryFixture { return new ExportQueryFixture(); }
        /** Return the scripted project name. */
        public function loadResult(): mixed { ++$this->reads; return $this->scalar; }
        /** Return the requested identifier for isolated binding tests. */
        public function quoteName(string $name): string { return $name; }
        /** Count queries without accessing a database server. */
        public function setQuery(ExportQueryFixture $query, int $offset = 0, int $limit = 0): void { ++$this->queries; $this->lastQuery = $query; $this->lastLimit = $limit; $this->querySnapshots[] = clone $query; }
        /** Return scripted rows through the single native result-reading API. */
        public function loadAssocList(): array { ++$this->reads; return $this->scriptedRows !== [] ? array_shift($this->scriptedRows) : $this->rows; }
    }

    final class ExportInputFixture
    {
        public int $pid = 0;
        /** Return the selected project ID. */
        public function getInt(string $key, int $default = 0): int { return $key === 'pid' ? $this->pid : $default; }
        /** Return the requested component identifier. */
        public function getCmd(string $key, string $default = ''): string { return $default; }
    }

    final class ExportApplicationFixture
    {
        public mixed $project = null;
        /** Return the requested application configuration. */
        public function get(string $key, mixed $default = null): mixed { return $default; }
        /** Return the selected project from historical component state. */
        public function getUserState(string $key): mixed { return $this->project; }
    }

    final class ExportCoreFixture extends \sportsmanagementModelJLXMLExports
    {
        public \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService $service;
        /** Initialize the collector without a running Joomla installation. */
        public function __construct()
        {
            $this->jsmdb = new ExportDatabaseFixture();
            $this->service = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService($this->jsmdb);
            $this->query = (new ReflectionProperty(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService::class, 'query'))->getValue($this->service);
            $this->jinput = new ExportInputFixture();
            $this->app = new ExportApplicationFixture();
        }
    }

    /** Invoke a historical private collector without running HTTP downloads. */
    function exportCall(ExportCoreFixture $model, string $method, mixed ...$args): mixed
    {
        $target = $method === 'buildExportDownloadFilename' ? $model : $model->service;
        return (new ReflectionMethod($target, $method))->invoke($target, ...$args);
    }

    /** Set the source rows normally populated by preceding export collectors. */
    function exportSeed(ExportCoreFixture $model, string $field, mixed $value): void
    {
        (new ReflectionProperty($model->service, $field))->setValue($model->service, $value);
    }

    /** Report a violated export regression invariant. */
    function verifyExport(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $model = new ExportCoreFixture();
    $values = array_map(static function (mixed $id): array { return ['id' => $id]; }, ['0042', 42, 7, 0, -1, true, [], '7bad', str_repeat('9', 40)]);
    verifyExport(exportCall($model, '_getIdFromData', 'id', $values) === [42, 7], 'Export ID validation or deduplication failed');
    verifyExport(exportCall($model, '_getIdFromData', 'name', [['name' => 'Verein München']]) === ['Verein München'], 'Export filename name extraction changed');

    $xml = exportCall($model, '_addToXml', [[
        'object' => 'Club & "Test"',
        'name' => 'München 東京 😀 & < > ]]>',
        'note' => "A\x01B",
        'invalid' => "\xC3",
        'nested' => ['bad'],
        'bad key' => 'bad',
        '_private' => 'hidden',
        'missing' => null,
        'zero' => 0,
    ]]);
    $record = simplexml_load_string('<project>' . $xml . '</project>')->record;
    verifyExport((string) $record['object'] === 'Club & "Test"', 'XML attribute escaping failed');
    verifyExport((string) $record->name === 'München 東京 😀 & < > ]]>', 'Unicode or CDATA round trip failed');
    verifyExport((string) $record->note === 'A B' && mb_check_encoding((string) $record->invalid, 'UTF-8'), 'Invalid XML characters remained');
    verifyExport(!isset($record->nested) && !isset($record->{'bad key'}) && !isset($record->_private) && !isset($record->missing) && (string) $record->zero === '0', 'XML field filtering failed');
    verifyExport(exportCall($model, '_addToXml', []) === '', 'Empty export produced records');

    exportSeed($model, '_project_id', 7);
    $model->jsmdb->rows = [['id' => 7, 'name' => 'Project']];
    $project = exportCall($model, '_getProjectData');
    verifyExport($project[0]['object'] === 'SportsManagement' && $model->jsmdb->reads === 1, 'Project collector did not use a single read');
    verifyExport($model->query->bindings === [':id' => [7, 'integer']], 'Project ID was not bound');

    $model = new ExportCoreFixture();
    exportSeed($model, '_project_id', 7);
    exportSeed($model, '_round', [['id' => 5]]);
    $model->jsmdb->rows = [['id' => 81, 'round_id' => 5]];
    $matches = exportCall($model, '_getMatchData');
    verifyExport($matches[0]['id'] === 81 && $model->query->projection === ['m.*'], 'Match ID could be overwritten by joined round');
    verifyExport($model->query->bindings === [':r_project_id' => [7, 'integer']] && $model->jsmdb->reads === 1, 'Match scope or single read failed');

    $model = new ExportCoreFixture();
    exportSeed($model, '_team', [['club_id' => '0042'], ['club_id' => 42], ['club_id' => 0]]);
    $model->jsmdb->rows = [['id' => 42, 'name' => 'Club']];
    $clubs = exportCall($model, '_getClubData');
    verifyExport($clubs[0]['object'] === 'Club' && $model->query->lists === ['id' => [[42], 'integer']], 'Club IN list was not validated and bound');
    verifyExport($model->jsmdb->reads === 1, 'Club collector read more than once');

    $model = new ExportCoreFixture();
    exportSeed($model, '_eventtype', [['id' => 3]]);
    verifyExport(exportCall($model, '_getPositionEventType') === false && $model->jsmdb->queries === 0, 'Empty position list reached SQL');
    exportSeed($model, '_position', [['id' => '004']]);
    verifyExport(exportCall($model, '_getPositionEventType') === false && $model->jsmdb->reads === 1, 'Empty result handling changed');
    verifyExport($model->query->lists === ['position_id' => [[4], 'integer']], 'Position event scope was not bound');

    $model = new ExportCoreFixture();
    exportSeed($model, '_project_id', 7);
    exportSeed($model, '_project', [['season_id' => '005']]);
    $model->jsmdb->rows = [['id' => 81, 'person_id' => 90, 'export_person_id' => '0042']];
    $referees = exportCall($model, '_getProjectRefereeData');
    verifyExport($referees[0]['id'] === 81 && $referees[0]['person_id'] === 42 && !isset($referees[0]['export_person_id']), 'Referee export did not restore master person ID');
    verifyExport($model->query->bindings === [':refereeSeason' => [5, 'integer'], ':project_id' => [7, 'integer']], 'Referee season or project scope was not bound');
    verifyExport(str_contains($model->query->joins[0][1], 'sp.id = pr.person_id AND sp.season_id = :refereeSeason AND sp.persontype IN (0, 3)'), 'Referee query accepted unrelated seasonal roles');
    verifyExport(str_contains($model->query->joins[1][1], 'refereeProjectPosition.project_id = pr.project_id') && str_contains($model->query->joins[2][1], 'refereePosition.id = refereeProjectPosition.position_id'), 'Referee position role was not resolved within the project');

    foreach ([3, '003', 0, 1, 2, null, true, '3bad'] as $positionRole) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => 5]]);
        exportSeed($model, '_projectposition', [['id' => 17]]);
        $model->jsmdb->rows = [['id' => 81, 'person_id' => 90, 'export_person_id' => 42, 'project_position_id' => 17, 'export_referee_position_role' => $positionRole]];
        $valid = $positionRole === 3 || $positionRole === '003';
        try {
            $result = exportCall($model, '_getProjectRefereeData');
            verifyExport($valid && $result[0]['person_id'] === 42 && !array_key_exists('export_referee_position_role', $result[0]), 'Invalid referee position role accepted or metadata leaked');
        } catch (\RuntimeException $error) {
            verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), 'referee project position role'), 'Unexpected referee role validation failure');
        }
    }


    foreach ([null, '42bad', true, 0] as $invalid) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => 5]]);
        $model->jsmdb->rows = [['id' => 81, 'person_id' => 90, 'export_person_id' => $invalid]];
        try {
            exportCall($model, '_getProjectRefereeData');
            throw new \LogicException('Expected invalid referee reference failure');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === 500, 'Unexpected referee reference error');
        }
    }

    $model = new ExportCoreFixture();
    exportSeed($model, '_project_id', 7);
    exportSeed($model, '_division', [['id' => 44]]);
    $model->jsmdb->rows = [['id' => 11, 'team_id' => 22, 'season_team_id' => 33, 'division_id' => 44, 'standard_playground' => 55]];
    $teams = exportCall($model, '_getProjectTeamData');
    verifyExport(str_contains(implode(' ', $model->query->projection), 'pt.division_id') && str_contains(implode(' ', $model->query->projection), 'pt.standard_playground'), 'Project team export omitted division or venue');
    verifyExport($teams[0]['team_id'] === 22 && $teams[0]['season_team_id'] === 33, 'Project team identifiers were conflated');
    $projection = implode(' ', $model->query->projection);
    foreach (['picture', 'trikot_home', 'trikot_away', 'extended', 'penalty_points', 'finaltablerank', 'champion', 'published', 'cr_picture', 'picturenotes', 'info', 'reason', 'notes'] as $field) {
        verifyExport(str_contains($projection, 'pt.' . $field), 'Missing portable project team field: ' . $field);
    }
    foreach (['checked_out', 'modified', 'admin', 'picture_blob', 'extendeduser', 'cache_points_finally'] as $field) {
        verifyExport(!str_contains($projection, 'pt.' . $field), 'Local project team metadata reached export: ' . $field);
    }

    foreach ([1 => 'TeamPlayer', 2 => 'TeamStaff'] as $role => $label) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => '005']]);
        exportSeed($model, '_projectteam', [['id' => '0011']]);
        exportSeed($model, '_projectposition', [['id' => 17]]);
        exportSeed($model, 'projectPositionRoles', [17 => $role]);
        $model->jsmdb->rows = [
            ['id' => '0012', 'projectteam_id' => '0011', 'person_id' => '0042', 'persontype' => 0, 'project_position_id' => 17],
            ['id' => 13, 'projectteam_id' => 11, 'person_id' => 43, 'persontype' => $role, 'project_position_id' => 99],
        ];
        $members = exportCall($model, $role === 1 ? '_getTeamPlayerData' : '_getTeamStaffData');
        verifyExport($members[0]['object'] === $label && $members[0]['id'] === 12 && $members[0]['person_id'] === 42 && $members[0]['projectteam_id'] === 11, 'Seasonal member identifiers were not preserved');
        verifyExport($model->query->lists === ['pt.id' => [[11], 'integer']], 'Seasonal member project teams not bound');
        verifyExport($model->query->bindings === [':memberProject' => [7, 'integer'], ':memberSeason' => [5, 'integer'], ':memberRole' => [$role, 'integer']], 'Seasonal member scope incorrect');
        verifyExport($members[0]['persontype'] === $role && $members[1]['persontype'] === $role, 'Historical membership role was not normalised');
        $projection = implode(' ', $model->query->projection);
        foreach (['published', 'active', 'notes', 'extended', 'ordering', 'picture'] as $field) {
            verifyExport(str_contains($projection, 'sp.' . $field), 'Missing portable seasonal member field');
        }
        foreach (['jerseynumber', 'market_value', 'market_text', 'played_time'] as $field) {
            verifyExport(str_contains($projection, 'sp.' . $field) === ($role === 1), 'Player-only export field reached wrong role');
        }
        verifyExport(!str_contains($projection, 'sp.*') && !str_contains($projection, 'sp.picture_blob') && !str_contains($projection, 'sp.checked_out'), 'Local member metadata reached export projection');
        $condition = implode(' ', $model->query->conditions);
        verifyExport(str_contains($condition, 'sp.persontype = 0') && str_contains($condition, 'pa.project_id = pt.project_id') && str_contains($condition, 'otherRole.persontype <> ' . $role) && str_contains($condition, 'memberPosition.persontype = ' . $role) && str_contains($condition, 'assigned.persontype > 0'), 'Historical role classification lacks project scope or ambiguity guard');
        verifyExport(str_contains($condition, 'NOT EXISTS (SELECT 1 FROM #__sportsmanagement_season_team_person_id AS explicitMember') && str_contains($condition, 'explicitMember.person_id = sp.person_id') && str_contains($condition, 'explicitMember.team_id = sp.team_id') && str_contains($condition, 'explicitMember.season_id = sp.season_id') && str_contains($condition, 'explicitMember.persontype = ' . $role), 'Superseded generic memberships were not excluded from export');
        verifyExport($members[0]['project_position_id'] === 17 && $members[1]['project_position_id'] === 0, 'Foreign project position escaped export scope');
    }

    $model = new ExportCoreFixture();
    exportSeed($model, '_person', [['id' => 42]]);
    exportSeed($model, '_matchstatistic', [['statistic_id' => 8]]);
    $model->jsmdb->rows = [['id' => 8]];
    exportCall($model, '_getStatistic');
    verifyExport((new ReflectionProperty($model->service, '_person'))->getValue($model->service) === [['id' => 42]], 'Statistic export overwrote person records');

    // Verified role-zero aliases are export-only and cannot collapse conflicting records.
    foreach ([1 => '_getTeamPlayerData', 2 => '_getTeamStaffData'] as $role => $collector) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => 5]]);
        exportSeed($model, '_projectteam', [['id' => 11]]);
        $model->jsmdb->rows = [
            ['id' => 380, 'projectteam_id' => 11, 'person_id' => 42, 'persontype' => $role, 'export_legacy_member_id' => '00125'],
        ];
        $members = exportCall($model, $collector);
        verifyExport($members[0]['id'] === 380 && !array_key_exists('export_legacy_member_id', $members[0]), 'Alias metadata leaked into XML members');
        $projection = implode(' ', $model->query->projection);
        verifyExport(str_contains($projection, 'COUNT(*) = 1') && str_contains($projection, 'legacyMember.person_id = sp.person_id') && str_contains($projection, 'legacyMember.team_id = sp.team_id') && str_contains($projection, 'legacyMember.season_id = sp.season_id') && str_contains($projection, 'legacyMember.persontype = 0') && str_contains($projection, 'legacyPosition.persontype = ' . $role), 'Legacy alias lacks unique identity or role evidence');
        verifyExport($model->jsmdb->reads === 1, 'Alias lookup added extra database reads');

        $field = $role === 1 ? 'teamplayer_id' : 'team_staff_id';
        $original = [['match_id' => 81, $field => '00125'], ['match_id' => 82, $field => 380], ['match_id' => 83, $field => 999], ['match_id' => 84, $field => 0]];
        $normalized = exportCall($model, 'remapExportMemberReferences', $original, $role, [$field], ['match_id', $field]);
        verifyExport(array_column($normalized, $field) === [380, 380, 999, 0] && $original[0][$field] === '00125', 'Legacy alias changed unknown IDs or original records');
        $other = exportCall($model, 'remapExportMemberReferences', $original, $role === 1 ? 2 : 1, [$field]);
        verifyExport($other === $original, 'Legacy alias leaked across roles');
        try {
            exportCall($model, 'remapExportMemberReferences', [['match_id' => 81, $field => 125], ['match_id' => 81, $field => 380]], $role, [$field], ['match_id', $field]);
            throw new \LogicException('Expected conflicting alias rejection');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === 500, 'Wrong alias collision failure');
        }
        exportCall($model, 'resetExportCollections');
        verifyExport(exportCall($model, 'remapExportMemberReferences', $original, $role, [$field]) === $original, 'Historical aliases survived export reset');
    }

    foreach ([
        ['_getMatchPlayerData', 1, ['teamplayer_id' => 125, 'in_for' => 126]],
        ['_getMatchStaffData', 2, ['team_staff_id' => 125]],
        ['_getMatchEvent', 1, ['teamplayer_id' => 125, 'teamplayer_id2' => 126, 'projectteam_id' => 11]],
        ['_getMatchStatistic', 1, ['teamplayer_id' => 125, 'projectteam_id' => 11, 'statistic_id' => 8]],
        ['_getMatchStaffStatistic', 2, ['team_staff_id' => 125, 'projectteam_id' => 11, 'statistic_id' => 8]],
    ] as [$collector, $role, $fields]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_match', [['id' => 81, 'projectteam1_id' => 11, 'projectteam2_id' => 16]]);
        exportSeed($model, '_projectteam', [['id' => 11]]);
        exportSeed($model, '_teamplayer', [['id' => 380, 'projectteam_id' => 11], ['id' => 381, 'projectteam_id' => 11]]);
        exportSeed($model, '_teamstaff', [['id' => 380, 'projectteam_id' => 11]]);
        exportSeed($model, 'memberAliases', [$role => [125 => 380, 126 => 381], ($role === 1 ? 2 : 1) => []]);
        $model->jsmdb->rows = [['id' => 99, 'match_id' => 81] + $fields];
        $result = exportCall($model, $collector);
        foreach ($fields as $field => $value) {
            verifyExport($result[0][$field] === ([125 => 380, 126 => 381][$value] ?? $value), 'Relation collector omitted legacy alias: ' . $collector);
        }
    }

    $cases = [
        ['_getMatchPlayerData', 'MatchPlayer', ['teamplayer_id' => '0012', 'in_for' => 13], 'in_for'],
        ['_getMatchStaffData', 'MatchStaff', ['team_staff_id' => 14], 'team_staff_id'],
        ['_getMatchRefereeData', 'MatchReferee', ['project_referee_id' => 15], 'project_referee_id'],
        ['_getMatchEvent', 'MatchEvent', ['teamplayer_id' => 12, 'teamplayer_id2' => 0, 'projectteam_id' => 11], 'teamplayer_id2'],
        ['_getMatchStatistic', 'MatchStatistic', ['teamplayer_id' => 12, 'projectteam_id' => 11, 'statistic_id' => 8], 'teamplayer_id'],
        ['_getMatchStaffStatistic', 'MatchStaffStatistic', ['team_staff_id' => 14, 'projectteam_id' => 11, 'statistic_id' => 8], 'team_staff_id'],
    ];
    foreach ($cases as [$method, $label, $fields, $badField]) {
        foreach ([false, true] as $invalid) {
            $model = new ExportCoreFixture();
            exportSeed($model, '_match', [['id' => 81, 'projectteam1_id' => 11, 'projectteam2_id' => 16]]);
            exportSeed($model, '_teamplayer', [['id' => 12, 'projectteam_id' => 11], ['id' => 13, 'projectteam_id' => 11]]);
            exportSeed($model, '_teamstaff', [['id' => 14, 'projectteam_id' => 11]]);
            exportSeed($model, '_projectreferee', [['id' => 15]]);
            exportSeed($model, '_projectteam', [['id' => 11]]);
            $row = ['id' => 99, 'match_id' => 81] + $fields;
            if ($invalid) {
                $row[$badField] = 999;
            }
            $model->jsmdb->rows = [$row];
            try {
                $result = exportCall($model, $method);
                verifyExport(!$invalid && $result[0]['object'] === $label, 'Invalid relation accepted: ' . $label);
                verifyExport($model->query->lists === ['match_id' => [[81], 'integer']], 'Match relation scope not bound');
                $projection = implode(' ', $model->query->projection);
                verifyExport(str_contains($projection, 'published') && !str_contains($projection, '*')
                    && !str_contains($projection, 'checked_out') && !str_contains($projection, 'modified'), 'Match export selected local metadata');
                if ($label === 'MatchPlayer') {
                    foreach (['came_in', 'in_for', 'out', 'in_out_time', 'captain', 'trikot_number', 'game_part'] as $field) {
                        verifyExport(str_contains($projection, $field), 'Missing portable lineup field');
                    }
                } elseif ($label === 'MatchEvent') {
                    foreach (['event_time', 'event_sum', 'penalty_points', 'game_part', 'notes'] as $field) {
                        verifyExport(str_contains($projection, $field), 'Missing portable event field');
                    }
                }
            } catch (\RuntimeException $error) {
                verifyExport($invalid && $error->getCode() === 500 && str_contains($error->getMessage(), $label . '.' . $badField), 'Unexpected match reference failure');
            }
        }
    }

    // A project without played matches still exports configured event definitions.
    $model = new ExportCoreFixture();
    exportSeed($model, '_position', [['id' => 4]]);
    $model->jsmdb->scriptedRows = [
        [['id' => 10, 'position_id' => 4, 'eventtype_id' => 3, 'ordering' => 7, 'published' => 0],
         ['id' => 11, 'position_id' => 4, 'eventtype_id' => 5, 'ordering' => 8, 'published' => 1]],
        [['id' => 3], ['id' => 5]],
    ];
    $links = exportCall($model, '_getPositionEventType');
    $model->query->clear();
    $events = exportCall($model, '_getEventType');
    verifyExport(count($links) === 2 && $links[0]['ordering'] === 7 && $links[0]['published'] === 0
        && count($events) === 2 && $model->query->lists === ['id' => [[3, 5], 'integer']], 'Unused position events were lost');
    verifyExport($model->jsmdb->reads === 2, 'Position event collection repeated SQL reads');
    exportSeed($model, '_matchevent', [['event_type_id' => 5], ['event_type_id' => 6]]);
    $model->query->clear();
    $model->jsmdb->rows = [['id' => 3], ['id' => 5], ['id' => 6]];
    exportCall($model, '_getEventType');
    verifyExport($model->query->lists === ['id' => [[5, 6, 3], 'integer']], 'Match and position event IDs were not merged uniquely');
    exportCall($model, 'resetExportCollections');
    verifyExport((new ReflectionProperty($model->service, 'positionEventTypes'))->getValue($model->service) === [], 'Position event data survived reset');

    foreach ([['_getPositionEventType', 'eventtype_id', 'PositionEventType'], ['_getPositionStatistic', 'statistic_id', 'PositionStatistic']] as [$collector, $field, $label]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_position', [['id' => 4]]);
        $model->jsmdb->rows = [['id' => 10, 'position_id' => 99, $field => 3]];
        try {
            exportCall($model, $collector);
            throw new \LogicException('Foreign position association accepted');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === 500 && str_contains($error->getMessage(), $label . '.position_id'), 'Unexpected position association failure');
        }
    }

    foreach ([['_getEventType', '_matchevent', 'event_type_id'], ['_getEventType', 'positionEventTypes', 'eventtype_id'], ['_getStatistic', '_matchstatistic', 'statistic_id'], ['_getStatistic', '_matchstaffstatistic', 'statistic_id'], ['_getStatistic', '_positionstatistic', 'statistic_id']] as [$method, $property, $field]) {
        foreach ([['0042', [['id' => 42]], true], [42, [], false], [42, [['id' => 43]], false], ['42bad', [], false], [0, [], false]] as [$id, $rows, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, $property, [[$field => $id]]);
            $model->jsmdb->rows = $rows;
            try {
                $result = exportCall($model, $method);
                verifyExport($valid && $result[0]['id'] === 42, 'Missing definition accepted');
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), $field), 'Unexpected definition reference failure');
            }
        }
    }

    foreach ([
        ['_getPersonData', '_teamplayer', 'person_id'],
        ['_getPersonData', '_teamstaff', 'person_id'],
        ['_getPersonData', '_projectreferee', 'person_id'],
        ['_getPositionData', '_projectposition', 'position_id'],
        ['_getParentPositionData', '_position', 'parent_id'],
    ] as [$method, $property, $field]) {
        foreach ([['0042', [['id' => 42]], true], [42, [], false], [42, [['id' => 43]], false], ['42bad', [], false]] as [$id, $rows, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, $property, [[$field => $id]]);
            $model->jsmdb->rows = $rows;
            try {
                $result = exportCall($model, $method);
                verifyExport($valid && $result[0]['id'] === 42, 'Missing person or position definition accepted');
                verifyExport($model->query->lists === ['id' => [[42], 'integer']], 'Master record scope not bound');
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), $field), 'Unexpected master record reference failure');
            }
        }
    }

    $model = new ExportCoreFixture();
    exportSeed($model, '_position', [['parent_id' => 0], ['parent_id' => null], ['parent_id' => '000']]);
    verifyExport(exportCall($model, '_getParentPositionData') === false && $model->jsmdb->queries === 0, 'Optional parent positions triggered a query');

    $model = new ExportCoreFixture();
    exportSeed($model, '_teamplayer', [['person_id' => 42]]);
    exportSeed($model, '_teamstaff', [['person_id' => '0042'], ['person_id' => 43]]);
    exportSeed($model, '_projectreferee', [['person_id' => 44]]);
    $model->jsmdb->rows = [['id' => 42], ['id' => 43], ['id' => 44]];
    $people = exportCall($model, '_getPersonData');
    verifyExport(count($people) === 3 && $model->query->lists === ['id' => [[42, 43, 44], 'integer']], 'Person IDs were not deduplicated across roles');

    foreach ([
        ['_getClubData', '_team', 'club_id'],
        ['_getPlaygroundData', '_club', 'standard_playground'],
        ['_getPlaygroundData', '_projectteam', 'standard_playground'],
        ['_getPlaygroundData', '_match', 'playground_id'],
    ] as [$method, $property, $field]) {
        foreach ([['0042', [['id' => 42]], true], [42, [], false], [42, [['id' => 43]], false], ['42bad', [], false]] as [$id, $rows, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, $property, [[$field => $id]]);
            $model->jsmdb->rows = $rows;
            try {
                $result = exportCall($model, $method);
                verifyExport($valid && $result[0]['id'] === 42, 'Missing club or venue reference accepted');
                verifyExport($model->query->lists === ['id' => [[42], 'integer']], 'Club or venue scope not bound');
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), $field), 'Unexpected club or venue reference failure');
            }
        }
        $model = new ExportCoreFixture();
        exportSeed($model, $property, [[$field => 0], [$field => null]]);
        verifyExport(exportCall($model, $method) === false && $model->jsmdb->queries === 0, 'Absent optional reference triggered SQL');
    }

    foreach ([true, false] as $valid) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_projectteam', [['team_id' => 22, 'season_team_id' => 33]]);
        $model->jsmdb->rows = [['id' => $valid ? 22 : 23]];
        try {
            $teams = exportCall($model, '_getTeamData');
            verifyExport($valid && $teams[0]['id'] === 22, 'Missing team reference accepted');
            verifyExport($model->query->lists === ['st.id' => [[33], 'integer']], 'Seasonal team scope not bound');
        } catch (\RuntimeException $error) {
            verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), 'team_id'), 'Unexpected team reference failure');
        }
    }

    foreach ([0, 1] as $update) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_update', $update);
        $model->jsmdb->rows = [['id' => 81, 'round_id' => 5]];
        try {
            $matches = exportCall($model, '_getMatchData');
            verifyExport($update === 1 && $matches[0]['id'] === 81, 'Full export accepted missing round');
        } catch (\RuntimeException $error) {
            verifyExport($update === 0 && $error->getCode() === 500 && str_contains($error->getMessage(), 'round_id'), 'Unexpected round reference failure');
        }
    }

    foreach ([true, false] as $valid) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        $model->jsmdb->rows = [['id' => 44, 'parent_id' => 45], ['id' => $valid ? 45 : 46, 'parent_id' => 0]];
        try {
            $divisions = exportCall($model, '_getDivisionData');
            verifyExport($valid && count($divisions) === 2, 'Missing parent division accepted');
        } catch (\RuntimeException $error) {
            verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), 'parent_id'), 'Unexpected parent division failure');
        }
    }

    foreach ([
        ['_getSportsTypeData', 'sports_type_id', 'SportsType'],
        ['_getLeagueData', 'league_id', 'League'],
        ['_getSeasonData', 'season_id', 'Season'],
    ] as [$method, $field, $label]) {
        foreach ([['0042', [['id' => 42]], true], [42, [], false], [42, [['id' => 43]], false], ['42bad', [], false], [null, [], false], [0, [], false], [true, [], false]] as [$id, $rows, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, '_project', [[$field => $id]]);
            $model->jsmdb->rows = $rows;
            try {
                $result = exportCall($model, $method);
                verifyExport($valid && $result[0]['object'] === $label && $result[0]['id'] === 42, 'Invalid project definition accepted');
                verifyExport($model->query->bindings === [':id' => [42, 'integer']], 'Project definition ID not bound');
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), $field), 'Unexpected project definition failure');
                if ($id === null || $id === 0 || $id === true || $id === '42bad') {
                    verifyExport($model->jsmdb->queries === 0, 'Invalid project reference reached database');
                }
            }
        }
    }

    foreach ([
        [['projectteam1_id' => '0011', 'projectteam2_id' => 12], true],
        [['projectteam1_id' => 0, 'projectteam2_id' => null], true],
        [['projectteam1_id' => 99, 'projectteam2_id' => 12], false],
        [['projectteam1_id' => 11, 'projectteam2_id' => '12bad'], false],
        [['matchpart1' => 11, 'matchpart2' => 12], true],
        [['matchpart1' => 99, 'projectteam1_id' => 11], false],
        [['matchpart1' => 11, 'projectteam1_id' => 99], true],
    ] as [$participants, $valid]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_round', [['id' => 5]]);
        exportSeed($model, '_projectteam', [['id' => 11], ['id' => 12]]);
        $model->jsmdb->rows = [['id' => 81, 'round_id' => 5] + $participants];
        try {
            $matches = exportCall($model, '_getMatchData');
            verifyExport($valid && $matches[0]['id'] === 81, 'Invalid match participant accepted');
        } catch (\RuntimeException $error) {
            verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), 'projectteam'), 'Unexpected match participant failure');
        }
    }

    $model = new ExportCoreFixture();
    $model->jinput->pid = 7;
    (new ReflectionProperty(\sportsmanagementModelJLXMLExports::class, '_project'))->setValue($model, [['id' => 7, 'name' => 'League 2026']]);
    $filename = exportCall($model, 'buildExportDownloadFilename', 'teams');
    verifyExport(preg_match('/^league-2026-teams-[0-9]{6}-[0-9]{6}\\.jlg$/D', $filename) === 1 && $model->jsmdb->queries === 0, 'Cached project filename failed');

    $model->jinput->pid = 8;
    $model->jsmdb->scalar = 'Other League';
    $filename = exportCall($model, 'buildExportDownloadFilename', '');
    verifyExport(str_starts_with($filename, 'other-league-') && $model->jsmdb->lastQuery->bindings === [':projectId' => [8, 'integer']], 'Filename reused a different project or lacked a bound ID');

    $model = new ExportCoreFixture();
    $model->app->project = '0042';
    $model->jsmdb->scalar = "Bad\\r\\nName/../\\\"";
    $filename = exportCall($model, 'buildExportDownloadFilename', 'teams');
    verifyExport(preg_match('/^[a-zA-Z0-9._-]+\\.jlg$/D', $filename) === 1 && $model->jsmdb->lastQuery->bindings === [':projectId' => [42, 'integer']], 'Unsafe or unbound historical filename');

    $model = new ExportCoreFixture();
    $model->app->project = '42bad';
    $filename = exportCall($model, 'buildExportDownloadFilename', '');
    verifyExport(str_starts_with($filename, 'sportsmanagement-export-') && $model->jsmdb->queries === 0, 'Invalid state triggered a project query');

    $model->jinput->pid = 9;
    $model->jsmdb->scalar = null;
    verifyExport(str_starts_with(exportCall($model, 'buildExportDownloadFilename', ''), 'sportsmanagement-export-'), 'Missing project name has no fallback');

    ob_start();
    echo 'discarded output';
    $model->downloadXml('<project/>', '');
    $body = ob_get_clean();
    verifyExport($body === '<project/>', 'Download output buffer not cleared');

    $records = [['object' => 'Person', 'name' => 'München & 東京', 'note' => ']]>']];
    verifyExport(
        \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportSerializer::serialize($records) === exportCall($model, '_addToXml', $records),
        'Native serializer diverged from historical export adapter'
    );

    $validator = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportReferenceValidator::class;
    verifyExport($validator::identifiers('id', [['id' => '0042'], ['id' => 42], null, ['id' => true], ['id' => 7]]) === [42, 7], 'Native identifier extraction failed');
    $validator::validate([['ref' => '0042'], ['ref' => null], ['ref' => '000']], 'ref', [['id' => 42]], true, 'Fixture');
    foreach ([['ref' => '42bad'], ['ref' => 43], ['ref' => true], ['ref' => []], null] as $row) {
        try {
            $validator::validate([$row], 'ref', [['id' => 42]], true, 'Fixture');
            throw new \LogicException('Invalid native export reference accepted');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === 500, 'Unexpected native validation failure');
        }
    }

    $model = new ExportCoreFixture();
    exportSeed($model, '_person', [['id' => 999]]);
    exportSeed($model, '_teamplayer', [['id' => 998]]);
    $model->jsmdb->scriptedRows = [
        [['id' => 7, 'name' => 'First project']],
        [['id' => 11, 'round_id' => 21]],
        [['id' => 8, 'name' => 'Second project']],
        [['id' => 12, 'round_id' => 22]],
    ];
    $method = new ReflectionMethod($model->service, 'buildProjectXml');
    ob_start();
    $first = $method->invoke($model->service, 7, true);
    $second = $method->invoke($model->service, 8, true);
    verifyExport(ob_get_clean() === '', 'XML builder emitted HTTP output');
    verifyExport(str_contains($first, '<id><![CDATA[11]]></id>') && str_contains($second, '<id><![CDATA[12]]></id>') && !str_contains($second, '<id><![CDATA[11]]></id>'), 'Repeated export retained stale match records');
    verifyExport(simplexml_load_string($first) !== false && simplexml_load_string($second) !== false, 'XML builder returned invalid XML');
    verifyExport((new ReflectionProperty($model->service, '_person'))->getValue($model->service) === [], 'Project reset retained persons');
    verifyExport((new ReflectionProperty($model->service, '_teamplayer'))->getValue($model->service) === [], 'Project reset retained players');
    verifyExport($model->jsmdb->reads === 4, 'Update export performed unexpected SQL reads');
    foreach ([0 => 400, 99 => 404] as $projectId => $code) {
        try {
            $method->invoke($model->service, $projectId, true);
            throw new \LogicException('Invalid project was exported');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === $code, 'Unexpected project build failure');
        }
    }

    $database = new ExportDatabaseFixture();
    $database->scriptedRows = [
        [['id' => 7, 'name' => 'Native project']],
        [['id' => 11, 'round_id' => 21]],
        [['id' => 8, 'name' => 'Second native project']],
        [['id' => 12, 'round_id' => 22]],
    ];
    $service = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService($database, 'Test site');
    $first = $service->buildProjectXml(7, true);
    verifyExport($service->projectRecords()[0]['id'] === 7, 'Native export snapshot missing');
    $second = $service->buildProjectXml(8, true);
    verifyExport($service->projectRecords()[0]['id'] === 8 && !str_contains($second, '<id><![CDATA[11]]></id>'), 'Native service leaked previous project records');
    verifyExport(simplexml_load_string($first) !== false && simplexml_load_string($second) !== false, 'Native service generated invalid XML');
    verifyExport($database->reads === 4, 'Native service did not reuse project snapshot');

    $model = new ExportCoreFixture();
    $model->jinput->pid = 7;
    $model->jsmdb->scriptedRows = [[['id' => 7, 'name' => 'Adapter project']], [['id' => 11]]];
    $xml = (new ReflectionMethod(\sportsmanagementModelJLXMLExports::class, 'buildProjectXml'))->invoke($model, 7, true);
    verifyExport(str_contains($xml, '<id><![CDATA[11]]></id>'), 'Model did not delegate to native service');
    verifyExport(str_starts_with(exportCall($model, 'buildExportDownloadFilename', ''), 'adapter-project-') && $model->jsmdb->reads === 2, 'Adapter did not reuse native snapshot');

    $sports = new ExportDatabaseFixture();
    $local = new ExportDatabaseFixture();
    $local->scalar = '{"version":"5.6.0"}';
    $sports->scalar = '{"version":"wrong-database"}';
    $service = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService($sports, 'Local Joomla', $local);
    $versionMethod = new ReflectionMethod($service, '_getSportsManagementVersion');
    $records = $versionMethod->invoke($service);
    verifyExport($records[0]['version'] === '5.6.0' && $records[0]['exportversion'] === '5.6.0' && $records[0]['exportSystem'] === 'Local Joomla', 'Version metadata used external sports database');
    verifyExport($sports->queries === 0 && $sports->reads === 0 && $local->reads === 1, 'Metadata query reached wrong connection');
    verifyExport($local->lastQuery->table === '#__extensions' && $local->lastQuery->projection === ['manifest_cache'] && $local->lastQuery->conditions === ['element = :element', 'type = :type'], 'Extension lookup is not exact');
    verifyExport($local->lastQuery->bindings === [':element' => ['com_sportsmanagement', 'string'], ':type' => ['component', 'string']] && $local->lastLimit === 1, 'Extension metadata parameters or limit incorrect');

    foreach ([null, '', 'not json', '{}', '[]', '{"version":42}', '{"version":true}', '{"version":[]}', '{"version":" "}', 'null', 'true'] as $invalidManifest) {
        $local->scalar = $invalidManifest;
        verifyExport($versionMethod->invoke($service) === false, 'Invalid manifest metadata accepted');
    }
    $sports->scalar = '{"version":"5.6.1"}';
    $fallbackService = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectExportService($sports);
    $fallbackRecords = (new ReflectionMethod($fallbackService, '_getSportsManagementVersion'))->invoke($fallbackService);
    verifyExport($fallbackRecords[0]['version'] === '5.6.1' && $sports->reads === 1, 'Single-connection service compatibility failed');

    foreach ([1, 2] as $role) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => 5]]);
        exportSeed($model, '_projectteam', [['id' => 11]]);
        $model->jsmdb->rows = [
            ['id' => 12, 'person_id' => 42, 'projectteam_id' => 11, 'persontype' => 0],
            ['id' => 13, 'person_id' => 42, 'projectteam_id' => 11, 'persontype' => $role],
        ];
        try {
            exportCall($model, 'loadSeasonalMembers', $role, 'Fixture');
            throw new \LogicException('Duplicate seasonal membership accepted');
        } catch (\RuntimeException $error) {
            verifyExport($error->getCode() === 500 && str_contains($error->getMessage(), 'duplicate seasonal member'), 'Unexpected duplicate membership failure');
        }
    }

    foreach ([1 => 'TeamPlayer', 2 => 'TeamStaff'] as $role => $label) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['season_id' => 5]]);
        exportSeed($model, '_projectteam', [['id' => 11]]);
        exportSeed($model, '_projectposition', [['id' => 17], ['id' => 18]]);
        exportSeed($model, 'projectPositionRoles', [17 => $role, 18 => $role]);
        $model->jsmdb->rows = [
            ['id' => 12, 'person_id' => 42, 'projectteam_id' => 11, 'project_position_id' => 17, 'export_project_position_id' => '0018'],
            ['id' => 13, 'person_id' => 43, 'projectteam_id' => 11, 'project_position_id' => 99, 'export_project_position_id' => 17],
            ['id' => 14, 'person_id' => 44, 'projectteam_id' => 11, 'project_position_id' => 17, 'export_project_position_id' => null],
            ['id' => 15, 'person_id' => 45, 'projectteam_id' => 11, 'project_position_id' => 99, 'export_project_position_id' => null],
            ['id' => 16, 'person_id' => 46, 'projectteam_id' => 11, 'project_position_id' => 17, 'export_project_position_id' => 99],
        ];
        $members = exportCall($model, 'loadSeasonalMembers', $role, $label);
        verifyExport(array_column($members, 'project_position_id') === [18, 17, 17, 0, 0], 'Project position precedence or scope failed');
        verifyExport(array_column($members, 'id') === [12, 13, 14, 15, 16], 'Project assignment changed membership IDs');
        foreach ($members as $member) {
            verifyExport(!array_key_exists('export_project_position_id', $member), 'Internal position lookup column escaped into XML');
        }
        $projection = implode(' ', $model->query->projection);
        verifyExport(str_contains($projection, 'ppp.person_id = sp.person_id') && str_contains($projection, 'pp.project_id = pt.project_id') && str_contains($projection, 'ppp.project_id = pt.project_id'), 'Project assignment is not scoped to person and project');
        verifyExport(str_contains($projection, 'ppp.persontype IN (0, ' . $role . ')') && str_contains($projection, 'pos.persontype = ' . $role), 'Project assignment is not role compatible');
        verifyExport(str_contains($projection, 'ORDER BY ppp.persontype DESC, ppp.published DESC, pp.id ASC LIMIT 1'), 'Project assignment is not deterministic');
        verifyExport($model->jsmdb->reads === 1, 'Position resolution introduced additional member queries');
    }

    // Role metadata is gathered in one position query and never serialized.
    $model = new ExportCoreFixture();
    exportSeed($model, '_project_id', 7);
    $model->jsmdb->rows = [
        ['id' => 17, 'position_id' => 41, 'export_position_role' => '001'],
        ['id' => 18, 'position_id' => 42, 'export_position_role' => 2],
        ['id' => 19, 'position_id' => 43, 'export_position_role' => 3],
    ];
    $positions = exportCall($model, '_getProjectPositionData');
    verifyExport(count($positions) === 3 && !array_key_exists('export_position_role', $positions[0]) && $model->jsmdb->reads === 1, 'Project position role metadata leaked or introduced extra reads');
    $projection = implode(' ', $model->query->projection);
    verifyExport(str_contains($projection, 'pp.published') && !str_contains($projection, 'pp.*')
        && !str_contains($projection, 'checked_out'), 'Project position export omitted publication state or selected local metadata');
    verifyExport((new ReflectionProperty($model->service, 'projectPositionRoles'))->getValue($model->service) === [17 => 1, 18 => 2, 19 => 3], 'Project position roles not indexed');
    foreach ([1, 2, 3] as $role) {
        foreach ([17 => 1, 18 => 2, 19 => 3, 99 => 0] as $id => $installedRole) {
            try {
                exportCall($model, 'validateExportPositionRole', [['project_position_id' => $id]], $role, 'MatchPosition');
                verifyExport($role === $installedRole, 'Wrong export position role accepted');
            } catch (\RuntimeException $error) {
                verifyExport($role !== $installedRole && $error->getCode() === 500 && str_contains($error->getMessage(), 'MatchPosition.project_position_id'), 'Unexpected export position role error');
            }
        }
        exportCall($model, 'validateExportPositionRole', [['project_position_id' => 0], ['project_position_id' => null], []], $role, 'MatchPosition');
    }
    exportCall($model, 'resetExportCollections');
    verifyExport((new ReflectionProperty($model->service, 'projectPositionRoles'))->getValue($model->service) === [], 'Position roles survived export reset');

    // Positions are optional, but every populated reference must be exported.
    foreach ([
        ['_getProjectRefereeData', 'ProjectReferee', ['id' => 15, 'export_person_id' => 42, 'export_referee_position_role' => 3]],
        ['_getMatchPlayerData', 'MatchPlayer', ['id' => 21, 'match_id' => 81, 'teamplayer_id' => 12]],
        ['_getMatchStaffData', 'MatchStaff', ['id' => 22, 'match_id' => 81, 'team_staff_id' => 14]],
        ['_getMatchRefereeData', 'MatchReferee', ['id' => 23, 'match_id' => 81, 'project_referee_id' => 15]],
    ] as [$collector, $label, $row]) {
        foreach ([[17, true], ['0017', true], [null, true], [0, true], ['000', true], [99, false], ['17bad', false], [true, false], [[], false]] as [$position, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, '_project_id', 7);
            exportSeed($model, '_project', [['season_id' => 5]]);
            exportSeed($model, '_projectposition', [['id' => 17]]);
            exportSeed($model, 'projectPositionRoles', [17 => match ($label) { 'MatchPlayer' => 1, 'MatchStaff' => 2, default => 3 }]);
            exportSeed($model, '_match', [['id' => 81, 'projectteam1_id' => 11, 'projectteam2_id' => 16]]);
            exportSeed($model, '_teamplayer', [['id' => 12, 'projectteam_id' => 11]]);
            exportSeed($model, '_teamstaff', [['id' => 14, 'projectteam_id' => 11]]);
            exportSeed($model, '_projectreferee', [['id' => 15]]);
            $model->jsmdb->rows = [$row + ['project_position_id' => $position]];
            try {
                $result = exportCall($model, $collector);
                verifyExport($valid && $result[0]['object'] === $label && $result[0]['project_position_id'] === $position, 'Invalid or modified position reference: ' . $label);
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), $label . '.project_position_id'), 'Unexpected project position validation failure');
            }
        }
    }

    // Validate team membership against both historical and current match participants.
    foreach ([['projectteam1_id' => 11, 'projectteam2_id' => 16], ['matchpart1' => '0011', 'matchpart2' => 16]] as $participants) {
        foreach ([
            ['_getMatchPlayerData', ['teamplayer_id' => 12, 'in_for' => 13], true],
            ['_getMatchPlayerData', ['teamplayer_id' => 12, 'in_for' => 17], false],
            ['_getMatchPlayerData', ['teamplayer_id' => 19], false],
            ['_getMatchStaffData', ['team_staff_id' => 14], true],
            ['_getMatchStaffData', ['team_staff_id' => 20], false],
            ['_getMatchEvent', ['projectteam_id' => 11, 'teamplayer_id' => 12, 'teamplayer_id2' => 17], true],
            ['_getMatchEvent', ['projectteam_id' => 16, 'teamplayer_id' => 12], true],
            ['_getMatchEvent', ['projectteam_id' => 11, 'teamplayer_id' => 19], false],
            ['_getMatchEvent', ['projectteam_id' => 18, 'teamplayer_id' => 0], false],
            ['_getMatchEvent', ['projectteam_id' => 11, 'teamplayer_id' => 0, 'teamplayer_id2' => null], true],
            ['_getMatchStatistic', ['projectteam_id' => 11, 'teamplayer_id' => 12], true],
            ['_getMatchStatistic', ['projectteam_id' => 16, 'teamplayer_id' => 12], false],
            ['_getMatchStaffStatistic', ['projectteam_id' => 11, 'team_staff_id' => 14], true],
            ['_getMatchStaffStatistic', ['projectteam_id' => 16, 'team_staff_id' => 14], false],
        ] as [$collector, $row, $valid]) {
            $model = new ExportCoreFixture();
            exportSeed($model, '_match', [['id' => 81] + $participants]);
            exportSeed($model, '_projectteam', [['id' => 11], ['id' => 16], ['id' => 18]]);
            exportSeed($model, '_teamplayer', [
                ['id' => 12, 'projectteam_id' => 11], ['id' => 13, 'projectteam_id' => 11],
                ['id' => 17, 'projectteam_id' => 16], ['id' => 19, 'projectteam_id' => 18],
            ]);
            exportSeed($model, '_teamstaff', [['id' => 14, 'projectteam_id' => 11], ['id' => 20, 'projectteam_id' => 18]]);
            $model->jsmdb->rows = [['id' => 90, 'match_id' => 81] + $row];
            try {
                $result = exportCall($model, $collector);
                verifyExport($valid && $result[0]['id'] === 90, 'Invalid match team association accepted');
            } catch (\RuntimeException $error) {
                verifyExport(!$valid && $error->getCode() === 500 && str_contains($error->getMessage(), 'Invalid XML export match team'), 'Unexpected match team validation failure: ' . $error->getMessage());
            }
        }
    }

    // Reuse the participant index for independent collectors and invalidate on reload/reset.
    $model = new ExportCoreFixture();
    exportSeed($model, '_match', [['id' => 81, 'matchpart1' => '0011', 'projectteam1_id' => 99, 'matchpart2' => 16]]);
    $index = new ReflectionProperty($model->service, 'matchTeamIndex');
    exportCall($model, 'validateMatchTeams', [], [], [], 'Empty', true);
    verifyExport($index->getValue($model->service) === null, 'Empty match relations built a participant index');
    exportCall($model, 'validateMatchTeams', [['match_id' => 81, 'teamplayer_id' => 12]], [['id' => 12, 'projectteam_id' => 11]], ['teamplayer_id'], 'MatchPlayer', true);
    verifyExport($index->getValue($model->service) === [81 => [11 => true, 16 => true]], 'Participant index lost legacy precedence');
    exportCall($model, 'validateMatchTeams', [['match_id' => 81, 'team_staff_id' => 14]], [['id' => 14, 'projectteam_id' => 16]], ['team_staff_id'], 'MatchStaff', true);
    verifyExport($index->getValue($model->service) === [81 => [11 => true, 16 => true]], 'Participant index changed between collectors');
    exportSeed($model, '_update', 1);
    $model->jsmdb->rows = [['id' => 82, 'projectteam1_id' => 21, 'projectteam2_id' => 26]];
    exportCall($model, '_getMatchData');
    verifyExport($index->getValue($model->service) === null && exportCall($model, 'getMatchTeamIndex') === [82 => [21 => true, 26 => true]], 'Match reload did not invalidate participant index');
    exportCall($model, 'resetExportCollections');
    verifyExport($index->getValue($model->service) === null && exportCall($model, 'getMatchTeamIndex') === [], 'Participant index survived export reset');

    // Full tournament export uses project, tree and node scopes, in that order.
    $treeRows = [['id' => 101, 'project_id' => 7, 'division_id' => 4, 'name' => 'Pokal', 'published' => 0, 'extended' => '{"mode":1}']];
    $nodeRows = [['id' => 102, 'treeto_id' => 101, 'team_id' => 11, 'roundcode' => 3]];
    $linkRows = [['id' => 103, 'node_id' => 102, 'match_id' => 81, 'published' => 0]];
    foreach ([
        [$treeRows, $nodeRows, $linkRows, 3, null],
        [[], [], [], 1, null],
        [$treeRows, [], [], 2, null],
        [[array_replace($treeRows[0], ['division_id' => 99])], $nodeRows, $linkRows, 1, 'Treeto.division_id'],
        [$treeRows, [array_replace($nodeRows[0], ['team_id' => 99])], $linkRows, 2, 'TreetoNode.team_id'],
        [$treeRows, $nodeRows, [array_replace($linkRows[0], ['match_id' => 99])], 3, 'TreetoMatch.match_id'],
        [$treeRows, [array_replace($nodeRows[0], ['treeto_id' => 99])], $linkRows, 2, 'TreetoNode.treeto_id'],
        [$treeRows, $nodeRows, [array_replace($linkRows[0], ['node_id' => 99])], 3, 'TreetoMatch.node_id'],
    ] as [$trees, $nodes, $links, $queries, $errorField]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['id' => 7]]);
        exportSeed($model, '_division', [['id' => 4]]);
        exportSeed($model, '_projectteam', [['id' => 11]]);
        exportSeed($model, '_match', [['id' => 81]]);
        $model->jsmdb->scriptedRows = [$trees, $nodes, $links];
        try {
            $fragment = exportCall($model, 'exportTournamentData');
            verifyExport($errorField === null, 'Invalid tournament reference reached XML');
            $xml = simplexml_load_string('<project>' . $fragment . '</project>');
            $labels = [];
            foreach ($xml->record as $record) {
                $labels[] = (string) $record['object'];
            }
            $expected = $trees === [] ? [] : ($nodes === [] ? ['Treeto'] : ['Treeto', 'TreetoNode', 'TreetoMatch']);
            verifyExport($labels === $expected, 'Tournament XML record types or order changed');
            if (count($labels) === 3) {
                verifyExport((string) $xml->record[0]->extended === '{"mode":1}' && (string) $xml->record[0]->published === '0'
                    && (string) $xml->record[1]->roundcode === '3' && (string) $xml->record[2]->published === '0', 'Tournament portable settings were lost');
            }
        } catch (\RuntimeException $error) {
            verifyExport($errorField !== null && $error->getCode() === 500 && str_contains($error->getMessage(), $errorField), 'Unexpected tournament reference failure');
        }
        $snapshots = $model->jsmdb->querySnapshots;
        verifyExport(count($snapshots) === $queries && $snapshots[0]->table === '#__sportsmanagement_treeto'
            && $snapshots[0]->bindings === [':treeProject' => [7, 'integer']], 'Tournament project query scope changed');
        if ($queries >= 2) {
            verifyExport($snapshots[1]->table === '#__sportsmanagement_treeto_node' && $snapshots[1]->lists === ['treeto_id' => [[101], 'integer']], 'Tournament node query scope changed');
        }
        if ($queries === 3) {
            verifyExport($snapshots[2]->table === '#__sportsmanagement_treeto_match' && $snapshots[2]->lists === ['node_id' => [[102], 'integer']], 'Tournament match query scope changed');
        }
    }

    // Training rows belong to the selected project and its matching master teams.
    foreach ([
        [7, 11, '0042', true],
        [8, 11, 42, false],
        [7, 99, 42, false],
        [7, 11, 43, false],
        [7, 11, '42bad', false],
        [7, 11, 0, false],
    ] as [$projectId, $projectTeamId, $teamId, $valid]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_project', [['id' => 7]]);
        exportSeed($model, '_projectteam', [['id' => 11, 'team_id' => 42]]);
        $model->jsmdb->rows = [['id' => 1, 'project_id' => $projectId, 'project_team_id' => $projectTeamId, 'team_id' => $teamId, 'ordering' => 8, 'published' => 0]];
        try {
            $result = exportCall($model, '_getTeamTrainingData');
            verifyExport($valid && $result[0]['object'] === 'TeamTraining'
                && $result[0]['ordering'] === 8 && $result[0]['published'] === 0, 'Training export accepted invalid relation or lost settings');
        } catch (\RuntimeException $error) {
            verifyExport(!$valid && $error->getCode() === 500, 'Unexpected training validation failure');
        }
        verifyExport($model->jsmdb->queries === 1 && $model->query->bindings === [':trainingProject' => [7, 'integer']]
            && $model->query->lists === ['project_team_id' => [[11], 'integer']], 'Training export lost project or team scope');
        verifyExport(!str_contains(implode(' ', $model->query->projection), 'checked_out'), 'Local training metadata reached export projection');
    }
    $model = new ExportCoreFixture();
    verifyExport(exportCall($model, '_getTeamTrainingData') === false && $model->jsmdb->queries === 0, 'Empty training export reached SQL');

    $model = new ExportCoreFixture();
    exportSeed($model, '_match', [['id' => 81]]);
    exportSeed($model, '_projectreferee', [['id' => 15]]);
    $model->jsmdb->rows = [['id' => 99, 'match_id' => 82, 'project_referee_id' => 15]];
    try {
        exportCall($model, '_getMatchRefereeData');
        throw new LogicException('Foreign match referee reference reached XML');
    } catch (\RuntimeException $error) {
        verifyExport($error->getCode() === 500 && str_contains($error->getMessage(), 'MatchReferee.match_id'), 'Unexpected foreign referee match failure');
    }

    // Full exports require outcomes and linked matches to resolve locally.
    foreach ([
        [['team_won' => 11, 'team_lost' => 12, 'next_match_id' => 82], null],
        [['team_won' => 13], 'team_won'],
        [['team_lost' => '12bad'], 'team_lost'],
        [['team_won' => 11, 'team_lost' => 11], 'team_lost'],
        [['old_match_id' => 99], 'old_match_id'],
        [['new_match_id' => 99], 'new_match_id'],
        [['next_match_id' => 99], 'next_match_id'],
        [['team_won' => 0, 'team_lost' => null], null],
    ] as [$fields, $badField]) {
        $model = new ExportCoreFixture();
        exportSeed($model, '_project_id', 7);
        exportSeed($model, '_round', [['id' => 5]]);
        exportSeed($model, '_projectteam', [['id' => 11], ['id' => 12], ['id' => 13]]);
        $model->jsmdb->rows = [
            ['id' => 81, 'round_id' => 5, 'projectteam1_id' => 11, 'projectteam2_id' => 12,
                'team1_result' => 2.5, 'team2_result' => 1.5, 'checked_out' => 99, 'approved_user' => 99, 'content_id' => 99] + $fields,
            ['id' => 82, 'round_id' => 5, 'matchpart1' => 12, 'matchpart2' => 11, 'team_won' => 12],
        ];
        try {
            $rows = exportCall($model, '_getMatchData');
            verifyExport($badField === null && $rows[0]['team1_result'] === 2.5 && $rows[0]['team2_result'] === 1.5
                && !array_key_exists('checked_out', $rows[0]) && !array_key_exists('approved_user', $rows[0])
                && !array_key_exists('content_id', $rows[0]), 'Match export lost scores or retained local fields');
        } catch (\RuntimeException $error) {
            verifyExport($badField !== null && $error->getCode() === 500
                && str_contains($error->getMessage(), 'Match.' . $badField), 'Unexpected outcome or match-link export failure');
        }
        verifyExport($model->jsmdb->reads === 1, 'Match outcome validation added SQL reads');
    }

    echo "XML export core regression: OK\n";
}
