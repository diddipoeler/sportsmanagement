<?php
/**
 * Native Joomla 5/6 model for the public match report view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use stdClass;
use Throwable;

/**
 * Native Joomla 5/6 model for the match report view.
 */
final class MatchreportModel extends SportsManagementProjectModel
{
    private int $matchId = 0;
    private int $databaseSelector = 0;
    private ?object $match = null;
    private ?array $playersEvents = null;
    private ?array $playersBasicStats = null;
    private ?array $staffBasicStats = null;
    private ?MatchreportDataModel $dataModel = null;
    private ?MatchreportMatchDataModel $matchDataModel = null;

    /**
     * Initialise match report context and model services.
     *
     * @param array $config config value.
     * @param ?MVCFactoryInterface $factory factory value.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);

        $input = $this->siteApplication()->getInput();
        $this->matchId = max(0, $input->getInt('mid', 0));
        $this->databaseSelector = $this->selectedDatabaseMode();
    }

    /**
     * Return the selected match identifier.
     * @return int
     */
    public function getMatchId(): int
    {
        return $this->matchId;
    }

    /**
     * Return the selected component database mode.
     * @return int
     */
    public function getDatabaseSelector(): int
    {
        return $this->databaseSelector;
    }

    /**
     * Rebind the report and discard cached data belonging to the former database.
     * @param int $selector Selected component database mode.
     * @return void
     */
    public function setDatabaseSelector(int $selector): void
    {
        parent::setDatabaseSelector($selector);
        $this->databaseSelector = $this->selectedDatabaseMode();
        $this->match = null;
        $this->playersEvents = null;
        $this->playersBasicStats = null;
        $this->staffBasicStats = null;
        $this->dataModel = null;
        $this->matchDataModel = null;
    }

    /**
     * Read the match header and joined team details.
     *
     * @param ?int $matchId matchId value.
     * @return object|null
     */
    public function getMatchData(?int $matchId = null): ?object
    {
        $matchId ??= $this->matchId;

        return $this->matchDataModel()->getMatchData($matchId);
    }

    /**
     * Read the match description and team names.
     *
     * @param int $matchId matchId value.
     * @return object|null
     */
    public function getMatchText(int $matchId): ?object
    {
        return $this->matchDataModel()->getMatchText($matchId);
    }

    /**
     * Load single-match results for individual sports.
     *
     * @param ?int $matchId matchId value.
     * @return array
     */
    public function getMatchSingleData(?int $matchId = null): array
    {
        return $this->dataModel()->getMatchSingleData($matchId);
    }

    /**
     * Load referee assignments for the match.
     *
     * @param ?int $matchId matchId value.
     * @return array
     */
    public function getMatchReferees(?int $matchId = null): array
    {
        return $this->dataModel()->getMatchReferees($matchId);
    }

    /**
     * Return match commentary in chronological display order.
     *
     * @param ?int $matchId matchId value.
     * @return array
     */
    public function getMatchCommentary(?int $matchId = null): array
    {
        return array_reverse($this->dataModel()->getMatchCommentary($matchId));
    }

    /**
     * Load player substitutions recorded for this match.
     *
     * @param ?int $matchId matchId value.
     * @return array
     */
    public function getMatchSubstitutions(?int $matchId = null): array
    {
        return $this->dataModel()->getMatchSubstitutions($matchId);
    }

    /**
     * Load match events using the requested commentary and sort options.
     *
     * @param ?int $matchId matchId value.
     * @param bool $showComments showComments value.
     * @param bool $sortDescending sortDescending value.
     * @return array
     */
    public function getMatchEvents(
        ?int $matchId = null,
        bool $showComments = true,
        bool $sortDescending = false
    ): array {
        return $this->dataModel()->getMatchEvents($matchId, $showComments, $sortDescending);
    }

    /**
     * Read the venue record associated with a match.
     *
     * @param int $playgroundId playgroundId value.
     * @return object|null
     */
    public function getPlayground(int $playgroundId): ?object
    {
        return $this->dataModel()->getPlayground($playgroundId);
    }

