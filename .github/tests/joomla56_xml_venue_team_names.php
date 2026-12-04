<?php
/**
 * Regression coverage for UTF-8 names in club, team, venue and person imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
    final class ParameterType {
        public const STRING = 'string';
        public const INTEGER = 'integer';
    }
}
namespace Joomla\CMS\Component {
    final class ComponentHelper {
        /** Supply isolated component parameters without bootstrapping Joomla. */
        public static function getParams(string $component): self { return new self(); }
        /** Return the requested default parameter value. */
        public function get(string $key, mixed $default): mixed { return $default; }
    }
}
namespace Joomla\CMS\Filter {
    final class OutputFilter {
        /** Retain the input to expose multibyte alias truncation in the writer. */
        public static function stringURLSafe(string $value): string { return $value; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class PlaygroundGeocoder {
        /** Accept the injected fixture database without establishing connections. */
        public function __construct(\Joomla\Database\DatabaseInterface $database) {}
        /** Disable external geocoding during the regression test. */
        public function geocode(object $row): ?array { return null; }
    }
}
namespace {
    use Joomla\Database\DatabaseInterface;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlClubImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlTeamImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectVenueTeamImportService;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPersonImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectPersonImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPlaygroundImportService;

    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlPositionImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlEventImportService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlStatisticImportService;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportCountry.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlPersonLookupService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlSeasonPersonRelationService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlVenueTeamLookupService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportFieldFilter.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportName.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlReferenceLookupService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlSportTypeLookupService.php';
    foreach (['XmlClubImportService', 'XmlTeamImportService', 'XmlProjectVenueTeamImportService', 'XmlPersonImportService', 'XmlProjectPersonImportService', 'XmlPlaygroundImportService', 'XmlPositionImportService', 'XmlEventImportService', 'XmlStatisticImportService'] as $service) {
        require dirname(__DIR__, 2) . '/admin/src/Service/' . $service . '.php';
    }

    final class VenueQuery {
        public array $values = [];
        public array $fields = [];
        public string $table = '';
        public array $conditions = [];
        public array $types = [];
        /** Accept the requested fields. */
        public function select(string|array $fields): self { $this->fields = (array) $fields; return $this; }
        /** Accept the destination table. */
        public function from(string $table): self { $this->table = $table; return $this; }
        /** Accept the lookup condition. */
        public function where(string $condition): self { $this->conditions[] = $condition; return $this; }
        /** Capture bound values for inspection of duplicate lookups. */
        public function bind(string|array $key, mixed $value, string|array $type): self
        {
            if (is_array($key)) {
                $this->values += array_combine($key, $value);
                $this->types += array_combine($key, is_array($type) ? $type : array_fill(0, count($key), $type));
            } else {
                $this->values[$key] = $value;
                $this->types[$key] = $type;
            }
            return $this;
        }
    }

    final class VenueDatabase implements DatabaseInterface {
        public array $lookups = [];
        public array $queries = [];
        public array $writes = [];
        public ?int $missingIdAt = null;
        public bool $failInsert = false;
        public mixed $generatedId = null;
        public array $results = [];
        public array $objects = [];
        public array $updates = [];
        public array $schemaReads = [];
        public array $excludedColumns = [];
        /** Construct an isolated query fixture. */
        public function createQuery(): VenueQuery { return new VenueQuery(); }
        /** Return identifiers without SQL execution. */
        public function quoteName(string $name): string { return $name; }
        /** Record the actual bound values for each lookup. */
        public function setQuery(VenueQuery $query, int $offset = 0, int $limit = 0): void
        {
            $this->lookups[] = $query->values;
            $this->queries[] = [$query, $offset, $limit];
        }
        /** Return scripted existing records, defaulting to a missing duplicate. */
        public function loadObject(): ?object { return array_shift($this->objects); }
        /** Capture a prepared playground relationship update. */
        public function updateObject(string $table, object $row, string $key): bool
        {
            $this->updates[] = [$table, clone $row, $key];
            return true;
        }
        /** Record schema reads and expose the currently installed fixture columns. */
        public function getTableColumns(string $table): array
        {
            $this->schemaReads[] = $table;
            return array_diff_key(array_fill_keys(['id', 'name', 'short_name', 'middle_name', 'alias', 'country', 'info', 'club_id', 'sports_type_id', 'agegroup_id', 'standard_playground', 'admin', 'picture', 'logo_big', 'logo_middle', 'logo_small', 'icon', 'lastname', 'firstname', 'nickname', 'birthday', 'knvbnr', 'published', 'position_id', 'parent_id', 'persontype', 'class', 'short'], 'varchar'), array_fill_keys($this->excludedColumns, true));
        }
        /** Capture a copy of the exact destination record without executing SQL. */
        public function insertObject(string $table, object $row): bool
        {
            $this->writes[] = [$table, clone $row];
            return !$this->failInsert;
        }
        /** Supply a deterministic positive identifier after insertion. */
        public function insertid(): mixed { return count($this->writes) === $this->missingIdAt ? 0 : ($this->generatedId ?? count($this->writes)); }
        /** Return the scripted count of existing seasonal person relations. */
        public function loadResult(): mixed { return array_shift($this->results); }
    }

