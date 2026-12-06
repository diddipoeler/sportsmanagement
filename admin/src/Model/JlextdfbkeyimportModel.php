<?php
/**
 * Joomla 5/6 administrator DFB-key schedule import model.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SqlImportHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\ImportRuntimeLimits;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;

/** Native Joomla 5/6 administrator model for the DFB-key schedule importer. */
final class JlextdfbkeyimportModel extends SportsManagementListModel
{
    public array $savedfb = [];

    /**
     * Initialise the DFB key importer with native MVC services.
     * Increase finite execution limits to 480 seconds where permitted;
     * preserve unlimited execution time and leave the memory limit unchanged.
     *
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);

        ImportRuntimeLimits::apply(480, null);
    }

    /**
     * Preserve the legacy import data-loader compatibility hook.
     * @return null
     */
    public function _loadData()
    {
        return null;
    }

    /**
     * Preserve the legacy import data-initialisation hook.
     * @return null
     */
    public function _initData()
    {
        return null;
    }

    /**
     * Read the project type for a validated project ID.
     *
     * @param int $project_id project id value.
     * @return mixed
     */
    public function getProjectType($project_id = 0)
    {
        $projectId = self::positiveDatabaseId($project_id);

        if ($projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('project_type'))
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $result = $db->loadResult();

            return $result !== null ? $result : false;
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return false;
        }
    }

    /**
     * List project teams with an optional division restriction.
     *
     * @param int $project_id project id value.
     * @param int $division_id division id value.
     * @return array
     */
    public function getProjectteams($project_id = 0, $division_id = 0): array
    {
        $projectId = self::positiveDatabaseId($project_id);
        $divisionId = ($division_id === 0 || $division_id === '0' || $division_id === '')
            ? 0 : self::positiveDatabaseId($division_id);

        // An explicitly invalid division must not silently query every team.
        if (($division_id !== 0 && $division_id !== '0' && $division_id !== '')
            && $divisionId <= 0) {
            return [];
        }

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt.id', 'value'),
                $db->quoteName('t.name', 'text'),
                $db->quoteName('t.notes'),
            ])
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_project_team', 'pt')
                . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
            )
            ->where($db->quoteName('pt.project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('t.name') . ' ASC');

        if ($divisionId > 0) {
            $query
                ->where($db->quoteName('pt.division_id') . ' = :divisionId')
                ->bind(':divisionId', $divisionId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query, 0, 1000);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return [];
        }
    }

    /**
     * Retrieve a DFB schedule key for country and matchday settings.
     *
     * @param mixed $number number value.
     * @param mixed $matchdays Requested key mode (FIRST or ALL).
     * @param mixed $project_id Explicit project ID, or null for legacy session-based callers.
     * @return array
     */
    public function getDFBKey($number, $matchdays, $project_id = null): array
    {
        $projectId = self::positiveDatabaseId(
            $project_id ?? $this->administratorApplication()->getUserState('com_sportsmanagement.pid', 0)
        );
        $country = (string) $this->getCountry($projectId);

        if ($country === 'ENG') {
            $country = 'DEU';
        }

        if ($country === '') {
            return [];
        }

        $number = (int) $number;
        $number += $number % 2;
        $mode = strtoupper((string) $matchdays);
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->from($db->quoteName('#__sportsmanagement_dfbkey'))
            ->where($db->quoteName('schluessel') . ' = :keyNumber')
            ->where($db->quoteName('country') . ' = :country')
            ->bind(':keyNumber', $number, ParameterType::INTEGER)
            ->bind(':country', $country, ParameterType::STRING);

        if ($mode === 'ALL') {
            $query
                ->select($db->quoteName('spieltag'))
                ->group($db->quoteName('spieltag'))
                ->order($db->quoteName('spieltag') . ' ASC');
        } else {
            $query->select('*');

            if ($mode === 'FIRST') {
                $firstMatchday = 1;
                $query
                    ->where($db->quoteName('spieltag') . ' = :firstMatchday')
                    ->bind(':firstMatchday', $firstMatchday, ParameterType::INTEGER);
            }

            $query
                ->order($db->quoteName('spieltag') . ' ASC')
                ->order($db->quoteName('spielnummer') . ' ASC');
        }

        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return [];
        }
    }

    /**
     * Read the selected project's league country.
     *
     * @param int $project_id project id value.
     * @return string|false
     */
    public function getCountry($project_id = 0)
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('l.country'))
            ->from($db->quoteName('#__sportsmanagement_league', 'l'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.league_id') . ' = ' . $db->quoteName('l.id')
            )
            ->where($db->quoteName('p.id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $country = $db->loadResult();

            return $country !== null ? $country : false;
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return false;
        }
    }

    /**
     * List competition matchdays for the selected project.
     *
     * @param int $project_id project id value.
     * @return array
     */
    public function getMatchdays($project_id = 0): array
    {
        $projectId = self::positiveDatabaseId($project_id);

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('roundcode') . ' ASC');

        try {
            $db->setQuery($query);

            return $db->loadObjectList() ?: [];
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return [];
        }
    }

    /**
     * Count matches belonging to the selected project or division.
     *
     * @param int $project_id project id value.
     * @param int $division_id division id value.
     * @return int
     */
    public function getMatches($project_id = 0, $division_id = 0): int
    {
        $projectId = self::positiveDatabaseId($project_id);

        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();

        try {
            $roundQuery = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_round'))
                ->where($db->quoteName('project_id') . ' = :projectId')
                ->bind(':projectId', $projectId, ParameterType::INTEGER);
            $db->setQuery($roundQuery);
            $roundIds = array_map('intval', $db->loadColumn() ?: []);

            if (!$roundIds) {
                return 0;
            }

            $query = $db->createQuery()
                ->select('COUNT(*)')
                ->from($db->quoteName('#__sportsmanagement_match'))
                ->whereIn($db->quoteName('round_id'), $roundIds, ParameterType::INTEGER);
            $db->setQuery($query);

            return (int) $db->loadResult();
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return 0;
        }
    }

    /**
     * Build the DFB-key schedule from selected team slots.
     * Restrict every selected team and schedule key to the requested project,
     * division and league country; reject duplicate or malformed assignments.
     *
     * @param array $post post value.
     * @param int $project_id project id value.
     * @param int $division_id division id value.
     * @return array
     */
    public function getSchedule($post = [], $project_id = 0, $division_id = 0): array
    {
        $post = is_array($post) ? $post : [];
        $this->savedfb = [];
        $projectId = self::positiveDatabaseId($project_id);
        $divisionId = self::positiveDatabaseId($division_id);
        if ($projectId <= 0 || ($divisionId === 0 && !in_array($division_id, [0, '0', ''], true))) {
            return [];
        }

        $country = $this->getCountry($projectId);
        if (!is_string($country) || preg_match('/^[A-Z]{3}$/D', $country) !== 1) {
            return [];
        }
        $country = $country === 'ENG' ? 'DEU' : $country;
        $chosenTeams = [];
        $usedTeams = [];
        $db = $this->getDatabase();

        foreach ($post as $key => $element) {
            if (strncmp((string) $key, 'chooseteam', 10) !== 0) {
                continue;
            }

            $parts = explode('_', (string) $key, 2);

            $slot = self::positiveDatabaseId($parts[1] ?? null);
            $projectTeamId = self::positiveDatabaseId($element);
            if ($slot <= 0 || $slot > 500 || isset($chosenTeams[$slot])
                || ($projectTeamId === 0 && !in_array($element, [0, '0', ''], true))
                || ($projectTeamId > 0 && isset($usedTeams[$projectTeamId]))) {
                return [];
            }
            $teamName = '';

            if ($projectTeamId > 0) {
                $query = $db->createQuery()
                    ->select($db->quoteName('team.name'))
                    ->from($db->quoteName('#__sportsmanagement_team', 'team'))
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                        . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('team.id')
                    )
                    ->join(
                        'INNER',
                        $db->quoteName('#__sportsmanagement_project_team', 'pt')
                        . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
                    )
                    ->where($db->quoteName('pt.id') . ' = :projectTeamId')
                    ->where($db->quoteName('pt.project_id') . ' = :teamProjectId')
                    ->bind(':projectTeamId', $projectTeamId, ParameterType::INTEGER)
                    ->bind(':teamProjectId', $projectId, ParameterType::INTEGER);

                if ($divisionId > 0) {
                    $query
                        ->where($db->quoteName('pt.division_id') . ' = :divisionId')
                        ->bind(':divisionId', $divisionId, ParameterType::INTEGER);
                }

                $db->setQuery($query, 0, 1);
                $teamName = $db->loadResult();
                if (!is_string($teamName) || trim($teamName) === '') {
                    return [];
                }
                $usedTeams[$projectTeamId] = true;
            }

            $chosenTeams[$slot] = [
                'projectteamid' => $projectTeamId,
                'teamname' => $teamName,
            ];
        }

        $number = count($chosenTeams);

        if ($number === 0 || $projectId <= 0) {
            $this->savedfb = [];

            return [];
        }

        $number += $number % 2;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('dfb') . '.*',
                $db->quoteName('jr.id'),
                $db->quoteName('jr.round_date_first'),
            ])
            ->from($db->quoteName('#__sportsmanagement_dfbkey', 'dfb'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'jr')
                . ' ON ' . $db->quoteName('dfb.spieltag') . ' = ' . $db->quoteName('jr.roundcode')
            )
            ->where($db->quoteName('dfb.schluessel') . ' = :keyNumber')
            ->where($db->quoteName('dfb.country') . ' = :scheduleCountry')
            ->where($db->quoteName('jr.project_id') . ' = :projectId')
            ->bind(':scheduleCountry', $country, ParameterType::STRING)
            ->bind(':keyNumber', $number, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('dfb.spielnummer') . ' ASC');
        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];
        $result = [];

        foreach ($rows as $row) {
            $pair = array_map('intval', explode(',', preg_replace('/\s+/', '', (string) $row->paarung)));

            if (count($pair) < 2 || empty($chosenTeams[$pair[0]]['projectteamid']) || empty($chosenTeams[$pair[1]]['projectteamid'])) {
                continue;
            }

            $result[] = (object) [
                'spieltag' => $row->spieltag,
                'round_id' => (int) $row->id,
                'spielnummer' => $row->spielnummer,
                'match_date' => $row->round_date_first,
                'division_id' => $divisionId,
                'projectteam1_id' => (int) $chosenTeams[$pair[0]]['projectteamid'],
                'projectteam2_id' => (int) $chosenTeams[$pair[1]]['projectteamid'],
                'projectteam1_name' => (string) $chosenTeams[$pair[0]]['teamname'],
                'projectteam2_name' => (string) $chosenTeams[$pair[1]]['teamname'],
            ];
        }

        $this->savedfb = $result;

        return $result;
    }

    /**
     * List divisions attached to a project.
     *
     * @param mixed $project_id project id value.
     * @return array
     */
    public function getDivisions($project_id): array
    {
        $projectId = (int) $project_id;

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_division'))
            ->where($db->quoteName('project_id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Check and initialise the DFB key lookup table when needed.
     * @return bool
     */
    public function checkTable(): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_dfbkey'));
        $db->setQuery($query);

        if ((int) $db->loadResult() > 0) {
            return true;
        }

        $sqlFile = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/sql/dfbkeys.sql';

        try {
            SqlImportHelper::importFile($db, $sqlFile);

            return true;
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return false;
        }
    }

    /**
     * Interpret complete numeric Joomla identifiers without permissive PHP
     * integer casts ("12junk" must never select project 12).
     */
    private static function positiveDatabaseId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }

        $raw = trim((string) $value);

        if (!preg_match('/^[0-9]+$/D', $raw)) {
            return 0;
        }

        $digits = ltrim($raw, '0');

        if ($digits === '') {
            return 0;
        }

        $id = filter_var($digits, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        return $id === false ? 0 : $id;
    }

    /**
     * Log DFB schedule import errors without exposing database internals.
     *
     * Keep the original exception details in Joomla's component log and
     * present a generic, translated error to administrators instead of
     * revealing SQL queries or driver diagnostics.
     *
     * @param \Throwable $e Original import database exception.
     * @return void
     */
    private function reportDatabaseError(\Throwable $e): void
    {
        \Joomla\CMS\Log\Log::add(
            'SportsManagement DFB key import failed: ' . $e->getMessage(),
            \Joomla\CMS\Log\Log::ERROR,
            'com_sportsmanagement'
        );
        $this->administratorApplication()->enqueueMessage(
            \Joomla\CMS\Language\Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            'error'
        );
    }
}