    /**
     * Find a project-team record by its identifier.
     *
     * @param int $projectTeamId projectTeamId value.
     * @return object|null
     */
    public function getProjectTeamById(int $projectTeamId): ?object
    {
        if ($projectTeamId <= 0) {
            return null;
        }

        foreach ($this->getProjectTeams(0) as $team) {
            if ((int) ($team->projectteamid ?? 0) === $projectTeamId) {
                return $team;
            }
        }

        return null;
    }

    /**
     * Find the billiards captain or selected match participant.
     *
     * @param string $positionName positionName value.
     * @param int $projectTeamId projectTeamId value.
     * @param int $matchId matchId value.
     * @return array
     */
    public function getbillardplayer(
        string $positionName = 'COM_SPORTSMANAGEMENT_GOLF_BILLARD_P_CAPTAIN',
        int $projectTeamId = 0,
        int $matchId = 0
    ): array {
        if ($projectTeamId <= 0 || $matchId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('mp.id'),
                $db->quoteName('mp.match_id'),
                $db->quoteName('mp.teamplayer_id'),
                $db->quoteName('mp.project_position_id'),
                $db->quoteName('pp.id', 'pro_position'),
                $db->quoteName('pp.position_id'),
                $db->quoteName('pos.name'),
                $db->quoteName('p.firstname'),
                $db->quoteName('p.nickname'),
                $db->quoteName('p.lastname'),
                $db->quoteName('p.picture', 'ppic'),
                $db->quoteName('p.knvbnr'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'pp') . ' ON ' . $db->quoteName('pp.id') . ' = ' . $db->quoteName('mp.project_position_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('pp.position_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp') . ' ON ' . $db->quoteName('tp.id') . ' = ' . $db->quoteName('mp.teamplayer_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('tp.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('tp.person_id') . ' = ' . $db->quoteName('p.id'))
            ->where($db->quoteName('pt.id') . ' = :billardProjectTeamId')
            ->where($db->quoteName('mp.match_id') . ' = :billardMatchId')
            ->where($db->quoteName('pos.name') . ' = :billardPositionName')
            ->bind(':billardProjectTeamId', $projectTeamId, ParameterType::INTEGER)
            ->bind(':billardMatchId', $matchId, ParameterType::INTEGER)
            ->bind(':billardPositionName', $positionName, ParameterType::STRING);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }
    }

    /**
     * Synchronise legacy player position references for this match.
     * @return void
     */
    public function checkMatchPlayerProjectPositionID(): void
    {
        if ($this->matchId <= 0 || $this->projectId <= 0) {
            return;
        }

        $matchId = $this->matchId;
        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('teamplayer_id'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match_player'))
            ->where($db->quoteName('match_id') . ' = :positionCheckMatchId')
            ->where($db->quoteName('project_position_id') . ' = 0')
            ->bind(':positionCheckMatchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        foreach ($db->loadObjectList() ?: [] as $row) {
            $teamPlayerId = (int) $row->teamplayer_id;
            $positionQuery = $db->createQuery()
                ->select($db->quoteName('ppp.project_position_id'))
                ->from($db->quoteName('#__sportsmanagement_person_project_position', 'ppp'))
                ->join(
                    'INNER',
                    $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp')
                    . ' ON ' . $db->quoteName('tp.person_id') . ' = ' . $db->quoteName('ppp.person_id')
                )
                ->where($db->quoteName('ppp.project_id') . ' = :positionCheckProjectId')
                ->where($db->quoteName('tp.id') . ' = :positionCheckTeamPlayerId')
                ->bind(':positionCheckProjectId', $projectId, ParameterType::INTEGER)
                ->bind(':positionCheckTeamPlayerId', $teamPlayerId, ParameterType::INTEGER);
            $db->setQuery($positionQuery, 0, 1);
            $positionId = (int) $db->loadResult();

            if ($positionId <= 0) {
                continue;
            }

            $update = (object) [
                'id' => (int) $row->id,
                'project_position_id' => $positionId,
            ];
            $db->updateObject('#__sportsmanagement_match_player', $update, 'id');
        }
    }

    /**
     * Read club details by identifier.
     *
     * @param int $clubId clubId value.
     * @return object|null
     */
    public function getClubinfo(int $clubId): ?object
    {
        if ($clubId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_club'))
            ->where($db->quoteName('id') . ' = :clubInfoId')
            ->bind(':clubInfoId', $clubId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * Load the round containing the selected match.
     * @return object|null
     */
    public function getRound(): ?object
    {
        $match = $this->loadMatch();
        if ($match === null || (int) ($match->round_id ?? 0) <= 0) {
            return null;
        }

        $roundId = (int) $match->round_id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('id') . ' = :matchRoundId')
            ->bind(':matchRoundId', $roundId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $round = $db->loadObject();

        if (!$round) {
            return null;
        }

        if (trim((string) ($round->name ?? '')) === '') {
            $round->name = Text::sprintf('COM_SPORTSMANAGEMENT_RESULTS_GAMEDAY_NB', $round->id);
        }

        return $round;
    }

    /**
     * List validated match photographs from the selected directory.
     *
     * @param string $folder folder value.
     * @return array
     */
    public function getMatchPictures(string $folder): array
    {
        $folder = trim($folder, '/\\');
        if ($folder === '') {
            return [];
        }

        $basePath = JPATH_SITE . '/images/com_sportsmanagement/database/' . $folder;
        if (!is_dir($basePath)) {
            return [];
        }

        $sitePath = 'images/com_sportsmanagement/database/' . $folder;
        $images = [];
        $files = scandir($basePath);

        if ($files === false) {
            return [];
        }

        foreach ($files as $file) {
            if (
                !is_file($basePath . '/' . $file)
                || str_starts_with($file, '.')
                || in_array(strtolower($file), ['index.html', 'thumbs.db', 'readme.txt'], true)
            ) {
                continue;
            }

            $image = new stdClass();
            $image->name = $file;
            $image->sitepath = $sitePath;
            $image->path = $basePath . '/' . $file;
            $images[] = $image;
        }

        return $images;
    }

    /**
     * Read participating player or staff position definitions.
     *
     * @param string $which which value.
     * @return array
     */
    public function getMatchPositions(string $which = 'player'): array
    {
        $table = match ($which) {
            'staff' => '#__sportsmanagement_match_staff',
            'referee' => '#__sportsmanagement_match_referee',
            default => '#__sportsmanagement_match_player',
        };

        if ($this->matchId <= 0 || $this->projectId <= 0) {
            return [];
        }

        $matchId = $this->matchId;
        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pos.id'),
                $db->quoteName('pos.name'),
                $db->quoteName('ppos.position_id'),
                $db->quoteName('ppos.id', 'pposid'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->join('INNER', $db->quoteName($table, 'mp') . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('mp.project_position_id'))
            ->where($db->quoteName('mp.match_id') . ' = :matchPositionsMatchId')
            ->where($db->quoteName('ppos.project_id') . ' = :matchPositionsProjectId')
            ->group([
                $db->quoteName('pos.id'),
                $db->quoteName('pos.name'),
                $db->quoteName('ppos.position_id'),
                $db->quoteName('ppos.id'),
                $db->quoteName('pos.ordering'),
            ])
            ->order($db->quoteName('pos.ordering') . ' ASC')
            ->bind(':matchPositionsMatchId', $matchId, ParameterType::INTEGER)
            ->bind(':matchPositionsProjectId', $projectId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }
    }

    /**
     * Read selected player or staff records.
     *
     * @param string $which which value.
     * @return array
     */
    public function getMatchPersons(string $which = 'player'): array
    {
        if ($this->matchId <= 0 || $this->projectId <= 0 || !in_array($which, ['player', 'staff'], true)) {
            return [];
        }

        $matchId = $this->matchId;
        $projectId = $this->projectId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                'DISTINCT ' . $db->quoteName('pt.id'),
                $db->quoteName('pt.id', 'ptid'),
                $db->quoteName('p.firstname'),
                $db->quoteName('p.nickname'),
                $db->quoteName('p.lastname'),
                $db->quoteName('p.picture', 'ppic'),
                $db->quoteName('ppos.id', 'pposid'),
                $db->quoteName('st.team_id'),
                $db->quoteName('st.id', 'stid'),
                $db->quoteName('tp.person_id'),
                $db->quoteName('tp.picture'),
                "CONCAT_WS(':', t.id, t.alias) AS team_slug",
                "CONCAT_WS(':', p.id, p.alias) AS person_slug",
            ]);

        if ($which === 'player') {
            $query
                ->select([
                    $db->quoteName('mp.trikot_number'),
                    $db->quoteName('mp.teamplayer_id'),
                    $db->quoteName('mp.captain'),
                    $db->quoteName('mp.project_position_id', 'position_id'),
                    $db->quoteName('tp.jerseynumber'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_player', 'mp'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp') . ' ON ' . $db->quoteName('tp.id') . ' = ' . $db->quoteName('mp.teamplayer_id'))
                ->where($db->quoteName('mp.came_in') . ' = 0')
                ->order([
                    $db->quoteName('mp.ordering'),
                    $db->quoteName('tp.jerseynumber'),
                    $db->quoteName('p.lastname'),
                ]);
        } else {
            $query
                ->select([
                    $db->quoteName('mp.team_staff_id'),
                    $db->quoteName('mp.project_position_id', 'position_id'),
                ])
                ->from($db->quoteName('#__sportsmanagement_match_staff', 'mp'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp') . ' ON ' . $db->quoteName('tp.id') . ' = ' . $db->quoteName('mp.team_staff_id'));
        }

        $query
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('tp.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('tp.person_id') . ' = ' . $db->quoteName('p.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('mp.project_position_id'))
            ->where($db->quoteName('pt.project_id') . ' = :matchPersonsTeamProjectId')
            ->where($db->quoteName('ppos.project_id') . ' = :matchPersonsPositionProjectId')
            ->where($db->quoteName('mp.match_id') . ' = :matchPersonsMatchId')
            ->where($db->quoteName('p.published') . ' = 1')
            ->bind(
                [':matchPersonsTeamProjectId', ':matchPersonsPositionProjectId'],
                $projectId,
                ParameterType::INTEGER
            )
            ->bind(':matchPersonsMatchId', $matchId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }
    }

    /**
     * List event types configured for this match.
     * @return array
     */
    public function getEventTypes(): array
    {
        if ($this->matchId <= 0) {
            return [];
        }

        $matchId = $this->matchId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('et.id'),
                $db->quoteName('et.name'),
                $db->quoteName('et.icon'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype', 'et'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_position_eventtype', 'pet') . ' ON ' . $db->quoteName('pet.eventtype_id') . ' = ' . $db->quoteName('et.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_match_event', 'me') . ' ON ' . $db->quoteName('et.id') . ' = ' . $db->quoteName('me.event_type_id'))
            ->where($db->quoteName('me.match_id') . ' = :eventTypesMatchId')
            ->group([
                $db->quoteName('pet.ordering'),
                $db->quoteName('et.id'),
                $db->quoteName('et.name'),
                $db->quoteName('et.icon'),
            ])
            ->order($db->quoteName('pet.ordering'))
            ->bind(':eventTypesMatchId', $matchId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return array_values(array_unique($db->loadObjectList() ?: [], SORT_REGULAR));
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }
    }

    /**
     * Load a related Joomla article or match report article.
     *
     * @param int $articleId articleId value.
     * @param int $matchId matchId value.
     * @param int $categoryId categoryId value.
     * @return object|null
     */
    public function getMatchArticle(int $articleId = 0, int $matchId = 0, int $categoryId = 0): ?object
    {
        $component = (string) ComponentHelper::getParams('com_sportsmanagement')->get('which_article_component', 'com_content');
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('c.id'),
                $db->quoteName('c.title'),
                $db->quoteName('c.introtext'),
            ]);

        if ($component === 'com_k2') {
            $query->from($db->quoteName('#__k2_items', 'c'));
            if ($articleId > 0) {
                $query->where($db->quoteName('c.id') . ' = :k2ArticleId')
                    ->bind(':k2ArticleId', $articleId, ParameterType::INTEGER);
            }
        } else {
            $query->from($db->quoteName('#__content', 'c'));

            if ($articleId > 0) {
                $query->where($db->quoteName('c.id') . ' = :contentArticleId')
                    ->bind(':contentArticleId', $articleId, ParameterType::INTEGER);
            } elseif ($matchId > 0) {
                $fieldTitle = 'jsmmatchid';
                $matchValue = (string) $matchId;
                $query
                    ->join('INNER', $db->quoteName('#__fields_values', 'fv') . ' ON ' . $db->quoteName('fv.item_id') . ' = ' . $db->quoteName('c.id'))
                    ->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.id') . ' = ' . $db->quoteName('fv.field_id'))
                    ->where($db->quoteName('f.title') . ' = :matchArticleFieldTitle')
                    ->where($db->quoteName('fv.value') . ' = :matchArticleMatchId')
                    ->bind(':matchArticleFieldTitle', $fieldTitle, ParameterType::STRING)
                    ->bind(':matchArticleMatchId', $matchValue, ParameterType::STRING);
            }

            if ($categoryId > 0) {
                $query->where($db->quoteName('c.catid') . ' = :matchArticleCategoryId')
                    ->bind(':matchArticleCategoryId', $categoryId, ParameterType::INTEGER);
            }
        }

        $db->setQuery($query, 0, 1);
        return $db->loadObject() ?: null;
    }

    /**
     * Load match-level team statistics.
     * @return array
     */
    public function getMatchStats(): array
    {
        $match = $this->loadMatch();
        if ($match === null) {
            return [];
        }

        $stats = [
            (int) $match->projectteam1_id => [],
            (int) $match->projectteam2_id => [],
        ];

        foreach ($this->loadMatchStatisticRows() as $stat) {
            $stats[(int) $stat->projectteam_id][(int) $stat->teamplayer_id][(int) $stat->statistic_id] = $stat->value;
        }

        return $stats;
    }

    /**
     * Aggregate player statistics recorded in this match.
     * @return array
     */
    public function getPlayersStats(): array
    {
        if ($this->playersBasicStats !== null) {
            return $this->playersBasicStats;
        }

        $stats = [];
        foreach ($this->loadMatchStatisticRows() as $stat) {
            $stats[(int) $stat->teamplayer_id][(int) $stat->statistic_id] = $stat->value;
        }

        return $this->playersBasicStats = $stats;
    }

    /**
     * Aggregate match events by participating player.
     * @return array
     */
    public function getPlayersEvents(): array
    {
        if ($this->playersEvents !== null) {
            return $this->playersEvents;
        }

        if ($this->matchId <= 0) {
            return $this->playersEvents = [];
        }

        $matchId = $this->matchId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match_event'))
            ->where($db->quoteName('match_id') . ' = :playerEventsMatchId')
            ->bind(':playerEventsMatchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        $events = [];
        foreach ($db->loadObjectList() ?: [] as $event) {
            $playerId = (int) ($event->teamplayer_id ?? 0);
            $eventTypeId = (int) ($event->event_type_id ?? 0);
            if ($playerId <= 0 || $eventTypeId <= 0) {
                continue;
            }

            $events[$playerId][$eventTypeId] = ($events[$playerId][$eventTypeId] ?? 0) + (float) ($event->event_sum ?? 0);
        }

        return $this->playersEvents = $events;
    }

    /**
     * Aggregate staff statistics recorded in the match.
     * @return array
     */
    public function getMatchStaffStats(): array
    {
        if ($this->staffBasicStats !== null) {
            return $this->staffBasicStats;
        }

        if ($this->matchId <= 0) {
            return $this->staffBasicStats = [];
        }

        $matchId = $this->matchId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match_staff_statistic'))
            ->where($db->quoteName('match_id') . ' = :staffStatsMatchId')
            ->bind(':staffStatsMatchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        $stats = [];
        foreach ($db->loadObjectList() ?: [] as $stat) {
            $staffId = (int) ($stat->team_staff_id ?? 0);
            $statisticId = (int) ($stat->statistic_id ?? 0);
            if ($staffId <= 0 || $statisticId <= 0) {
                continue;
            }
            $stats[$staffId][$statisticId] = $stat->value;
        }

        return $this->staffBasicStats = $stats;
    }

    /**
     * Build team positions for the configured playground schema.
     *
     * @param mixed $schema schema value.
     * @param mixed $which which value.
     * @return array
     */
    public function getPlaygroundSchema($schema, $which): array
    {
        $schema = trim((string) $schema);
        if ($schema === '') {
            return [];
        }

        $shortName = $which === 'gast' ? 'AWAY_POS' : 'HOME_POS';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('extended'))
            ->from($db->quoteName('#__sportsmanagement_rosterposition'))
            ->where($db->quoteName('name') . ' = :playgroundSchemaName')
            ->where($db->quoteName('short_name') . ' = :playgroundSchemaShortName')
            ->bind(':playgroundSchemaName', $schema, ParameterType::STRING)
            ->bind(':playgroundSchemaShortName', $shortName, ParameterType::STRING);
        $db->setQuery($query, 0, 1);
        $extended = $db->loadResult();

        if (!$extended) {
            return [];
        }

        $registry = new Registry();
        $registry->loadString((string) $extended);
        $positions = [];

        for ($index = 0, $position = 1; $index < 11; $index++, $position++) {
            $positions[$schema][$index][$which]['oben'] = $registry->get('COM_SPORTSMANAGEMENT_EXT_ROSTERPOSITIONS_' . $position . '_TOP');
            $positions[$schema][$index][$which]['links'] = $registry->get('COM_SPORTSMANAGEMENT_EXT_ROSTERPOSITIONS_' . $position . '_LEFT');
        }

        return $positions;
    }

    /**
     * Create or reuse the detailed match report data reader.
     * @return MatchreportDataModel
     */
    private function dataModel(): MatchreportDataModel
    {
        if (!$this->dataModel instanceof MatchreportDataModel) {
            $this->dataModel = SiteModelFactory::create(
                $this->siteApplication(),
                MatchreportDataModel::class,
                $this->databaseSelector
            );
        }

        return $this->dataModel;
    }

    /**
     * Create or reuse the match header data model.
     * @return MatchreportMatchDataModel
     */
    private function matchDataModel(): MatchreportMatchDataModel
    {
        if (!$this->matchDataModel instanceof MatchreportMatchDataModel) {
            $this->matchDataModel = SiteModelFactory::create(
                $this->siteApplication(),
                MatchreportMatchDataModel::class,
                $this->databaseSelector
            );
        }

        return $this->matchDataModel;
    }

    /**
     * Load and cache the current match record.
     * @return object|null
     */
    private function loadMatch(): ?object
    {
        if ($this->match !== null) {
            return $this->match;
        }

        if ($this->matchId <= 0) {
            return null;
        }

        $matchId = $this->matchId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match'))
            ->where($db->quoteName('id') . ' = :loadMatchId')
            ->bind(':loadMatchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $this->match = $db->loadObject() ?: null;

        return $this->match;
    }

    /**
     * Load raw match statistic rows for summary calculations.
     * @return array
     */
    private function loadMatchStatisticRows(): array
    {
        if ($this->matchId <= 0) {
            return [];
        }

        $matchId = $this->matchId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_match_statistic'))
            ->where($db->quoteName('match_id') . ' = :matchStatisticMatchId')
            ->bind(':matchStatisticMatchId', $matchId, ParameterType::INTEGER);
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }
}