    /** Assert a regression invariant and report the failing condition. */
    function verifyVenueName(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    // Exercise every shared lookup with an isolated target connection.
    $lookupDb = new VenueDatabase();
    $lookup = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlVenueTeamLookupService($lookupDb);
    $identity = (object) ['id' => 17, 'name' => "Verein O'Connor"];
    $cases = [
        ['findClubById', [17], [':id' => 17]],
        ['findClubByNameAndCountry', ["Verein O'Connor", 'DEU'], [':name' => "Verein O'Connor", ':country' => 'DEU']],
        ['findTeamById', [17], [':id' => 17]],
        ['findTeamByIdentity', ['München', 'MUC', "A'B"], [':name' => 'München', ':middleName' => 'MUC', ':info' => "A'B"]],
        ['findPlaygroundById', [17], [':id' => 17]],
        ['findPlaygroundByName', ['Stadion Süd'], [':name' => 'Stadion Süd']],
    ];
    foreach ($cases as [$method, $arguments, $expected]) {
        $lookupDb->objects = [$identity, null];
        verifyVenueName($lookup->{$method}(...$arguments) === $identity, 'Lookup lost existing identity: ' . $method);
        verifyVenueName(end($lookupDb->lookups) === $expected, 'Lookup binding changed: ' . $method);
        verifyVenueName($lookup->{$method}(...$arguments) === null, 'Lookup reused stale identity: ' . $method);
    }
    verifyVenueName(count($lookupDb->lookups) === 12 && $lookupDb->writes === [] && $lookupDb->updates === [], 'Lookup performed unexpected writes or cached results');

    $sportDb = new VenueDatabase();
    $sportLookup = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlSportTypeLookupService($sportDb);
    $sportRow = (object) ['id' => 17, 'name' => "Fußball O'Connor"];
    $sportDb->objects = [$sportRow, null, $sportRow, null];
    verifyVenueName($sportLookup->findSportTypeById(17) === $sportRow, 'Sport ID lookup failed');
    verifyVenueName(end($sportDb->lookups) === [':id' => 17], 'Sport ID binding changed');
    verifyVenueName($sportLookup->findSportTypeById(17) === null, 'Sport ID lookup cached stale data');
    verifyVenueName($sportLookup->findSportTypeByName($sportRow->name) === $sportRow, 'Sport name lookup failed');
    verifyVenueName(end($sportDb->lookups) === [':name' => $sportRow->name], 'Sport name binding changed');
    verifyVenueName($sportLookup->findSportTypeByName($sportRow->name) === null, 'Sport name lookup cached stale data');
    verifyVenueName(count($sportDb->lookups) === 4 && $sportDb->writes === [] && $sportDb->updates === [], 'Sport lookup unexpectedly modified data');

    // Verify the exact query shape for every allowed reference table.
    $referenceDb = new VenueDatabase();
    $reference = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlReferenceLookupService($referenceDb);
    $referenceRow = (object) ['id' => 17, 'name' => "Fußball O'Connor"];
    foreach (['league', 'season', 'eventtype', 'statistic', 'playground', 'club', 'team', 'sports_type'] as $suffix) {
        $table = '#__sportsmanagement_' . $suffix;
        foreach ([
            ['findById', 17, 'id', \Joomla\Database\ParameterType::INTEGER],
            ['findByName', $referenceRow->name, 'name', \Joomla\Database\ParameterType::STRING],
        ] as [$method, $value, $field, $type]) {
            $referenceDb->objects = [$referenceRow, null];
            verifyVenueName($reference->{$method}($table, $value) === $referenceRow, 'Reference lookup failed');
            [$query, $offset, $limit] = end($referenceDb->queries);
            verifyVenueName($query->table === $table && $query->fields === ['id', 'name'] && $query->conditions === [$field . ' = :' . $field], 'Reference SQL shape changed');
            verifyVenueName($query->values === [':' . $field => $value] && $query->types === [':' . $field => $type] && $offset === 0 && $limit === 1, 'Reference binding or result limit changed');
            verifyVenueName($reference->{$method}($table, $value) === null, 'Reference lookup returned stale data');
        }
    }
    foreach (['', '#__users', '#__sportsmanagement_unknown', '#__sportsmanagement_team WHERE 1=1', '#__SPORTSMANAGEMENT_TEAM'] as $invalidTable) {
        foreach (['findById' => 17, 'findByName' => 'Test'] as $method => $value) {
            try {
                $reference->{$method}($invalidTable, $value);
                throw new LogicException('Expected unsupported reference table rejection');
            } catch (InvalidArgumentException $exception) {
                verifyVenueName($exception->getMessage() === 'Unsupported XML reference table.', 'Unexpected table rejection message');
            }
        }
    }
    verifyVenueName(count($referenceDb->queries) === 32 && $referenceDb->writes === [] && $referenceDb->updates === [], 'Rejected reference table reached database or lookup performed writes');

    // Exercise both resolver modes, including write failures and invalid database IDs.
    foreach ([false, true] as $projectMode) {
        $db = new VenueDatabase();
        $resolver = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlSportTypeLookupService($db);
        $db->objects = [(object) ['id' => 17, 'name' => 'Fußball'], (object) ['id' => 17, 'name' => 'Fußball']];
        $selected = $resolver->requireSportType(17, $projectMode);
        $existing = $resolver->findOrCreate('Fußball', $projectMode);
        verifyVenueName($selected->id === 17 && $selected->created === false && $existing->id === 17 && $existing->created === false && $db->writes === [], 'Existing sport type was not reused');

        $db->generatedId = '23';
        $created = $resolver->findOrCreate("Fußball O'Connor", $projectMode);
        verifyVenueName($created->id === 23 && $created->created === true && count($db->writes) === 1, 'New sport type ID or creation flag changed');
        verifyVenueName($db->writes[0][0] === '#__sportsmanagement_sports_type' && get_object_vars($db->writes[0][1]) === ['name' => "Fußball O'Connor"], 'Unexpected sport insert payload');

        foreach ([
            ['requireSportType', [17, $projectMode], null, false, null, 404, 'Selected sports type was not found.', 0],
            ['requireSportType', [17, $projectMode], (object) ['id' => 0], false, null, 500, $projectMode ? 'Selected project reference returned an invalid database ID.' : 'Existing sports type has no valid database ID.', 0],
            ['findOrCreate', ['Fußball', $projectMode], (object) ['id' => '17bad'], false, null, 500, $projectMode ? 'Existing project reference has no valid database ID.' : 'Existing sports type has no valid database ID.', 0],
            ['findOrCreate', ['Fußball', $projectMode], null, true, null, 500, $projectMode ? 'Unable to store project sports type: Fußball' : 'Unable to store sports type: Fußball', 1],
            ['findOrCreate', ['Fußball', $projectMode], null, false, '0', 500, $projectMode ? 'Imported project reference has no database ID.' : 'Imported sports type has no database ID.', 1],
        ] as [$method, $args, $record, $failInsert, $generatedId, $code, $message, $writes]) {
            $db = new VenueDatabase();
            $db->objects = [$record];
            $db->failInsert = $failInsert;
            $db->generatedId = $generatedId;
            $resolver = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlSportTypeLookupService($db);
            try {
                $resolver->{$method}(...$args);
                throw new LogicException('Expected sport resolution failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === $code && $exception->getMessage() === $message, 'Sport resolution error changed');
            }
            verifyVenueName(count($db->writes) === $writes && $db->updates === [], 'Unexpected writes during sport resolution failure');
        }
    }

    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => 18]];
    $resolver = new \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlSportTypeLookupService($db);
    try {
        $resolver->requireSportType(17, true);
        throw new LogicException('Expected mismatched project sport type ID failure');
    } catch (RuntimeException $exception) {
        verifyVenueName($exception->getCode() === 500 && $exception->getMessage() === 'Selected project reference returned an invalid database ID.', 'Project sport ID validation changed');
    }
    verifyVenueName($db->writes === [] && $db->updates === [], 'Mismatched sport ID caused a write');

    // Source rows must discard foreign IDs, nested values and unknown columns.
    $source = (object) ['id' => 17, 'name' => 'München', 'published' => true,
        'ordering' => 3, 'nullable' => null, 'nested' => (object) ['id' => 1],
        'list' => [1], 'unknown' => 'discard'];
    $columns = array_fill_keys(['id', 'name', 'published', 'ordering', 'nullable', 'nested', 'list'], 'fixture');
    $filtered = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportFieldFilter::filterSourceFields($source, $columns);
    verifyVenueName(get_object_vars($filtered) === ['name' => 'München', 'published' => '1', 'ordering' => '3', 'nullable' => null], 'Source field filtering changed');
    $prepared = (object) ['id' => 17, 'name' => 'München', 'published' => true, 'ordering' => 3, 'nullable' => null, 'unknown' => 'discard'];
    $filtered = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportFieldFilter::filterTableFields($prepared, $columns);
    verifyVenueName(get_object_vars($filtered) === ['id' => 17, 'name' => 'München', 'published' => true, 'ordering' => 3, 'nullable' => null], 'Prepared field filtering changed');
    verifyVenueName(get_object_vars(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportFieldFilter::filterSourceFields($source, [])) === [], 'Empty schema accepted fields');
    verifyVenueName(isset($source->unknown) && $source->id === 17, 'Filtering mutated source object');
    $filtered = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportFieldFilter::filterSourceFields($source, $columns, ['name'], false);
    verifyVenueName(get_object_vars($filtered) === ['published' => true, 'ordering' => 3, 'nullable' => null], 'Custom exclusion or scalar preservation failed');
    $filtered = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportFieldFilter::filterSourceFields($source, $columns, ['published']);
    verifyVenueName(get_object_vars($filtered) === ['name' => 'München', 'ordering' => '3', 'nullable' => null], 'Custom exclusion changed default string conversion');

    // Byte limits must never split UTF-8 characters or silently repair malformed names.
    $nameCases = [
        ['ABC', 3, 'ABC'], ['ABC', 2, 'AB'], ['', 10, ''],
        [' A ', 3, ' A '], ['ä', 1, ''], ['ä', 2, 'ä'],
        ['界', 2, ''], ['界', 3, '界'], ['😀', 3, ''], ['😀', 4, '😀'],
        ['Aä界😀', 5, 'Aä'], ['Aä界😀', 6, 'Aä界'],
        ["Invalid\xC3", 100, ''], ["A\xFF", 1, ''],
        [str_repeat('界', 40), 74, str_repeat('界', 24)],
        [str_repeat('界', 40), 75, str_repeat('界', 25)],
        [str_repeat('界', 40), 100, str_repeat('界', 33)],
        [str_repeat('ä', 101), 200, str_repeat('ä', 100)],
    ];
    foreach ($nameCases as [$input, $limit, $expected]) {
        $actual = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::truncate($input, $limit);
        verifyVenueName($actual === $expected && strlen($actual) <= $limit && mb_check_encoding($actual, 'UTF-8'), 'UTF-8 name boundary changed');
    }

    // Distinguish invalid values from valid optional empty names.
    $prepareCases = [
        [' München ', null, 'München'],
        ['', null, ''],
        ['   ', 45, ''],
        [null, null, null],
        [[], null, null],
        [(object) ['name' => 'A'], null, null],
        ["Invalid\xC3", 45, null],
        [false, null, ''],
        [0, null, '0'],
        [123, null, '123'],
        [' ä界 ', 4, 'ä'],
        [str_repeat('界', 16), 45, str_repeat('界', 15)],
        [str_repeat('ä', 13), 25, str_repeat('ä', 12)],
    ];
    foreach ($prepareCases as [$input, $limit, $expected]) {
        verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::prepare($input, $limit) === $expected, 'Prepared name validation changed');
    }

