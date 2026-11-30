<?php
/**
 * Explicit maintenance service for SportsManagement storage-engine migration.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use RuntimeException;

/**
 * Inspect and explicitly convert known component tables on one injected driver.
 * The caller must enforce administrator authorisation and maintenance mode.
 */
final class DatabaseEngineMigrationService
{
    private const TABLES = [
        'associations',
        'federations',
        'club',
        'club_names',
        'countries',
        'dfbkey',
        'division',
        'error_log',
        'eventtype',
        'league',
        'match',
        'match_commentary',
        'match_event',
        'match_player',
        'match_statistic',
        'match_staff_statistic',
        'match_referee',
        'match_staff',
        'person',
        'playground',
        'position',
        'position_eventtype',
        'position_statistic',
        'project',
        'project_position',
        'project_referee',
        'project_team',
        'project_team_division',
        'rosterposition',
        'round',
        'season',
        'season_team_id',
        'season_person_id',
        'season_team_person_id',
        'sports_type',
        'statistic',
        'team',
        'team_player',
        'team_staff',
        'team_trainingdata',
        'template_config',
        'treeto',
        'treeto_match',
        'treeto_node',
        'user_extra_fields',
        'user_extra_fields_values',
        'version',
        'version_history',
        'agegroup',
        'match_single',
        'prediction_admin',
        'prediction_game',
        'prediction_groups',
        'prediction_member',
        'prediction_project',
        'prediction_result',
        'prediction_tippround',
        'prediction_result_round',
        'prediction_template',
        'position_ringen',
        'rquote',
        'pictures',
        'jl_tables',
        'gcalendar',
        'gcalendarap',
        'gcalendarap_comment',
        'confidential',
        'countries_gazetteer',
        'countries_plz',
        'person_project_position',
        'log_entries',
        'playground_details',
        'club_logos',
        'league_logos',
        'playground_logos',
    ];

    // Conservative inventory of tables referenced by the full project import graph.
    private const XML_PROJECT_TABLES = [
        'associations',
        'club',
        'division',
        'eventtype',
        'league',
        'match',
        'match_event',
        'match_player',
        'match_referee',
        'match_staff',
        'match_staff_statistic',
        'match_statistic',
        'person',
        'person_project_position',
        'playground',
        'position',
        'position_eventtype',
        'position_statistic',
        'project',
        'project_position',
        'project_referee',
        'project_team',
        'round',
        'season',
        'season_person_id',
        'season_team_id',
        'season_team_person_id',
        'sports_type',
        'statistic',
        'team',
        'team_player',
        'team_staff',
        'team_trainingdata',
        'template_config',
        'treeto',
        'treeto_match',
        'treeto_node',
    ];

    /**
     * Identify missing or non-InnoDB tables in the full XML project import graph.
     * Inspect the injected target connection without changing its storage engines.
     * Include referenced tables conservatively, even for shorter import stages.
     * An empty result only confirms the known table engines; it does not
     * guarantee atomicity of external side effects or future import changes.
     * @return array<string, string|null> Logical table names and blocking engines.
     * @throws RuntimeException If metadata inspection fails.
     */
    public function xmlProjectTransactionBlockers(): array
    {
        $engines = $this->inspect();
        $blockers = [];

        foreach (self::XML_PROJECT_TABLES as $name) {
            $engine = $engines[$name] ?? null;

            if ($engine !== 'INNODB') {
                $blockers[$name] = $engine;
            }
        }

        return $blockers;
    }

    /**
     * Retain the exact selected database connection without resolving another one.
     * @param DatabaseInterface $database Target MySQL or MariaDB driver.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Inspect storage engines for the known component tables in the current schema.
     * Return logical table names with normalised engine names or null for missing
     * tables. Ignore views and unrelated tables, even if they share the prefix.
     * Reject malformed metadata rows and duplicate known table names.
     * This method performs no writes.
     * @return array<string, string|null> Storage engine by logical table name.
     * @throws RuntimeException If metadata cannot be read or the prefix is invalid.
     */
    public function inspect(): array
    {
        $prefix = $this->database->getPrefix();

        if (!is_string($prefix) || preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) {
            throw new RuntimeException('Invalid SportsManagement database prefix.');
        }

        $tables = array_fill_keys(self::TABLES, null);
        $physical = [];

        foreach (self::TABLES as $name) {
            $physical[$prefix . 'sportsmanagement_' . $name] = $name;
        }

        $type = 'BASE TABLE';
        $query = $this->database->createQuery()
            ->select([$this->database->quoteName('TABLE_NAME'), $this->database->quoteName('ENGINE')])
            ->from($this->database->quoteName('information_schema.TABLES'))
            ->where($this->database->quoteName('TABLE_SCHEMA') . ' = DATABASE()')
            ->where($this->database->quoteName('TABLE_TYPE') . ' = :tableType')
            ->bind(':tableType', $type, ParameterType::STRING);
        $this->database->setQuery($query);
        $rows = $this->database->loadAssocList();

        if (!is_array($rows)) {
            throw new RuntimeException('Unable to inspect SportsManagement table engines.');
        }

        $seen = [];

        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['TABLE_NAME']) || !is_string($row['TABLE_NAME'])) {
                throw new RuntimeException('Invalid SportsManagement table engine metadata.');
            }

            $name = $row['TABLE_NAME'];

            if (!isset($physical[$name])) {
                continue;
            }

            // A duplicate known table makes the metadata snapshot ambiguous.
            if (isset($seen[$name])) {
                throw new RuntimeException('Duplicate SportsManagement table engine metadata.');
            }

            $seen[$name] = true;
            $engine = $row['ENGINE'] ?? null;

            if (is_string($engine) && trim($engine) !== '') {
                $tables[$physical[$name]] = strtoupper(trim($engine));
            }
        }

        return $tables;
    }

    /**
     * Convert only existing, known MyISAM tables, verifying each successful DDL.
     * Existing InnoDB tables, missing tables and other engines are left untouched.
     * Stop on the first failure and allow a later invocation to resume by
     * inspecting actual engine state again. DDL is not transactional; the caller
     * must arrange backup, exclusive maintenance access and sufficient disk space.
     * @return list<string> Logical names of tables converted and verified.
     * @throws RuntimeException If an alteration fails or cannot be verified.
     */
    public function migrate(): array
    {
        $converted = [];

        foreach ($this->inspect() as $name => $engine) {
            if ($engine !== 'MYISAM') {
                continue;
            }

            $table = $this->database->quoteName('#__sportsmanagement_' . $name);
            $this->database->setQuery('ALTER TABLE ' . $table . ' ENGINE=InnoDB');

            if (!$this->database->execute()) {
                throw new RuntimeException('Unable to convert SportsManagement table: ' . $name);
            }

            if (($this->inspect()[$name] ?? null) !== 'INNODB') {
                throw new RuntimeException('Unable to verify SportsManagement table engine: ' . $name);
            }

            $converted[] = $name;
        }

        return $converted;
    }
}
