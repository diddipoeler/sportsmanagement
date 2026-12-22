<?php
/**
 * Native project-scoped read service for historical result presentation.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class MatchPresentationReader
{
    /** Retain one authorised connection for all reads in a presentation operation. */
    public function __construct(private DatabaseInterface $database) {}

    /**
     * Resolve the native frontend connection with a validated database mode.
     * @param CMSApplicationInterface $app Active site request.
     * @param int|null $databaseMode Explicit mode from a native view, or null for the validated request.
     * @return self Reader bound to the authorised connection.
     */
    public static function forApplication(CMSApplicationInterface $app, ?int $databaseMode = null): self
    {
        if (!$app->isClient('site')) {
            throw new \RuntimeException('SportsManagement match presentation requires the active site application.', 500);
        }
        $database = Factory::getContainer()->get(DatabaseInterface::class);
        return new self(SportsManagementDatabaseResolver::resolve(
            $database, $databaseMode === null ? SiteModelFactory::requestDatabaseMode($app) : ($databaseMode === 1 ? 1 : 0)
        ));
    }

    /**
     * Accept a positive decimal ID, optionally with a canonical Joomla alias.
     * @param mixed $raw Raw request or stored identifier.
     * @param bool $allowSlug Allow a complete ID:alias reference for route input.
     * @return int Positive ID, or zero for missing or malformed input.
     */
    public static function id(mixed $raw, bool $allowSlug = false): int
    {
        if (is_int($raw)) {
            return max(0, $raw);
        }

        if (!is_string($raw) || strlen($raw) > 256) {
            return 0;
        }

        $pattern = $allowSlug
            ? '/^([0-9]+)(?::[\p{L}\p{M}\p{N}._~-]*)?$/uD'
            : '/^([0-9]+)$/D';
        if (preg_match($pattern, $raw, $matches) !== 1) {
            return 0;
        }

        $digits = ltrim($matches[1], '0');
        $id = filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Construct a canonical route reference from validated stored values.
     * @param int $id Record identifier.
     * @param mixed $alias Optional stored alias.
     * @return string Numeric ID plus safe alias, or an empty reference.
     */
    public static function slug(int $id, mixed $alias): string
    {
        if ($id <= 0) {
            return '';
        }

        return (string) $id . (is_string($alias) && strlen($alias) <= 254
            && preg_match('/^[\p{L}\p{M}\p{N}._~-]+$/uD', $alias) === 1 ? ':' . $alias : '');
    }

    /** Fetch the route metadata of a project. @return object|null Project record. */
    public function project(int $id): ?object
    {
        return $this->record('#__sportsmanagement_project', ['id', 'alias'], $id);
    }

    /** Read a round only within the selected project. @return object|null Round record. */
    public function round(int $projectId, int $id): ?object
    {
        return $this->record('#__sportsmanagement_round',
            ['id', 'alias', 'name', 'round_date_first', 'round_date_last'], $id, $projectId);
    }

    /** Read a division only within the selected project. @return object|null Division record. */
    public function division(int $projectId, int $id): ?object
    {
        return $this->record('#__sportsmanagement_division',
            ['id', 'alias', 'name', 'shortname'], $id, $projectId);
    }

    /** Read the display fields of a valid playground. @return object|null Playground record. */
    public function playground(int $id): ?object
    {
        return $this->record('#__sportsmanagement_playground',
            ['id', 'alias', 'name', 'short_name', 'address', 'zipcode', 'city'], $id);
    }

    /**
     * Resolve a project team's normal venue, falling back to its club venue.
     * Binds both the project and project-team IDs and does not consult the
     * historical mutable static team cache across source databases.
     * @param int $projectId Selected project.
     * @param int $projectTeamId Home project-team assignment.
     * @return int Valid normal venue ID, or zero when absent.
     */
    public function standardPlayground(int $projectId, int $projectTeamId): int
    {
        if ($projectId <= 0 || $projectTeamId <= 0) {
            return 0;
        }

        $db = $this->database;
        try {
            $query = $db->createQuery()
                ->select([
                    $db->quoteName('pt.standard_playground', 'project_playground'),
                    $db->quoteName('c.standard_playground', 'club_playground'),
                ])
                ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't')
                    . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
                ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c')
                    . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id'))
                ->where($db->quoteName('pt.id') . ' = :presentationId')
                ->where($db->quoteName('pt.project_id') . ' = :presentationProject')
                ->bind(':presentationId', $projectTeamId, ParameterType::INTEGER)
                ->bind(':presentationProject', $projectId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            $record = $db->loadObject();

            return self::id($record->project_playground ?? null) ?: self::id($record->club_playground ?? null);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Read narrow, internal presentation columns with bound numeric keys.
     * Null is used for an absent, invalid or unavailable optional record.
     * @param string $table Internal component table name.
     * @param array $columns Internal presentation column names.
     * @param int $id Record key.
     * @param int|null $projectId Required owner for project-scoped records.
     * @return object|null Matching presentation record.
     */
    private function record(string $table, array $columns, int $id, ?int $projectId = null): ?object
    {
        if ($id <= 0 || ($projectId !== null && $projectId <= 0)) {
            return null;
        }

        $db = $this->database;
        try {
            $query = $db->createQuery()
                ->select(array_map(static fn ($column) => $db->quoteName($column), $columns))
                ->from($db->quoteName($table))
                ->where($db->quoteName('id') . ' = :presentationId')
                ->bind(':presentationId', $id, ParameterType::INTEGER);
            if ($projectId !== null) {
                $query->where($db->quoteName('project_id') . ' = :presentationProject')
                    ->bind(':presentationProject', $projectId, ParameterType::INTEGER);
            }
            $db->setQuery($query, 0, 1);
            $record = $db->loadObject();

            return is_object($record) && self::id($record->id ?? null) === $id ? $record : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