    // Historical short and middle names must preserve complete UTF-8 characters.
    $displayCases = [
        ['', '', ''],
        [' A ', ' A ', ' A '],
        [str_repeat('A', 25), str_repeat('A', 14), str_repeat('A', 24)],
        [str_repeat('ä', 13), str_repeat('ä', 7), str_repeat('ä', 12)],
        [str_repeat('界', 9), str_repeat('界', 4), str_repeat('界', 8)],
        [str_repeat('😀', 7), str_repeat('😀', 3), str_repeat('😀', 6)],
        [str_repeat('A', 13) . 'ä' . str_repeat('B', 10), str_repeat('A', 13), str_repeat('A', 13) . 'ä' . str_repeat('B', 9)],
        ["Invalid\xC3", '', ''],
    ];
    foreach ($displayCases as [$input, $short, $middle]) {
        verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::shortName($input) === $short, 'Short name boundary changed');
        verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::middleName($input) === $middle, 'Middle name boundary changed');
    }

    // The Joomla filter fixture returns its input, exposing the optional byte limit.
    verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::alias('München') === 'München', 'Unlimited alias changed');
    verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::alias(str_repeat('界', 40), 74) === str_repeat('界', 24), 'Venue alias byte boundary changed');
    verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::alias('Aä', 2) === 'A', 'Alias split a multibyte character');
    verifyVenueName(\Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportName::alias('', 74) === '', 'Empty alias changed');

    $name = str_repeat('界', 40);
    $club = ['club' => [(object) ['name' => $name, 'country' => 'DEU', 'logo_big' => 'images/com_joomleague/club.png', 'logo_middle' => 'images/custom.png', 'logo_small' => null]]];
    $team = ['team' => [(object) ['name' => $name, 'picture' => 'images/com_joomleague/team.png']]];
    $venue = ['playground' => [(object) ['name' => $name, 'picture' => 'images/com_joomleague/venue.png']]];

    $db = new VenueDatabase();
    (new XmlClubImportService($db))->import([], $club);
    verifyVenueName(count($db->writes) === 1, 'Expected one club insert');
    verifyVenueName($db->writes[0][1]->logo_big === 'images/com_sportsmanagement/club.png' && $db->writes[0][1]->logo_middle === 'images/custom.png', 'Standalone club image normalization failed');
    verifyVenueName($db->writes[0][1]->name === str_repeat('界', 33), 'Club name split at 100-byte boundary');
    verifyVenueName($db->lookups[0][':name'] === $db->writes[0][1]->name, 'Club lookup and write differ');

    // Only valid empty form strings may reuse the original XML club name.
    foreach (['', " \t\n "] as $emptyName) {
        $db = new VenueDatabase();
        (new XmlClubImportService($db))->import(['clubName_0' => $emptyName], $club);
        verifyVenueName(count($db->writes) === 1 && $db->writes[0][1]->name === str_repeat('界', 33), 'Empty club form name did not reuse XML source');
        verifyVenueName($db->lookups[0][':name'] === $db->writes[0][1]->name, 'Fallback club identity lookup differs from insert');
    }

    $db = new VenueDatabase();
    (new XmlClubImportService($db))->import(['clubName_0' => '  Neuer Verein  '], $club);
    verifyVenueName(count($db->writes) === 1 && $db->writes[0][1]->name === 'Neuer Verein', 'Explicit club name did not override XML source');

    foreach ([false, 0, 123, [], "Invalid\xC3"] as $invalidName) {
        $db = new VenueDatabase();
        (new XmlClubImportService($db))->import(['clubName_0' => $invalidName], $club);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Invalid club name unexpectedly reused XML source');
    }

    foreach (['', '   ', 123, [], "Invalid\xC3"] as $invalidSource) {
        $db = new VenueDatabase();
        (new XmlClubImportService($db))->import(['clubName_0' => ''], ['club' => [(object) ['name' => $invalidSource, 'country' => 'DEU']]]);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Invalid XML fallback name reached database');
    }

    $db = new VenueDatabase();
    (new XmlTeamImportService($db))->import(['teamID_0' => 1], $team);
    verifyVenueName(count($db->writes) === 1, 'Expected one team insert');
    verifyVenueName($db->writes[0][1]->picture === 'images/com_sportsmanagement/team.png', 'Standalone team picture normalization failed');
    $row = $db->writes[0][1];
    verifyVenueName($row->name === str_repeat('界', 25) && $row->short_name === str_repeat('界', 4) && $row->middle_name === str_repeat('界', 8), 'Standalone team name boundaries changed');
    verifyVenueName($db->lookups[0][':name'] === $row->name && $db->lookups[0][':middleName'] === $row->middle_name, 'Team lookup and write differ');

    $db = new VenueDatabase();
    $post = (new XmlProjectVenueTeamImportService($db))->prepare(['playgroundID_0' => 1], $venue, '9');
    verifyVenueName(count($db->writes) === 1 && $post['dbPlaygroundID_0'] === 1, 'Project venue mapping failed');
    $row = $db->writes[0][1];
    verifyVenueName($row->name === str_repeat('界', 24) && $row->alias === $row->name && $row->short_name === str_repeat('界', 4), 'Project venue name boundaries changed');

    $db = new VenueDatabase();
    $post = (new XmlProjectVenueTeamImportService($db))->prepare(['teamID_0' => 1], $team, '12');
    verifyVenueName(count($db->writes) === 1 && $post['dbTeamID_0'] === 1, 'Project team mapping failed');
    $row = $db->writes[0][1];
    verifyVenueName($row->name === str_repeat('界', 25) && $row->short_name === str_repeat('界', 4) && $row->middle_name === str_repeat('界', 8), 'Project team name boundaries changed');

    foreach ([[], "Invalid\xC3"] as $invalid) {
        $db = new VenueDatabase();
        (new XmlClubImportService($db))->import(['clubName_0' => $invalid], $club);
        (new XmlTeamImportService($db))->import(['teamID_0' => 1, 'teamName_0' => $invalid], $team);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed standalone name reached database');

        try {
            (new XmlProjectVenueTeamImportService($db))->prepare(['playgroundID_0' => 1, 'playgroundName_0' => $invalid], $venue, '9');
            throw new LogicException('Expected project venue validation failure');
        } catch (RuntimeException $exception) {
            verifyVenueName($exception->getCode() === 400, 'Wrong project validation status');
        }
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed project venue name reached database');
    }

    $person = ['person' => [(object) [
        'lastname' => str_repeat('ä', 24),
        'firstname' => str_repeat('界', 16),
        'nickname' => str_repeat('é', 24),
        'birthday' => '2000-01-01',
        'picture' => 'images/com_joomleague/person.png',
    ]]];
    foreach ([false, true] as $project) {
        $db = new VenueDatabase();
        if ($project) {
            $result = (new XmlProjectPersonImportService($db))->prepare(['personID_0' => 1], $person);
            verifyVenueName($result['dbPersonID_0'] === 1 && !isset($result['personID_0']), 'Project person mapping failed');
        } else {
            (new XmlPersonImportService($db))->import(['personID_0' => 1], $person);
        }
        verifyVenueName(count($db->writes) === 1 && $db->writes[0][0] === '#__sportsmanagement_person', 'Expected one person insert');
        $row = $db->writes[0][1];
        verifyVenueName($row->picture === 'images/com_sportsmanagement/person.png', 'New person picture not normalized');
        verifyVenueName($row->lastname === str_repeat('ä', 22) && $row->firstname === str_repeat('界', 15) && $row->nickname === str_repeat('é', 22), 'Person name byte limits changed');
        foreach (['lastname', 'firstname', 'nickname', 'birthday'] as $field) {
            verifyVenueName($db->lookups[0][':' . $field] === $row->$field, 'Person identity lookup differs from insert');
        }
    }

    $db = new VenueDatabase();
    (new XmlPlaygroundImportService($db))->import(['playgroundID_0' => 1], $venue);
    verifyVenueName(count($db->writes) === 1, 'Expected one standalone venue insert');
    verifyVenueName($db->writes[0][1]->picture === 'images/com_sportsmanagement/venue.png', 'Standalone venue picture normalization failed');
    $row = $db->writes[0][1];
    verifyVenueName($row->name === str_repeat('界', 24) && $row->short_name === str_repeat('界', 4) && $row->alias === $row->name, 'Standalone venue name boundaries changed');
    verifyVenueName($db->lookups[0][':name'] === $row->name, 'Standalone venue lookup differs from insert');

    foreach ([[], "Invalid\xC3"] as $invalid) {
        foreach (['personLastname_0', 'personFirstname_0', 'personNickname_0'] as $field) {
            $db = new VenueDatabase();
            $post = ['personID_0' => 1, $field => $invalid];
            (new XmlPersonImportService($db))->import($post, $person);
            try {
                (new XmlProjectPersonImportService($db))->prepare($post, $person);
                throw new LogicException('Expected invalid project person name failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === 400, 'Wrong person validation status');
            }
            verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed person name reached database');
        }
        $db = new VenueDatabase();
        (new XmlPlaygroundImportService($db))->import(['playgroundID_0' => 1, 'playgroundName_0' => $invalid], $venue);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed standalone venue name reached database');
    }

    $sport = ['sportstypeNew' => str_repeat('ä', 13)];
    $positions = [
        'parentposition' => [(object) ['id' => 80, 'name' => 'Abwehr']],
        'position' => [(object) ['parent_id' => 80, 'name' => 'Flügel 東京']],
    ];
    $positionPost = $sport + ['parentPositionID_0' => 80, 'positionID_0' => 81];
    $db = new VenueDatabase();
    (new XmlPositionImportService($db))->import($positionPost, $positions);
    verifyVenueName(count($db->writes) === 3, 'Expected sport, parent and child inserts');
    verifyVenueName($db->writes[0][1]->name === str_repeat('ä', 12), 'Sport name byte boundary changed');
    verifyVenueName($db->writes[2][1]->parent_id === 2 && $db->writes[2][1]->name === 'Flügel 東京', 'Child position mapping or name changed');

    $db = new VenueDatabase();
    (new XmlEventImportService($db))->import($sport + ['eventID_0' => 1], ['event' => [(object) ['name' => 'Tor 東京']]]);
    verifyVenueName(count($db->writes) === 2 && $db->writes[1][1]->name === 'Tor 東京', 'Event name import changed');

    $db = new VenueDatabase();
    (new XmlStatisticImportService($db))->import(['statisticID_0' => 1], ['statistic' => [(object) ['name' => 'Pässe', 'class' => 'fixture']]]);
    verifyVenueName(count($db->writes) === 1 && $db->lookups[0][':name'] === $db->writes[0][1]->name, 'Statistic name lookup differs from insert');

    foreach ([[], "Invalid\xC3"] as $invalid) {
        $db = new VenueDatabase();
        (new XmlPositionImportService($db))->import($positionPost + ['parentPositionName_0' => $invalid, 'positionName_0' => $invalid], $positions);
        verifyVenueName(count($db->writes) === 1, 'Invalid position name was inserted');
        $db = new VenueDatabase();
        (new XmlEventImportService($db))->import($sport + ['eventID_0' => 1, 'eventName_0' => $invalid], ['event' => [(object) []]]);
        verifyVenueName(count($db->writes) === 1, 'Invalid event name was inserted');
        $db = new VenueDatabase();
        (new XmlStatisticImportService($db))->import(['statisticID_0' => 1, 'statisticName_0' => $invalid], ['statistic' => [(object) []]]);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Invalid statistic name reached database');
    }

    foreach ([1, 2, 3] as $failureAt) {
        $db = new VenueDatabase();
        $db->missingIdAt = $failureAt;
        try {
            (new XmlPositionImportService($db))->import($positionPost, $positions);
            throw new LogicException('Expected missing position or sport ID failure');
        } catch (RuntimeException $exception) {
            verifyVenueName($exception->getCode() === 500, 'Wrong missing ID status');
        }
        verifyVenueName(count($db->writes) === $failureAt, 'Import continued after missing ID');
    }

    $db = new VenueDatabase();
    $db->missingIdAt = 1;
    try {
        (new XmlEventImportService($db))->import($sport + ['eventID_0' => 1], ['event' => [(object) ['name' => 'Tor']]]);
        throw new LogicException('Expected missing sport ID failure');
    } catch (RuntimeException $exception) {
        verifyVenueName($exception->getCode() === 500, 'Wrong event sport ID failure status');
    }
    verifyVenueName(count($db->writes) === 1, 'Event import continued after missing sport ID');

    foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
        foreach (['filter_season', 'personAgeGroup_0', 'dbPersonID_0'] as $field) {
            $db = new VenueDatabase();
            $selection = ['personID_0' => 1, $field => $invalid];
            (new XmlPersonImportService($db))->import($selection, $person);
            verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed standalone person selection reached database: ' . $field);

            $db = new VenueDatabase();
            try {
                (new XmlProjectPersonImportService($db))->prepare($selection, $person);
                throw new LogicException('Expected invalid project person selection failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === 400 && $db->writes === [] && $db->lookups === [], 'Malformed project person selection reached database: ' . $field);
            }
        }
    }

    foreach ([false, true] as $project) {
        foreach ([0, '42bad', [], true] as $invalid) {
            $db = new VenueDatabase();
            $db->generatedId = $invalid;
            $selection = ['personID_0' => 1, 'filter_season' => '005'];
            try {
                if ($project) {
                    (new XmlProjectPersonImportService($db))->prepare($selection, $person);
                } else {
                    (new XmlPersonImportService($db))->import($selection, $person);
                }
                throw new LogicException('Expected invalid generated person ID failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === 500 && count($db->writes) === 1 && count($db->lookups) === 1, 'Invalid generated person ID reached seasonal assignment');
            }
        }

        foreach (['0', '001'] as $existingCount) {
            $db = new VenueDatabase();
            $db->generatedId = '0042';
            $db->results = [$existingCount];
            $selection = ['personID_0' => 1, 'filter_season' => '005', 'personAgeGroup_0' => '007'];
            if ($project) {
                $result = (new XmlProjectPersonImportService($db))->prepare($selection, $person);
                verifyVenueName($result['dbPersonID_0'] === 42, 'Generated project person ID was not normalised');
            } else {
                (new XmlPersonImportService($db))->import($selection, $person);
            }
            verifyVenueName($db->writes[0][1]->agegroup_id === 7, 'Zero-padded age group was not normalised');
            verifyVenueName($db->lookups[1][':personId'] === 42 && $db->lookups[1][':seasonId'] === 5, 'Seasonal lookup did not use validated identifiers');
            verifyVenueName(count($db->writes) === ($existingCount === '0' ? 2 : 1), 'Existing seasonal assignment was duplicated or missing assignment skipped');
            if ($existingCount === '0') {
                verifyVenueName($db->writes[1][0] === '#__sportsmanagement_season_person_id' && $db->writes[1][1]->person_id === 42 && $db->writes[1][1]->season_id === 5, 'Seasonal assignment used wrong identifiers');
            }
        }
    }

    // New and selected existing persons share one schema lookup per import.
    $personRows = ['person' => [
        (object) ['id' => 10, 'lastname' => 'Erste', 'firstname' => 'Person', 'picture' => 'images/com_joomleague/person.png', 'short' => ['nested'], 'unknown_column' => 'ignore', 'position_id' => 7],
        (object) ['id' => 11, 'lastname' => 'Zweite', 'firstname' => 'Person', 'picture' => 'images/custom.png', 'short' => null, 'position_id' => 7],
        (object) ['id' => 12, 'lastname' => 'Vorhanden', 'firstname' => 'Person', 'info' => 'Existing information', 'agegroup_id' => 8],
    ], 'position' => [(object) ['id' => 7]]];
    $personSelection = ['personID_0' => 10, 'personID_1' => 11, 'dbPersonID_2' => 42, 'dbPositionID_0' => 77];
    foreach ([false, true] as $project) {
        $db = new VenueDatabase();
        $service = $project ? new XmlProjectPersonImportService($db) : new XmlPersonImportService($db);
        foreach ([true, false] as $hasOptionalColumns) {
            $db->writes = [];
            $db->updates = [];
            $db->lookups = [];
            $db->schemaReads = [];
            $db->excludedColumns = $hasOptionalColumns ? [] : ['picture', 'info', 'agegroup_id'];
            $db->objects = [null, null, (object) ['id' => 42, 'lastname' => 'Vorhanden', 'firstname' => 'Person']];
            $prepared = $project ? $service->prepare($personSelection, $personRows) : $service->import($personSelection, $personRows);
            verifyVenueName(count($db->writes) === 2 && $db->schemaReads === ['#__sportsmanagement_person'], 'Person schema was not reused or refreshed');
            verifyVenueName(count($db->updates) === ($hasOptionalColumns ? 1 : 0), 'Existing person update ignored installed schema');
            if ($hasOptionalColumns) {
                verifyVenueName($db->updates[0][1]->id === 42 && $db->updates[0][1]->agegroup_id === 8 && $db->updates[0][1]->info === 'Existing information', 'Existing person update changed');
                verifyVenueName($db->writes[0][1]->picture === 'images/com_sportsmanagement/person.png', 'Person image normalization changed');
            }
            foreach ($db->writes as [$table, $row]) {
                verifyVenueName($table === '#__sportsmanagement_person'
                    && $row->position_id === ($project ? 77 : 0)
                    && property_exists($row, 'picture') === $hasOptionalColumns
                    && !property_exists($row, 'id')
                    && !property_exists($row, 'unknown_column'), 'Person schema or position mapping changed');
            }
            verifyVenueName(!property_exists($db->writes[0][1], 'short')
                && property_exists($db->writes[1][1], 'short') && $db->writes[1][1]->short === null, 'Nested or null person field filtering changed');
            if ($project) {
                verifyVenueName($prepared['dbPersonID_0'] === 1 && $prepared['dbPersonID_1'] === 2 && $prepared['dbPersonID_2'] === 42, 'Project person conversion mapping changed');
            }
        }
        $db->schemaReads = [];
        $db->writes = [];
        $db->updates = [];
        if ($project) {
            $service->prepare([], $personRows);
        } else {
            $service->import([], $personRows);
        }
        verifyVenueName($db->schemaReads === [] && $db->writes === [] && $db->updates === [], 'Unselected persons triggered schema reads or writes');
    }

    $venueGraph = [
        'playground' => [(object) ['id' => '004', 'name' => 'Stadion', 'club_id' => '007', 'picture' => 'images/com_joomleague/venue.png']],
        'club' => [(object) ['id' => '007', 'name' => 'Verein', 'standard_playground' => '004', 'logo_big' => 'images/com_joomleague/club.png', 'logo_small' => 'images/custom.png']],
        'team' => [(object) ['id' => '009', 'name' => 'Mannschaft', 'club_id' => '007', 'standard_playground' => '004', 'info' => '', 'picture' => 'images/com_joomleague/team.png']],
    ];
    $selection = ['playgroundID_0' => 4, 'clubID_0' => 7, 'teamID_0' => 9, 'sportstype' => '003', 'agegroup_id' => '005', 'admin' => '0062'];
    $db = new VenueDatabase();
    $db->objects = [null, null, (object) ['id' => 1, 'club_id' => 0], null];
    $result = (new XmlProjectVenueTeamImportService($db))->prepare($selection, $venueGraph, '12');
    verifyVenueName(count($db->writes) === 3 && $result['dbPlaygroundID_0'] === 1 && $result['dbClubID_0'] === 2 && $result['dbTeamID_0'] === 3, 'Project venue graph identifiers were not propagated');
    verifyVenueName($db->writes[0][1]->picture === 'images/com_sportsmanagement/venue.png' && $db->writes[1][1]->logo_big === 'images/com_sportsmanagement/club.png' && $db->writes[1][1]->logo_small === 'images/custom.png' && $db->writes[2][1]->picture === 'images/com_sportsmanagement/team.png', 'New master picture paths were not normalized');
    verifyVenueName($db->writes[1][1]->standard_playground === 1 && $db->writes[1][1]->admin === 62, 'Club venue or administrator mapping failed');
    verifyVenueName(count($db->updates) === 1 && $db->updates[0][1]->id === 1 && $db->updates[0][1]->club_id === 2, 'Playground club relationship was not restored');
    verifyVenueName($db->writes[2][1]->club_id === 2 && $db->writes[2][1]->standard_playground === 1 && $db->writes[2][1]->sports_type_id === 3 && $db->writes[2][1]->agegroup_id === 5, 'Team reference mapping failed');

    // Multiple new master records share one installed schema per stage.
    $multiGraph = $venueGraph;
    $multiGraph['playground'][] = (object) ['id' => 14, 'name' => 'Stadion 2', 'club_id' => 17, 'picture' => 'images/com_joomleague/venue2.png'];
    $multiGraph['club'][] = (object) ['id' => 17, 'name' => 'Verein 2', 'standard_playground' => 14, 'logo_big' => 'images/com_joomleague/club2.png'];
    $multiGraph['team'][] = (object) ['id' => 19, 'name' => 'Mannschaft 2', 'club_id' => 17, 'standard_playground' => 14, 'picture' => 'images/com_joomleague/team2.png', 'unknown_field' => 'ignore'];
    $multiSelection = $selection + ['playgroundID_1' => 14, 'clubID_1' => 17, 'teamID_1' => 19];
    $db = new VenueDatabase();
    $service = new XmlProjectVenueTeamImportService($db);
    foreach ([true, false] as $hasMediaColumns) {
        $db->writes = [];
        $db->updates = [];
        $db->lookups = [];
        $db->schemaReads = [];
        $db->excludedColumns = $hasMediaColumns ? [] : ['picture', 'logo_big'];
        $db->objects = [null, null, null, null, (object) ['id' => 1, 'club_id' => 0], (object) ['id' => 2, 'club_id' => 0], null, null];
        $prepared = $service->prepare($multiSelection, $multiGraph, '12');
        verifyVenueName(count($db->writes) === 6 && $db->schemaReads === [
            '#__sportsmanagement_playground', '#__sportsmanagement_club', '#__sportsmanagement_team',
        ], 'Master schema was not reused or refreshed');
        verifyVenueName($prepared['dbPlaygroundID_1'] === 2 && $prepared['dbClubID_1'] === 4 && $prepared['dbTeamID_1'] === 6, 'Cached schema changed prepared master IDs');
        verifyVenueName(count($db->updates) === 2 && $db->updates[1][1]->club_id === 4
            && $db->writes[5][1]->club_id === 4 && $db->writes[5][1]->standard_playground === 2, 'Cached schema changed master relationships');
        foreach ([0, 1, 4, 5] as $index) {
            verifyVenueName(property_exists($db->writes[$index][1], 'picture') === $hasMediaColumns, 'Venue or team schema refresh failed');
        }
        foreach ([2, 3] as $index) {
            verifyVenueName(property_exists($db->writes[$index][1], 'logo_big') === $hasMediaColumns, 'Club schema refresh failed');
        }
        verifyVenueName(!property_exists($db->writes[5][1], 'unknown_field'), 'Unsupported source column reached SQL');
    }
    $db->schemaReads = [];
    $db->writes = [];
    $db->objects = [(object) ['id' => 42, 'name' => 'Existing']];
    $service->prepare(['dbPlaygroundID_0' => 42], $venueGraph, '9');
    verifyVenueName($db->schemaReads === [] && $db->writes === [], 'Existing venue triggered unnecessary schema lookup');

    foreach (['dbPlaygroundID_0', 'dbClubID_0', 'dbTeamID_0', 'admin', 'sportstype', 'agegroup_id'] as $field) {
        foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
            $db = new VenueDatabase();
            try {
                (new XmlProjectVenueTeamImportService($db))->prepare(array_replace($selection, [$field => $invalid]), $venueGraph, '12');
                throw new LogicException('Expected invalid venue graph selection failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === 400 && $db->writes === [] && $db->lookups === [] && $db->updates === [], 'Malformed venue graph selection reached database: ' . $field);
            }
        }
    }

    foreach ([0, '42bad', [], true] as $invalid) {
        $db = new VenueDatabase();
        $db->generatedId = $invalid;
        try {
            (new XmlProjectVenueTeamImportService($db))->prepare($selection, $venueGraph, '12');
            throw new LogicException('Expected invalid generated venue ID failure');
        } catch (RuntimeException $exception) {
            verifyVenueName($exception->getCode() === 500 && count($db->writes) === 1 && $db->updates === [], 'Invalid generated venue ID reached downstream mappings');
        }
    }

    // Standalone master imports reuse metadata for new rows, not across calls.
    $standaloneMulti = [
        'club' => [
            (object) ['id' => 7, 'name' => 'Verein A', 'country' => 'DEU', 'logo_big' => 'images/com_joomleague/a.png', 'short' => ['nested']],
            (object) ['id' => 17, 'name' => 'Verein B', 'country' => 'DEU', 'logo_big' => 'images/custom.png', 'short' => null],
        ],
        'team' => [
            (object) ['id' => 9, 'name' => 'Team A', 'club_id' => 7, 'picture' => 'images/com_joomleague/a.png', 'short' => ['nested']],
            (object) ['id' => 19, 'name' => 'Team B', 'club_id' => 17, 'picture' => 'images/custom.png', 'short' => null],
        ],
        'playground' => [
            (object) ['id' => 4, 'name' => 'Stadion A', 'club_id' => 7, 'picture' => 'images/com_joomleague/a.png', 'short' => ['nested']],
            (object) ['id' => 14, 'name' => 'Stadion B', 'club_id' => 17, 'picture' => 'images/custom.png', 'short' => null],
        ],
    ];
    $combinedMaster = $standaloneMulti;
    unset($combinedMaster['playground']);
    foreach ([
        [XmlClubImportService::class, ['club' => $standaloneMulti['club']], [], ['#__sportsmanagement_club'], 2],
        [XmlPlaygroundImportService::class, ['playground' => $standaloneMulti['playground']], ['playgroundID_0' => 4, 'playgroundID_1' => 14], ['#__sportsmanagement_playground'], 2],
        [XmlTeamImportService::class, $combinedMaster, ['teamID_0' => 9, 'teamID_1' => 19, 'sportstype' => 3, 'agegroup_id' => 5], ['#__sportsmanagement_club', '#__sportsmanagement_team'], 4],
    ] as [$class, $records, $form, $tables, $count]) {
        $db = new VenueDatabase();
        $service = new $class($db);
        foreach ([true, false] as $hasMediaColumns) {
            $db->writes = [];
            $db->lookups = [];
            $db->schemaReads = [];
            $db->excludedColumns = $hasMediaColumns ? [] : ['picture', 'logo_big'];
            $service->import($form, $records);
            verifyVenueName(count($db->writes) === $count && $db->schemaReads === $tables, 'Standalone master schema was not reused or refreshed');
            foreach ($db->writes as $index => [$table, $row]) {
                $mediaField = $table === '#__sportsmanagement_club' ? 'logo_big' : 'picture';
                verifyVenueName(property_exists($row, $mediaField) === $hasMediaColumns
                    && !property_exists($row, 'id'), 'Standalone master schema filter changed');
                $first = $count === 4 ? $index < 2 : $index === 0;
                verifyVenueName($first ? !property_exists($row, 'short') : (property_exists($row, 'short') && $row->short === null), 'Nested or null master field filtering changed');
                if ($hasMediaColumns && $first) {
                    verifyVenueName($row->{$mediaField} === 'images/com_sportsmanagement/a.png', 'Standalone master media conversion changed');
                }
            }
            if ($class === XmlTeamImportService::class) {
                verifyVenueName($db->writes[1][1]->club_id === 1 && $db->writes[3][1]->club_id === 3
                    && $db->writes[3][1]->sports_type_id === 3 && $db->writes[3][1]->agegroup_id === 5, 'Standalone club/team conversion changed');
            }
        }
        $db->writes = [];
        $db->schemaReads = [];
        $service->import([], []);
        verifyVenueName($db->writes === [] && $db->schemaReads === [], 'Empty master import reached schema lookup');
    }

    $standaloneCases = [
        [XmlClubImportService::class, $club, [], ['dbClubID_0', 'admin']],
        [XmlTeamImportService::class, $team, ['teamID_0' => 1], ['dbTeamID_0', 'dbClubID_0', 'admin', 'sportstype', 'agegroup_id']],
        [XmlPlaygroundImportService::class, $venue, ['playgroundID_0' => 1], ['dbPlaygroundID_0']],
    ];
    foreach ($standaloneCases as [$serviceClass, $records, $form, $fields]) {
        foreach ($fields as $field) {
            foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
                $db = new VenueDatabase();
                (new $serviceClass($db))->import(array_replace($form, [$field => $invalid]), $records);
                verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed standalone selection reached database: ' . $field);
            }
        }
    }

    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => 42, 'name' => 'Verein']];
    (new XmlClubImportService($db))->import(['dbClubID_0' => '0042'], $club);
    verifyVenueName($db->writes === [] && $db->lookups === [[':id' => 42]], 'Selected club identifier was not normalised');

    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => 42, 'name' => 'Stadion']];
    (new XmlPlaygroundImportService($db))->import(['dbPlaygroundID_0' => '0042'], $venue);
    verifyVenueName($db->writes === [] && $db->lookups === [[':id' => 42]], 'Selected playground identifier was not normalised');

    // Reusing existing master data must never rewrite its picture or logo.
    foreach ([
        [XmlClubImportService::class, $club, ['dbClubID_0' => 42], (object) ['id' => 42, 'name' => 'Verein']],
        [XmlTeamImportService::class, $team, ['dbTeamID_0' => 42], (object) ['id' => 42, 'name' => 'Mannschaft', 'middle_name' => 'Mannschaft']],
        [XmlPlaygroundImportService::class, $venue, ['dbPlaygroundID_0' => 42], (object) ['id' => 42, 'name' => 'Stadion']],
        [XmlPersonImportService::class, $person, ['dbPersonID_0' => 42], (object) ['id' => 42, 'firstname' => 'Max', 'lastname' => 'Muster', 'nickname' => '', 'birthday' => '2000-01-01']],
    ] as [$class, $records, $form, $existing]) {
        $database = new VenueDatabase();
        $existing->picture = 'images/com_joomleague/existing.png';
        $existing->logo_big = 'images/com_joomleague/existing-club.png';
        $database->objects = [$existing];
        (new $class($database))->import($form, $records);
        verifyVenueName($database->writes === [] && $existing->picture === 'images/com_joomleague/existing.png' && $existing->logo_big === 'images/com_joomleague/existing-club.png', 'Existing master record picture was changed');
        foreach ($database->updates as [$table, $row]) {
            verifyVenueName(!property_exists($row, 'picture') && !property_exists($row, 'logo_big') && !property_exists($row, 'logo_middle') && !property_exists($row, 'logo_small'), 'Existing master record update included a picture field');
        }
    }

    $standaloneGraph = $venueGraph;
    unset($standaloneGraph['playground']);
    $db = new VenueDatabase();
    $db->generatedId = '0042';
    (new XmlTeamImportService($db))->import($selection, $standaloneGraph);
    verifyVenueName(count($db->writes) === 2 && $db->writes[0][0] === '#__sportsmanagement_club' && $db->writes[1][0] === '#__sportsmanagement_team', 'Expected standalone club and team inserts');
    verifyVenueName($db->writes[0][1]->logo_big === 'images/com_sportsmanagement/club.png' && $db->writes[1][1]->picture === 'images/com_sportsmanagement/team.png', 'Combined standalone team/club normalization failed');
    verifyVenueName($db->writes[1][1]->club_id === 42 && $db->writes[1][1]->sports_type_id === 3 && $db->writes[1][1]->agegroup_id === 5, 'Standalone team references were not normalised');
    foreach ([0, '42bad', [], true] as $invalid) {
        $db = new VenueDatabase();
        $db->generatedId = $invalid;
        try {
            (new XmlTeamImportService($db))->import($selection, $standaloneGraph);
            throw new LogicException('Expected invalid generated club ID failure');
        } catch (RuntimeException $exception) {
            verifyVenueName($exception->getCode() === 500 && count($db->writes) === 1 && $db->writes[0][0] === '#__sportsmanagement_club', 'Invalid generated club ID reached team insert');
        }
    }

    $method = new ReflectionMethod(XmlTeamImportService::class, 'buildPlaygroundIdMap');
    foreach (['4bad', [], true, -4] as $invalid) {
        $db = new VenueDatabase();
        $map = $method->invoke(new XmlTeamImportService($db), ['dbPlaygroundID_0' => $invalid, 'playgroundID_0' => 4], $venueGraph);
        verifyVenueName($map === [] && $db->lookups === [], 'Malformed playground selection fell back to name lookup');
    }

    // Each definition import uses fresh schema metadata, shared across its selected new records.
    $definitionPositions = [
        'parentposition' => [(object) ['id' => 80, 'name' => 'Abwehr'], (object) ['id' => 81, 'name' => 'Angriff']],
        'position' => [(object) ['name' => 'Links', 'parent_id' => 80], (object) ['name' => 'Rechts', 'parent_id' => 81]],
    ];
    $definitionEvents = ['event' => [
        (object) ['id' => 9, 'name' => 'Tor', 'icon' => 'images/com_joomleague/goal.png', 'short' => ['nested']],
        (object) ['id' => 10, 'name' => 'Pass', 'icon' => 'images/custom.png', 'short' => 'P'],
    ]];
    $definitionStatistics = ['statistic' => [
        (object) ['name' => 'Tore', 'class' => 'fixture', 'short' => 'T'],
        (object) ['name' => 'Pässe', 'class' => 'fixture', 'short' => 'P'],
    ]];
    foreach ([
        [XmlPositionImportService::class, $definitionPositions, ['sportstype' => 42, 'parentPositionID_0' => 80, 'parentPositionID_1' => 81, 'positionID_0' => 1, 'positionID_1' => 2], '#__sportsmanagement_position', 4, 'published'],
        [XmlEventImportService::class, $definitionEvents, ['sportstype' => 42, 'eventID_0' => 9, 'eventID_1' => 10], '#__sportsmanagement_eventtype', 2, 'icon'],
        [XmlStatisticImportService::class, $definitionStatistics, ['statisticID_0' => 1, 'statisticID_1' => 2], '#__sportsmanagement_statistic', 2, 'short'],
    ] as [$class, $records, $form, $table, $count, $optionalColumn]) {
        $db = new VenueDatabase();
        $service = new $class($db);
        foreach ([true, false] as $hasColumn) {
            $db->writes = [];
            $db->lookups = [];
            $db->schemaReads = [];
            $db->excludedColumns = $hasColumn ? [] : [$optionalColumn];
            $db->objects = $class === XmlStatisticImportService::class ? [] : [(object) ['id' => 42, 'name' => 'Football']];
            $service->import($form, $records);
            verifyVenueName(count($db->writes) === $count && $db->schemaReads === [$table], 'Definition schema metadata was not reused or refreshed');
            foreach ($db->writes as [$destination, $row]) {
                verifyVenueName($destination === $table && property_exists($row, $optionalColumn) === $hasColumn, 'Definition schema filter changed');
                verifyVenueName(!property_exists($row, 'id'), 'Foreign definition ID reached SQL');
            }
            if ($class === XmlPositionImportService::class) {
                verifyVenueName($db->writes[2][1]->parent_id === 1 && $db->writes[3][1]->parent_id === 2
                    && $db->writes[3][1]->sports_type_id === 42, 'Position hierarchy or sport mapping changed');
            } elseif ($class === XmlEventImportService::class) {
                verifyVenueName(!property_exists($db->writes[0][1], 'short') && $db->writes[1][1]->short === 'P'
                    && $db->writes[1][1]->sports_type_id === 42, 'Nested event field or sport mapping changed');
                if ($hasColumn) {
                    verifyVenueName($db->writes[0][1]->icon === 'images/com_sportsmanagement/goal.png', 'Event icon conversion changed');
                }
            }
        }
        $db->schemaReads = [];
        $db->writes = [];
        $db->objects = $class === XmlStatisticImportService::class ? [] : [(object) ['id' => 42, 'name' => 'Football']];
        $service->import($class === XmlStatisticImportService::class ? [] : ['sportstype' => 42], $records);
        verifyVenueName($db->schemaReads === [] && $db->writes === [], 'Unselected definitions reached schema lookup');
    }

    $db = new VenueDatabase();
    $service = new XmlPositionImportService($db);
    $db->objects = [(object) ['id' => 42, 'name' => 'Football']];
    $prepared = $service->prepareProjectParents(['sportstype' => 42, 'parentPositionID_0' => 80, 'parentPositionID_1' => 81], $definitionPositions);
    verifyVenueName($prepared['dbParentPositionID_0'] === 1 && $prepared['dbParentPositionID_1'] === 2 && $db->schemaReads === ['#__sportsmanagement_position'], 'Project parent preparation failed');
    $db->schemaReads = [];
    $db->excludedColumns = ['published'];
    $db->objects = [(object) ['id' => 42, 'name' => 'Football'], (object) ['id' => 1], (object) ['id' => 2]];
    $prepared = $service->prepareProjectPositions($prepared + ['positionID_0' => 1, 'positionID_1' => 2], $definitionPositions);
    verifyVenueName($prepared['dbPositionID_0'] === 3 && $prepared['dbPositionID_1'] === 4
        && $db->schemaReads === ['#__sportsmanagement_position'] && !property_exists($db->writes[3][1], 'published'), 'Project child preparation did not refresh schema');

    // Multiple source parents may map to the same verified destination.
    $db = new VenueDatabase();
    $service = new XmlPositionImportService($db);
    $parentRows = ['parentposition' => [], 'position' => []];
    $parentSelection = ['sportstype' => 42];
    for ($i = 0; $i < 100; ++$i) {
        $parentRows['parentposition'][] = (object) ['id' => 1000 + $i];
        $parentSelection['dbParentPositionID_' . $i] = 17 + ($i % 5);
    }
    $db->objects = [(object) ['id' => 42, 'name' => 'Football']];
    for ($i = 17; $i < 22; ++$i) {
        $db->objects[] = (object) ['id' => $i];
    }
    $service->prepareProjectPositions($parentSelection, $parentRows);
    verifyVenueName(count($db->lookups) === 6 && $db->schemaReads === [] && $db->writes === [], 'Repeated parent references caused extra queries or writes');
    verifyVenueName(array_slice($db->lookups, 1) === array_map(static fn (int $id): array => [':criterion0' => $id], range(17, 21)), 'Distinct parent lookup IDs changed');

    // Confirm that both source IDs still map to the shared destination.
    $db->lookups = [];
    $db->objects = [(object) ['id' => 42, 'name' => 'Football'], (object) ['id' => 17], null, null];
    $sharedRows = [
        'parentposition' => [(object) ['id' => 100], (object) ['id' => 101]],
        'position' => [(object) ['name' => 'First', 'parent_id' => 100], (object) ['name' => 'Second', 'parent_id' => 101]],
    ];
    $sharedPost = ['sportstype' => 42, 'dbParentPositionID_0' => 17, 'dbParentPositionID_1' => 17, 'positionID_0' => 1, 'positionID_1' => 1];
    $result = $service->prepareProjectPositions($sharedPost, $sharedRows);
    verifyVenueName(count($db->lookups) === 4 && count($db->writes) === 2 && $result['dbPositionID_0'] === 1 && $result['dbPositionID_1'] === 2, 'Shared parent mapping failed');
    verifyVenueName($db->writes[0][1]->parent_id === 17 && $db->writes[1][1]->parent_id === 17, 'Shared parent mapping lost source identity');

    // The next invocation must verify the destination again.
    $db->writes = [];
    $db->lookups = [];
    $db->objects = [(object) ['id' => 42, 'name' => 'Football'], null];
    try {
        $service->prepareProjectPositions($sharedPost, $sharedRows);
        throw new LogicException('Expected missing prepared parent failure');
    } catch (RuntimeException $exception) {
        verifyVenueName($exception->getCode() === 404 && $exception->getMessage() === 'Prepared parent position was not found.', 'Missing parent error changed');
    }
    verifyVenueName(count($db->lookups) === 2 && $db->writes === [], 'Parent verification leaked across imports');

    $eventData = ['event' => [(object) ['name' => 'Tor', 'icon' => 'images/com_joomleague/goal.png']]];
    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => 42, 'name' => 'Football'], null];
    (new XmlEventImportService($db))->import(['sportstype' => 42, 'eventID_0' => 1], $eventData);
    verifyVenueName(count($db->writes) === 1 && $db->writes[0][0] === '#__sportsmanagement_eventtype' && $db->writes[0][1]->icon === 'images/com_sportsmanagement/goal.png', 'New event icon not normalized');
    $statisticData = ['statistic' => [(object) ['name' => 'Pässe', 'class' => 'fixture']]];
    foreach (['7bad', [], true, -7, str_repeat('9', 40)] as $invalid) {
        foreach ([[XmlEventImportService::class, $eventData], [XmlPositionImportService::class, $positions]] as [$serviceClass, $records]) {
            $db = new VenueDatabase();
            try {
                (new $serviceClass($db))->import(['sportstype' => $invalid, 'sportstypeNew' => 'Football'], $records);
                throw new LogicException('Expected malformed sport type failure');
            } catch (RuntimeException $exception) {
                verifyVenueName($exception->getCode() === 400 && $db->writes === [] && $db->lookups === [], 'Malformed sport type reached database');
            }
        }

        $db = new VenueDatabase();
        (new XmlEventImportService($db))->import($sport + ['eventID_0' => 1, 'dbEventID_0' => $invalid], $eventData);
        verifyVenueName(count($db->writes) === 1 && count($db->lookups) === 1, 'Malformed event ID reached event lookup or insert');

        $db = new VenueDatabase();
        (new XmlStatisticImportService($db))->import(['statisticID_0' => 1, 'dbStatisticID_0' => $invalid], $statisticData);
        verifyVenueName($db->writes === [] && $db->lookups === [], 'Malformed statistic ID reached database');

        $db = new VenueDatabase();
        (new XmlPositionImportService($db))->import($positionPost + ['dbPositionID_0' => $invalid], $positions);
        verifyVenueName(count($db->writes) === 2, 'Malformed child position ID reached insert');
    }

    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => '0042', 'name' => 'Pässe', 'class' => 'fixture']];
    (new XmlStatisticImportService($db))->import(['dbStatisticID_0' => '0042'], $statisticData);
    verifyVenueName($db->writes === [] && $db->lookups === [[':id' => 42]], 'Selected statistic ID was not normalised');

    $db = new VenueDatabase();
    $db->objects = [(object) ['id' => '0042', 'name' => 'Football'], (object) ['id' => '0043', 'name' => 'Tor']];
    (new XmlEventImportService($db))->import(['sportstype' => '0042', 'dbEventID_0' => '0043'], $eventData);
    verifyVenueName($db->writes === [] && $db->lookups === [[':id' => 42], [':id' => 43]], 'Selected sport or event ID was not normalised');

    foreach ([null, 0, '42bad', true, 43, '0042'] as $found) {
        $db = new VenueDatabase();
        $db->results = [$found];
        $map = $method->invoke(new XmlTeamImportService($db), ['dbPlaygroundID_0' => '0042'], $venueGraph);
        verifyVenueName($map === ($found === '0042' ? [4 => 42] : []), 'Unverified playground ID entered mapping');
        verifyVenueName($db->lookups === [[':id' => 42]] && $db->writes === [], 'Playground existence lookup used wrong scope');
    }

    // Large standalone person imports retain all seasonal assignments and existing-person notices.
    $db = new VenueDatabase();
    $service = new XmlPersonImportService($db);
    $graph = ['person' => []];
    $post = ['filter_season' => 5];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['person'][] = (object) ['id' => $id, 'firstname' => 'Max', 'lastname' => 'Person ' . $id];
        $post['personID_' . ($id - 1)] = $id;
    }
    $graph['person'][] = (object) ['id' => 1003, 'firstname' => 'Existing', 'lastname' => 'Person'];
    $post['dbPersonID_1002'] = 9999;
    $db->objects = array_merge(array_fill(0, 1002, null), [(object) ['id' => 9999, 'firstname' => 'Existing', 'lastname' => 'Person']]);
    $db->results = array_merge(array_fill(0, 1002, 0), [1]);
    $report = $service->import($post, $graph);
    $message = $report['Importing person data:'];
    verifyVenueName(count($db->writes) === 2004 && count($db->updates) === 1, 'Person report limit affected inserts or existing updates');
    verifyVenueName(substr_count($message, 'Created new person data:') === 1000 && str_contains($message, 'Additional created person: </span><strong>2</strong>'), 'Person report summary incorrect');
    verifyVenueName(str_contains($message, 'Using existing person data: </span><strong>Person, Existing'), 'Existing person notice lost');
    for ($index = 0; $index < 1002; ++$index) {
        [$personTable, $personRow] = $db->writes[$index * 2];
        [$seasonTable, $seasonRow] = $db->writes[$index * 2 + 1];
        verifyVenueName($personTable === '#__sportsmanagement_person' && $personRow->lastname === 'Person ' . ($index + 1), 'Person record changed');
        verifyVenueName($seasonTable === '#__sportsmanagement_season_person_id' && $seasonRow->person_id === $index * 2 + 1 && $seasonRow->season_id === 5, 'Person seasonal relation changed');
    }
    $report = $service->import(['personID_0' => 1], ['person' => [$graph['person'][0]]]);
    verifyVenueName(substr_count($report['Importing person data:'], 'Created new person data:') === 1 && !str_contains($report['Importing person data:'], 'Additional created'), 'Person report state leaked');

    // Standalone club and venue reports retain all writes and existing-record notices.
    foreach ([
        [XmlClubImportService::class, 'club', 'Club'],
        [XmlPlaygroundImportService::class, 'playground', 'Playground'],
    ] as [$class, $collection, $field]) {
        $db = new VenueDatabase();
        $service = new $class($db);
        $graph = [$collection => []];
        $post = [];
        for ($id = 1; $id <= 1002; ++$id) {
            $graph[$collection][] = (object) ['id' => $id, 'name' => $field . ' ' . $id, 'country' => 'DEU'];
            $post[$collection . 'ID_' . ($id - 1)] = $id;
        }
        $graph[$collection][] = (object) ['id' => 1003, 'name' => 'Existing'];
        $post['db' . $field . 'ID_1002'] = 9999;
        $db->objects = array_merge(array_fill(0, 1002, null), [(object) ['id' => 9999, 'name' => 'Existing']]);
        $report = $service->import($post, $graph);
        $message = $report['Importing ' . $collection . ' data:'];
        verifyVenueName(count($db->writes) === 1002, 'Master report limit affected inserts');
        verifyVenueName(substr_count($message, 'Created new ' . $collection . ' data:') === 1000 && str_contains($message, 'Additional created ' . $collection . ': </span><strong>2</strong>'), 'Master report summary incorrect');
        verifyVenueName(str_contains($message, 'Using existing ' . $collection . ' data: </span><strong>Existing'), 'Existing master record notice lost');
        verifyVenueName($db->writes[1001][0] === '#__sportsmanagement_' . $collection && $db->writes[1001][1]->name === $field . ' 1002', 'Late master record changed');
        $report = $service->import([$collection . 'ID_0' => 1], [$collection => [$graph[$collection][0]]]);
        verifyVenueName(substr_count(implode('', $report), 'Created new ') === 1 && !str_contains(implode('', $report), 'Additional created'), 'Master report state leaked');
    }

    // Combined team imports count new clubs and teams separately while keeping club IDs.
    $db = new VenueDatabase();
    $service = new XmlTeamImportService($db);
    $graph = ['team' => [], 'club' => []];
    $post = [];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['team'][] = (object) ['id' => $id, 'name' => 'Team ' . $id, 'club_id' => $id];
        $post['teamID_' . ($id - 1)] = $id;
        $post['clubName_' . ($id - 1)] = 'Club ' . $id;
        $post['clubCountry_' . ($id - 1)] = 'DEU';
    }
    $graph['team'][] = (object) ['id' => 1003, 'name' => 'Existing team', 'club_id' => 1003];
    $post['dbClubID_1002'] = 9998;
    $post['dbTeamID_1002'] = 9999;
    $db->objects = array_merge(array_fill(0, 2004, null), [(object) ['id' => 9998, 'name' => 'Existing club'], (object) ['id' => 9999, 'name' => 'Existing team', 'middle_name' => 'Existing team']]);
    $report = $service->import($post, $graph);
    verifyVenueName(count($db->writes) === 2004, 'Combined report limit affected inserts');
    foreach (['club', 'team'] as $label) {
        $message = $report['Importing ' . $label . ' data:'];
        verifyVenueName(substr_count($message, 'Created new ' . $label . ' data:') === 1000 && str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Combined import summary incorrect');
        verifyVenueName(str_contains($message, 'Using existing ' . $label . ' data:'), 'Combined existing-record notice lost');
    }
    for ($index = 0; $index < 1002; ++$index) {
        verifyVenueName($db->writes[$index * 2][0] === '#__sportsmanagement_club' && $db->writes[$index * 2 + 1][0] === '#__sportsmanagement_team' && $db->writes[$index * 2 + 1][1]->club_id === $index * 2 + 1, 'Combined import club mapping changed');
    }
    $report = $service->import(['teamID_0' => 1, 'clubName_0' => 'Club 1'], ['team' => [$graph['team'][0]]]);
    verifyVenueName(substr_count(implode('', $report), 'Created new ') === 2 && !str_contains(implode('', $report), 'Additional created'), 'Combined report state leaked');

    // Large position hierarchies preserve all parent mappings after report truncation.
    $db = new VenueDatabase();
    $service = new XmlPositionImportService($db);
    $graph = ['parentposition' => [], 'position' => []];
    $post = ['sportstype' => 42];
    for ($id = 1; $id <= 1002; ++$id) {
        $graph['parentposition'][] = (object) ['id' => $id, 'name' => 'Parent ' . $id];
        $graph['position'][] = (object) ['id' => $id, 'name' => 'Position ' . $id, 'parent_id' => $id];
        $post['parentPositionID_' . ($id - 1)] = $id;
        $post['positionID_' . ($id - 1)] = $id;
    }
    $graph['parentposition'][] = (object) ['id' => 1003, 'name' => 'Existing parent'];
    $graph['position'][] = (object) ['id' => 1003, 'name' => 'Existing position'];
    $post['dbParentPositionID_1002'] = 9998;
    $post['dbPositionID_1002'] = 9999;
    $db->objects = array_merge([(object) ['id' => 42, 'name' => 'Football']], array_fill(0, 1002, null), [(object) ['id' => 9998, 'name' => 'Existing parent']], array_fill(0, 1002, null), [(object) ['id' => 9999, 'name' => 'Existing position']]);
    $report = $service->import($post, $graph);
    verifyVenueName(count($db->writes) === 2004, 'Position report limit affected inserts');
    foreach (['parent-position', 'position'] as $label) {
        $message = $report['Importing ' . $label . ' data:'];
        verifyVenueName(substr_count($message, 'Created new ' . $label . ' data:') === 1000 && str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Position report summary incorrect');
        verifyVenueName(str_contains($message, 'Using existing ' . $label . ' data:'), 'Existing position notice lost');
    }
    for ($index = 0; $index < 1002; ++$index) {
        verifyVenueName($db->writes[$index][1]->parent_id === 0 && $db->writes[1002 + $index][1]->parent_id === $index + 1 && $db->writes[1002 + $index][1]->sports_type_id === 42, 'Position hierarchy or sport changed');
    }
    $db->objects = [(object) ['id' => 42, 'name' => 'Football'], null];
    $report = $service->import(['sportstype' => 42, 'parentPositionID_0' => 1], ['parentposition' => [$graph['parentposition'][0]]]);
    verifyVenueName(substr_count($report['Importing parent-position data:'], 'Created new parent-position data:') === 1 && !str_contains($report['Importing parent-position data:'], 'Additional created'), 'Position report state leaked');

    // Event and statistic definitions preserve all writes and existing notices.
    foreach ([
        [XmlEventImportService::class, 'event', 'Event', 'eventtype'],
        [XmlStatisticImportService::class, 'statistic', 'Statistic', 'statistic'],
    ] as [$class, $collection, $field, $label]) {
        $db = new VenueDatabase();
        $service = new $class($db);
        $graph = [$collection => []];
        $post = ['sportstype' => 42];
        for ($id = 1; $id <= 1002; ++$id) {
            $graph[$collection][] = (object) ['id' => $id, 'name' => $field . ' ' . $id, 'class' => 'fixture'];
            $post[$collection . 'ID_' . ($id - 1)] = $id;
        }
        $graph[$collection][] = (object) ['id' => 1003, 'name' => 'Existing'];
        $post['db' . $field . 'ID_1002'] = 9999;
        $db->objects = array_merge($collection === 'event' ? [(object) ['id' => 42, 'name' => 'Football']] : [], array_fill(0, 1002, null), [(object) ['id' => 9999, 'name' => 'Existing']]);
        $report = $service->import($post, $graph);
        $message = $report['Importing ' . $collection . ' data:'];
        verifyVenueName(count($db->writes) === 1002, 'Definition report limit affected inserts');
        verifyVenueName(substr_count($message, 'Created new ' . $label . ' data:') === 1000 && str_contains($message, 'Additional created ' . $label . ': </span><strong>2</strong>'), 'Definition summary incorrect');
        verifyVenueName(str_contains($message, 'Using existing ' . $collection . ' data:'), 'Existing definition notice lost');
        verifyVenueName($db->writes[1001][0] === '#__sportsmanagement_' . $label && $db->writes[1001][1]->name === $field . ' 1002', 'Late definition changed');
        if ($collection === 'event') {
            verifyVenueName($db->writes[1001][1]->sports_type_id === 42, 'Event sport mapping changed');
        } else {
            verifyVenueName($db->writes[1001][1]->class === 'fixture', 'Statistic class changed');
        }
        $db->objects = $collection === 'event' ? [(object) ['id' => 42, 'name' => 'Football'], null] : [];
        $report = $service->import(['sportstype' => 42, $collection . 'ID_0' => 1], [$collection => [$graph[$collection][0]]]);
        verifyVenueName(substr_count($report['Importing ' . $collection . ' data:'], 'Created new ' . $label . ' data:') === 1 && !str_contains($report['Importing ' . $collection . ' data:'], 'Additional created'), 'Definition report state leaked');
    }

    echo "XML import name and reference regression: OK\n";
}
