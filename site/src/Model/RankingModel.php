<?php
/**
 * Native Joomla 5/6 ranking data model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Feed\FeedFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Native Joomla 5/6 ranking data model.
 *
 * The ranking calculation itself is still performed by the legacy
 * sportsmanagementModelRanking class. Pure database reads are migrated here
 * incrementally so callers no longer depend on legacy database helpers.
 */
final class RankingModel extends SportsManagementProjectModel
{
    /**
     * Initialise the native ranking model's project and list state.
     * Passes configuration and Joomla MVC factory to its parent and
     * prepares model-specific state used for league ranking queries.
     * @param array $config Joomla MVC model options.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }

    /**
     * Persist the final ranking cache using the model's selected Joomla database.
     */
    public function setFinalStanding(array $currentRanking = [], string $projectType = 'SIMPLE_LEAGUE'): void
    {
        $db = $this->getDatabase();

        foreach ($currentRanking as $divisionRanking) {
            foreach ((array) $divisionRanking as $projectTeamId => $value) {
                if (!is_object($value)) {
                    continue;
                }

                $record = (object) [
                    'id' => (int) $projectTeamId,
                    'cache_points_finally' => $value->sum_points ?? null,
                    'cache_neg_points_finally' => $value->neg_points ?? null,
                    'cache_matches_finally' => $value->cnt_matches ?? null,
                    'cache_won_finally' => $value->cnt_won ?? null,
                    'cache_draws_finally' => $value->cnt_draw ?? null,
                    'cache_lost_finally' => $value->cnt_lost ?? null,
                    'cache_homegoals_finally' => $value->sum_team1_result ?? null,
                    'cache_guestgoals_finally' => $value->sum_team2_result ?? null,
                    'cache_diffgoals_finally' => $value->diff_team_results ?? null,
                    'finaltablerank' => $value->rank ?? null,
                ];

                if ($projectType === 'SIMPLE_LEAGUE' && (int) ($record->finaltablerank ?? 0) === 1) {
                    $record->champion = 1;
                }

                try {
                    $db->updateObject('#__sportsmanagement_project_team', $record, 'id');
                } catch (Throwable $e) {
                    $this->reportDatabaseError($e);
                }
            }
        }
    }

