<?php
/**
 * Regression test for native XML project picture path updates.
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
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectContinuationService;
    use Joomla\Database\DatabaseInterface;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectFinalizerService;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectStructureImportService;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportSuccessReport.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPicturePath.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportFieldFilter.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportPositionRoleValidator.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectContinuationService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectFinalizerService.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectStructureImportService.php';

    final class PictureQuery
    {
        /** Accept the lookup projection. */
        public function select(string|array $fields): self { return $this; }
        /** Accept the seasonal relation table. */
        public function from(string $table): self { return $this; }
        /** Accept the bound lookup condition. */
        public function where(string $condition): self { return $this; }
        /** Accept deterministic role ordering. */
        public function order(string $field): self { return $this; }
        /** Accept a bound lookup identifier. */
        public function bind(string $key, mixed $value, string $type): self { return $this; }
    }

    final class PictureDatabase implements DatabaseInterface
    {
        public array $inserts = [];
        public array $updates = [];
        public mixed $result = null;

        /** Expose the picture and required relation columns. */
        public function getTableColumns(string $table): array
        {
            return array_fill_keys(['id', 'picture', 'trikot_home', 'trikot_away', 'person_id', 'season_id', 'team_id', 'project_id', 'persontype', 'position_id', 'project_position_id', 'published', 'jerseynumber', 'admin', 'division_id', 'standard_playground'], 'varchar');
        }

        /** Quote a fixture identifier. */
        public function quoteName(string $name): string { return $name; }
        /** Create a fresh lookup query. */
        public function createQuery(): PictureQuery { return new PictureQuery(); }
        /** Accept a lookup query and limit. */
        public function setQuery(PictureQuery $query, int $offset = 0, int $limit = 0): void {}
        /** Return the scripted existing seasonal ID. */
        public function loadResult(): mixed { return $this->result; }
        /** Capture inserted records for verification. */
        public function insertObject(string $table, object $row): bool
        {
            $this->inserts[] = [$table, clone $row];
            return true;
        }
        /** Return the scripted generated ID. */
        public function insertid(): int { return 42; }
        /** Capture any record update for verification. */
        public function updateObject(string $table, object $row, string $key): bool
        {
            $this->updates[] = [$table, clone $row, $key];
            return true;
        }
    }

    /** Fail with a descriptive message when an expected invariant is violated. */
    function verifyPicture(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    verifyPicture(!method_exists(XmlProjectContinuationService::class, 'normalisePicturePaths'), 'Post-import picture normalization still exists');

    $helper = \Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportPicturePath::class;
    foreach (['' => '', 'images/custom.png' => 'images/custom.png', 'images/com_joomleague/a.png' => 'images/com_sportsmanagement/a.png', 'images/com_sportsmanagement/a.png' => 'images/com_sportsmanagement/a.png'] as $input => $expected) {
        verifyPicture($helper::normalise($input) === $expected, 'Incorrect shared picture path normalization');
    }
    $record = (object) ['picture' => 'images/com_joomleague/a.png', 'icon' => null, 'logo_big' => ['nested'], 'note' => 'com_joomleague'];
    $helper::normaliseFields($record, ['picture', 'icon', 'logo_big', 'missing']);
    verifyPicture($record->picture === 'images/com_sportsmanagement/a.png' && $record->icon === null && $record->logo_big === ['nested'] && !property_exists($record, 'missing') && $record->note === 'com_joomleague', 'Shared picture helper modified unsupported fields');

    $oldPath = 'images/com_joomleague/team.png';
    $newPath = 'images/com_sportsmanagement/team.png';
    foreach ([
        [XmlProjectFinalizerService::class, 'resolveSeasonPerson', [7, 5, 3, $oldPath, 0]],
        [XmlProjectFinalizerService::class, 'resolveSeasonTeamPerson', [(object) ['picture' => $oldPath], 7, 5, 9, 1, 0, 0]],
        [XmlProjectFinalizerService::class, 'resolveSeasonTeamPerson', [(object) ['picture' => $oldPath], 7, 5, 9, 2, 0, 0]],
        [XmlProjectStructureImportService::class, 'resolveSeasonTeam', [9, 5, $oldPath]],
    ] as [$class, $name, $args]) {
        $database = new PictureDatabase();
        $method = new ReflectionMethod($class, $name);
        verifyPicture($method->invokeArgs(new $class($database), $args) === 42, 'New seasonal ID not returned');
        verifyPicture(count($database->inserts) === 1 && $database->inserts[0][1]->picture === $newPath && $database->updates === [], 'New seasonal picture was not normalized');
        $database = new PictureDatabase();
        $database->result = '0041';
        verifyPicture($method->invokeArgs(new $class($database), $args) === 41 && $database->inserts === [] && $database->updates === [], 'Existing seasonal picture was modified');
    }

    $database = new PictureDatabase();
    $database->result = 41;
    $method = new ReflectionMethod(XmlProjectStructureImportService::class, 'importProjectTeams');
    $result = $method->invoke(new XmlProjectStructureImportService($database), [
        'projectteam' => [(object) ['id' => 6, 'team_id' => 9, 'picture' => $oldPath, 'trikot_home' => $oldPath, 'trikot_away' => 'images/custom.png']],
    ], 3, 5, 62, 'NEW', [9 => 19], [], []);
    verifyPicture(count($database->inserts) === 1 && $result['map'] === [6 => 42], 'Project team insert failed');
    $row = $database->inserts[0][1];
    verifyPicture($row->picture === $newPath && $row->trikot_home === $newPath && $row->trikot_away === 'images/custom.png', 'Project team picture or kit normalization incorrect');

    $database = new PictureDatabase();
    $method = new ReflectionMethod(XmlProjectStructureImportService::class, 'importProjectReferees');
    $result = $method->invoke(new XmlProjectStructureImportService($database), [
        'projectreferee' => [(object) ['id' => 6, 'person_id' => 7, 'picture' => $oldPath]],
    ], 3, [7 => 17], []);
    verifyPicture(count($database->inserts) === 1 && $database->inserts[0][1]->picture === $newPath && $result['map'] === [6 => 42], 'Project referee picture normalization failed');

    $database = new PictureDatabase();
    $service = new XmlProjectContinuationService($database);
    $map = new ReflectionMethod(XmlProjectContinuationService::class, 'preparedOldIdMap');
    $parsed = ['team' => [
        (object) ['id' => '007'],
        (object) ['id' => '8bad'],
        (object) ['id' => 9],
        (object) ['id' => 10],
        (object) ['id' => 11],
    ]];
    $post = ['dbTeamID_0' => '0021', 'dbTeamID_1' => 22, 'dbTeamID_2' => '23bad', 'dbTeamID_3' => true, 'dbTeamID_4' => 25];
    verifyPicture($map->invoke($service, $post, $parsed, 'team', 'dbTeamID_') === [7 => 21, 11 => 25], 'Invalid prepared identifiers reached conversion map');

    $favorite = new ReflectionMethod(XmlProjectContinuationService::class, 'updateFavoriteTeams');
    $favorite->invoke($service, 3, ['project' => (object) ['fav_team' => '007, 7,8bad,9,10,11,0,-1']], [7 => '0021', 8 => 22, 9 => '23bad', 10 => true, 11 => 25]);
    verifyPicture(count($database->updates) === 1, 'Expected one project update');
    [$table, $row, $key] = $database->updates[0];
    verifyPicture($table === '#__sportsmanagement_project' && $key === 'id' && $row->id === 3 && $row->fav_team === '21,25', 'Favorite mapping accepted malformed or duplicate identifiers');

    echo "XML project picture path regression: OK\n";
}
