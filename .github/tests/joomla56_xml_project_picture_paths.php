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
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlProjectContinuationService;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlImportIdentifier.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/XmlProjectContinuationService.php';

    final class PictureQuery
    {
        public string $table;
        public string $assignment;
        public string $condition;

        /** Capture the update target. */
        public function update(string $table): self
        {
            $this->table = $table;
            return $this;
        }

        /** Capture the path replacement expression. */
        public function set(string $assignment): self
        {
            $this->assignment = $assignment;
            return $this;
        }

        /** Capture the restriction on affected paths. */
        public function where(string $condition): self
        {
            $this->condition = $condition;
            return $this;
        }
    }

    final class PictureDatabase implements DatabaseInterface
    {
        public array $executed = [];
        public array $updates = [];
        public array $inspected = [];
        public int $failAt = 0;
        public ?Throwable $failure = null;
        private PictureQuery $query;

        /** Expose only selected columns to verify missing-column handling. */
        public function getTableColumns(string $table): array
        {
            $this->inspected[] = $table;
            return match ($table) {
                '#__sportsmanagement_person', '#__sportsmanagement_team' => ['picture' => 'varchar'],
                '#__sportsmanagement_club' => ['logo_big' => 'varchar', 'logo_small' => 'varchar'],
                default => [],
            };
        }

        /** Quote a fixture identifier. */
        public function quoteName(string $name): string { return chr(96) . $name . chr(96); }

        /** Quote a fixture string literal. */
        public function quote(string $value): string { return "'" . $value . "'"; }

        /** Create a fresh query for each available column. */
        public function createQuery(): PictureQuery { return new PictureQuery(); }

        /** Retain the query about to be executed. */
        public function setQuery(PictureQuery $query): void { $this->query = $query; }

        /** Capture a project update without touching a real database. */
        public function updateObject(string $table, object $row, string $key): bool
        {
            $this->updates[] = [$table, clone $row, $key];
            return true;
        }

        /** Record each write and optionally simulate a failed execution. */
        public function execute(): bool
        {
            $this->executed[] = $this->query;
            if (count($this->executed) === $this->failAt) {
                if ($this->failure !== null) {
                    throw $this->failure;
                }
                return false;
            }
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

    $method = new ReflectionMethod(XmlProjectContinuationService::class, 'normalisePicturePaths');
    $database = new PictureDatabase();
    $method->invoke(new XmlProjectContinuationService($database));
    verifyPicture(count($database->inspected) === 14, 'Not all configured fields inspected');
    verifyPicture(count($database->executed) === 4, 'Missing columns were not skipped');
    foreach ($database->executed as $query) {
        verifyPicture(str_contains($query->assignment, "REPLACE("), 'Missing replacement');
        verifyPicture(str_contains($query->assignment, "'com_joomleague', 'com_sportsmanagement'"), 'Incorrect replacement');
        verifyPicture(str_contains($query->condition, "LIKE '%com_joomleague%'"), 'Unrestricted update');
    }

    foreach ([1, 2, 4] as $failAt) {
        $database = new PictureDatabase();
        $database->failAt = $failAt;
        try {
            $method->invoke(new XmlProjectContinuationService($database));
            throw new LogicException('False execution result was ignored');
        } catch (RuntimeException $exception) {
            verifyPicture($exception->getCode() === 500, 'Unexpected failure status');
            verifyPicture(count($database->executed) === $failAt, 'Writes continued after failure');
        }
    }

    $database = new PictureDatabase();
    $database->failAt = 2;
    $database->failure = new RuntimeException('Simulated driver exception');
    try {
        $method->invoke(new XmlProjectContinuationService($database));
        throw new LogicException('Driver exception was ignored');
    } catch (RuntimeException $exception) {
        verifyPicture($exception === $database->failure, 'Original driver exception was replaced');
        verifyPicture(count($database->executed) === 2, 'Writes continued after exception');
    }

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