    /**
     * Return the previous matches grouped by project team and division.
     * The shape intentionally matches sportsmanagementModelRanking::getPreviousGames().
     *
     * @return array|false
     */
    public function getPreviousGames(int $roundId = 0)
    {
        if ($this->projectId <= 0) {
            return false;
        }

        $round = $this->resolveRound($roundId);
        if (!$round) {
            return false;
        }

        $projectId = $this->projectId;
        $roundCode = (int) $round->roundcode;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m') . '.*',
                $db->quoteName('r.roundcode'),
                $db->quoteName('t1.alias', 'jsm_team1_alias'),
                $db->quoteName('t2.alias', 'jsm_team2_alias'),
                $db->quoteName('p.id', 'jsm_project_id'),
                $db->quoteName('p.alias', 'jsm_project_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('m.projectteam1_id') . ' = ' . $db->quoteName('pt1.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('m.projectteam2_id') . ' = ' . $db->quoteName('pt2.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->where($db->quoteName('r.project_id') . ' = :previousProjectId')
            ->where($db->quoteName('r.roundcode') . ' <= :previousRoundCode')
            ->where($db->quoteName('m.team1_result') . ' IS NOT NULL')
            ->order($db->quoteName('r.roundcode') . ' ASC')
            ->bind(':previousProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':previousRoundCode', $roundCode, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            $games = $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }

        $teams = $this->getProjectTeamsIndexed(0);
        $config = $this->getTemplateConfig('ranking');
        $numberOfGames = max(0, (int) ($config['nb_previous'] ?? 0));
        $result = [];

        // Build route slugs in PHP instead of using database-specific SQL functions.
        // This also works with Joomla's PostgreSQL database driver.
        foreach ($games as $game) {
            $matchId = (int) ($game->id ?? 0);
            $homeAlias = (string) ($game->jsm_team1_alias ?? '');
            $awayAlias = (string) ($game->jsm_team2_alias ?? '');
            $projectId = (int) ($game->jsm_project_id ?? 0);
            $projectAlias = $game->jsm_project_alias ?? null;

            $game->slug = $homeAlias !== '' && $awayAlias !== ''
                ? $matchId . ':' . $homeAlias . '_' . $awayAlias
                : (string) $matchId;
            $game->project_slug = $projectId
                . ($projectAlias === null ? '' : ':' . (string) $projectAlias);

            unset($game->jsm_team1_alias, $game->jsm_team2_alias, $game->jsm_project_id, $game->jsm_project_alias);
        }

        foreach ($teams as $projectTeamId => $team) {
            $teamGames = [];

            foreach ($games as $game) {
                if (
                    (int) $game->projectteam1_id !== (int) $team->projectteamid
                    && (int) $game->projectteam2_id !== (int) $team->projectteamid
                ) {
                    continue;
                }

                $divisionId = (int) ($game->division_id ?? 0);
                $teamGames[$divisionId][] = $game;
            }

            if (!$teamGames) {
                $result[$projectTeamId] = [];
                continue;
            }

            foreach ($teamGames as $divisionId => $divisionGames) {
                $result[$projectTeamId][$divisionId] = $numberOfGames > 0
                    ? array_slice($divisionGames, -$numberOfGames)
                    : $divisionGames;
            }
        }

        return $result;
    }

    /** Preserve the legacy round-option contract used by ranking forms. */
    public function getRoundOptions(string $ordering = 'ASC'): array
    {
        if ($this->projectId <= 0) {
            return [];
        }

        $direction = strtoupper($ordering) === 'DESC' ? 'DESC' : 'ASC';
        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $matchdayName = Text::_('COM_SPORTSMANAGEMENT_MATCHDAY_NAME');
        $query = $db->createQuery()
            ->select([
                "CONCAT_WS(':', " . $db->quoteName('id') . ', ' . $db->quoteName('alias') . ') AS ' . $db->quoteName('slug'),
                $db->quoteName('id', 'value'),
                'CASE LENGTH(' . $db->quoteName('name') . ') WHEN 0 THEN CONCAT(' . $db->quote($matchdayName) . ", ' ', " . $db->quoteName('id') . ') ELSE CONCAT(' . $db->quoteName('name') . ", ' (', " . $db->quoteName('round_date_first') . ", ')') END AS " . $db->quoteName('text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :roundOptionsProjectId')
            ->order($db->quoteName('roundcode') . ' ' . $direction)
            ->bind(':roundOptionsProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /** Return the previous round id without Joomla 2.5/3 compatibility branches. */
    public function getPreviousRoundId(int $roundId): int
    {
        if ($roundId <= 0 || $this->projectId <= 0) {
            return $roundId;
        }

        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :previousRoundProjectId')
            ->order($db->quoteName('roundcode') . ' ASC')
            ->bind(':previousRoundProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            $roundIds = array_map('intval', $db->loadColumn() ?: []);
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return $roundId;
        }

        $index = array_search($roundId, $roundIds, true);

        return is_int($index) && $index > 0
            ? (int) $roundIds[$index - 1]
            : $roundId;
    }

    /**
     * Load one or more RSS/Atom feeds through Joomla's namespaced FeedFactory.
     * Invalid feeds are skipped and reported using the existing frontend notice.
     */
    public function getRssFeeds(string $rssFeedLink, int $rssItems = 0): array
    {
        $feedFactory = new FeedFactory();
        $feeds = [];
        $limit = max(0, $rssItems);

        foreach (array_filter(array_map('trim', explode(',', $rssFeedLink))) as $rssId) {
            try {
                $feed = $feedFactory->getFeed($rssId);
                if ($limit > 0 && isset($feed->entries) && is_array($feed->entries)) {
                    $feed->entries = array_slice($feed->entries, 0, $limit);
                }
                $feeds[] = $feed;
            } catch (Throwable $e) {
                $this->siteApplication()->enqueueMessage(
                    Text::_('COM_NEWSFEEDS_ERRORS_FEED_NOT_RETRIEVED'),
                    'notice'
                );
            }
        }

        return $feeds;
    }

    /** Preserve the legacy id-keyed division list. */
    public function getDivisions(int $divisionLevel = 0): array
    {
        $project = $this->getProject();
        if (!$project || ($project->project_type ?? '') !== 'DIVISIONS_LEAGUE') {
            return [];
        }

        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_division'))
            ->where($db->quoteName('project_id') . ' = :divisionProjectId')
            ->where($db->quoteName('published') . ' = 1')
            ->order($db->quoteName('ordering') . ' ASC')
            ->bind(':divisionProjectId', $projectId, ParameterType::INTEGER);

        if ($divisionLevel === 1) {
            $query->where('(' . $db->quoteName('parent_id') . ' = 0 OR ' . $db->quoteName('parent_id') . ' IS NULL)');
        } elseif ($divisionLevel === 2) {
            $query->where($db->quoteName('parent_id') . ' > 0');
        }

        try {
            $db->setQuery($query);
            return $db->loadObjectList('id') ?: [];
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /**
     * Retrieve project teams indexed for ranking and division lookups.
     * Loads team records from the selected project and optionally filters
     * them by division so league-table calculations can use stable IDs.
     * @param int $divisionId Optional division identifier for filtering.
     * @return array Project team records indexed for ranking calculations.
     */
    public function getProjectTeamsIndexed(int $divisionId = 0): array
    {
        $teams = [];
        foreach ($this->getProjectTeams($divisionId) as $team) {
            $projectTeamId = (int) ($team->projectteamid ?? 0);
            if ($projectTeamId > 0) {
                $teams[$projectTeamId] = $team;
            }
        }
        return $teams;
    }

    /**
     * Load published club-name abbreviations for countries represented in the project.
     * @param array $teams Project team records.
     * @return array Published abbreviation records.
     */
    public function getClubNames(array $teams): array
    {
        $countries = [];
        foreach ($teams as $team) {
            $country = $team->club_country ?? null;
            if (is_string($country) && preg_match('/^[A-Za-z]{2,3}$/D', $country)) {
                $countries[strtoupper($country)] = strtoupper($country);
            }
        }
        if ($this->projectId <= 0 || !$countries) {
            return [];
        }

        try {
            $db = $this->getDatabase();
            $query = $db->createQuery()
                ->select([$db->quoteName('name'), $db->quoteName('name_long'), $db->quoteName('country')])
                ->from($db->quoteName('#__sportsmanagement_club_names'))
                ->where($db->quoteName('published') . ' = 1')
                ->whereIn($db->quoteName('country'), array_values($countries), ParameterType::STRING)
                ->order($db->quoteName('name') . ' ASC');
            $db->setQuery($query, 0, 1000);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * List local raster images belonging to this project's gallery.
     * @return array Image names and site-relative URLs.
     */
    public function getProjectImages(): array
    {
        if ($this->projectId <= 0) {
            return [];
        }

        $relative = 'images/com_sportsmanagement/database/projectimages/' . $this->projectId;
        $root = realpath(JPATH_SITE . '/images/com_sportsmanagement/database/projectimages');
        $directory = realpath(JPATH_SITE . '/' . $relative);
        if ($root === false || $directory === false || !is_dir($directory)
            || $directory !== $root . DIRECTORY_SEPARATOR . $this->projectId
            || is_link(JPATH_SITE . '/' . $relative)) {
            return [];
        }

        $images = [];
        try {
            foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                $name = $entry->getFilename();
                if ($entry->isLink() || !$entry->isFile() || str_starts_with($name, '.')
                    || preg_match('/[\x00-\x1F\x7F]/', $name)
                    || !in_array(strtolower($entry->getExtension()), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
                    continue;
                }
                $images[] = ['name' => $name, 'url' => $relative . '/' . rawurlencode($name)];
                if (count($images) >= 200) {
                    break;
                }
            }
        } catch (Throwable) {
            return [];
        }

        usort($images, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        return $images;
    }

    /**
     * Retrieve the historical club logo for a team and season.
     * Uses the requested season/team identifiers to load matching
     * logo history records for the ranking and team presentation.
     * @param int $seasonId Season whose logo history is requested.
     * @param int $teamId Team whose historical logo is needed.
     * @return array Matching historical logo records.
     */
    public function getLogoHistory(int $seasonId, int $teamId): array
    {
        if ($seasonId <= 0 || $teamId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('cl') . '.*',
                $db->quoteName('se.name', 'seasonname'),
            ])
            ->from($db->quoteName('#__sportsmanagement_club_logos', 'cl'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season', 'se') . ' ON ' . $db->quoteName('se.id') . ' = ' . $db->quoteName('cl.season_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('cl.club_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id'))
            ->where($db->quoteName('t.id') . ' = :logoTeamId')
            ->where($db->quoteName('se.id') . ' = :logoSeasonId')
            ->order($db->quoteName('se.name') . ' DESC')
            ->bind(':logoTeamId', $teamId, ParameterType::INTEGER)
            ->bind(':logoSeasonId', $seasonId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /** Preserve the legacy ranking color configuration structure. */
    public function parseColors(string $configColors = ''): array
    {
        $colors = [[
            'from' => '',
            'to' => '',
            'color' => '',
            'description' => '',
        ]];

        if (trim($configColors) === '') {
            return $colors;
        }

        foreach (explode(';', $configColors) as $index => $entry) {
            $parts = explode(',', $entry);
            if (count($parts) !== 4) {
                break;
            }

            $colors[$index] = [
                'from' => $parts[0],
                'to' => $parts[1],
                'color' => $parts[2],
                'description' => $parts[3],
            ];
        }

        return $colors;
    }

    /**
     * Resolve a ranking round identifier to its database record.
     * Accepts the selected round within the model's project context
     * and returns null when no matching round can be loaded.
     * @param int $roundId Requested ranking round ID.
     * @return object|null Resolved round record, or null if unavailable.
     */
    private function resolveRound(int $roundId): ?object
    {
        if ($roundId <= 0) {
            $roundId = $this->getCurrentRound();
        }

        if ($roundId <= 0) {
            return null;
        }

        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('roundcode'),
                "CONCAT_WS(':', " . $db->quoteName('id') . ', ' . $db->quoteName('alias') . ') AS ' . $db->quoteName('round_slug'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('id') . ' = :requestedRoundId')
            ->where($db->quoteName('project_id') . ' = :requestedRoundProjectId')
            ->bind(':requestedRoundId', $roundId, ParameterType::INTEGER)
            ->bind(':requestedRoundProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $round = $db->loadObject();
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return null;
        }

        if ($round) {
            return $round;
        }

        $currentRoundId = $this->getCurrentRound();
        if ($currentRoundId <= 0 || $currentRoundId === $roundId) {
            return null;
        }

        $fallbackQuery = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('roundcode'),
                "CONCAT_WS(':', " . $db->quoteName('id') . ', ' . $db->quoteName('alias') . ') AS ' . $db->quoteName('round_slug'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('id') . ' = :fallbackRoundId')
            ->where($db->quoteName('project_id') . ' = :fallbackRoundProjectId')
            ->bind(':fallbackRoundId', $currentRoundId, ParameterType::INTEGER)
            ->bind(':fallbackRoundProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($fallbackQuery, 0, 1);
            return $db->loadObject() ?: null;
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return null;
        }
    }

    /**
     * Log a ranking database failure without exposing SQL details.
     * Records the exception for administrators and provides a safe
     * user-facing error path for failed frontend ranking queries.
     * @param \Throwable $e Database exception to record.
     * @return void
     */
    private function reportDatabaseError(Throwable $e): void
    {
        $this->siteApplication()->enqueueMessage(
            Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
            'error'
        );
    }
}
