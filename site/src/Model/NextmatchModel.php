<?php
/**
 * Native Joomla 5/6 model for the public next-match view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking;
use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRankingTeamClass;

use Diddipoeler\Component\SportsManagement\Site\Legacy\LegacyBootstrap;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Native Joomla 5/6 model for the next-match view.
 *
 * Match, team, referee and history data use the component database resolver.
 * Rankings use the namespaced engine while maintaining template compatibility.
 */
final class NextmatchModel extends SportsManagementProjectModel
{
    private int $matchId = 0;
    private int $requestedMatchId = 0;
    private int $requestedProjectId = 0;
    private int $projectTeamId = 0;
    private int $showPics = 0;
    private int $databaseSelector = 0;
    private int $homeDivisionId = 0;
    private int $awayDivisionId = 0;

    private ?object $match = null;
    private ?array $teams = null;
    private ?array $ranking = null;

    /**
     * Initialise match, project-team, picture and database selection state.
     * @param array $config Joomla frontend model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);

        $input = $this->siteApplication()->getInput();
        $this->matchId = max(0, $input->getInt('mid', 0));
        $this->projectTeamId = max(0, $input->getInt('ptid', 0));
        $this->requestedMatchId = $this->matchId;
        $this->requestedProjectId = $this->projectId;
        $this->showPics = max(0, $input->getInt('pics', 0));
        $this->databaseSelector = $input->getInt('cfg_which_database', 0) === 1 ? 1 : 0;

        if ($this->projectTeamId > 0) {
            $this->getSpecifiedMatch($this->projectId, $this->projectTeamId, $this->matchId);
        }
    }

    /**
     * Return the selected SportsManagement database mode.
     * @return int Current database selector.
     */
    public function getDatabaseSelector(): int
    {
        return $this->databaseSelector;
    }

    /**
     * Rebind match reads and clear cached context when selecting another database.
     * @param int $selector Explicit database selector.
     * @return void
     */
    public function setDatabaseSelector(int $selector): void
    {
        $selector = $selector === 1 ? 1 : 0;
        parent::setDatabaseSelector($selector);
        if ($selector !== $this->databaseSelector) {
            $this->databaseSelector = $selector;
            if ($this->match !== null && $this->projectId === (int) $this->match->project_id) {
                $this->projectId = $this->requestedProjectId;
            }
            $this->matchId = $this->requestedMatchId;
            $this->match = null;
            $this->teams = null;
            $this->ranking = null;
            $this->homeDivisionId = 0;
            $this->awayDivisionId = 0;
            if ($this->projectTeamId > 0) {
                $this->getSpecifiedMatch($this->projectId, $this->projectTeamId, $this->matchId);
            }
        }
    }

    /**
     * Return whether next-match pictures are requested.
     * @return int Picture display option.
     */
    public function getShowPics(): int
    {
        return $this->showPics;
    }

    /**
     * Find a match for a project team or explicit match identifier.
     * @param int $projectId Selected project ID.
     * @param int $projectTeamId Selected project-team ID.
     * @param int $matchId Optional exact match ID.
     * @return object|null Selected match or null when unavailable.
     */
    public function getSpecifiedMatch(int $projectId, int $projectTeamId, int $matchId): ?object
    {
        if ($this->match !== null) {
            return $this->match;
        }

        $this->requestedProjectId = max(0, $projectId);
        $this->requestedMatchId = max(0, $matchId);
        $this->projectTeamId = max(0, $projectTeamId);

        $db = $this->getDatabase();
        $expiryTime = max(0, (int) ($this->getTemplateConfig('nextmatch')['expiry_time'] ?? 0));
        $query = $db->createQuery()
            ->select([
                'm.*',
                $db->quoteName('pt1.project_id'),
                $db->quoteName('r.roundcode'),
                $db->quoteName('pl.id', 'playground_slug_id'),
                $db->quoteName('pl.alias', 'playground_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt1')
                . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt2')
                . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_playground', 'pl')
                . ' ON ' . $db->quoteName('pl.id') . ' = ' . $db->quoteName('m.playground_id')
            )
            ->where($db->quoteName('m.match_date') . ' >= :expiryCutoff')
            ->where($db->quoteName('m.cancel') . ' = 0');

        $expiryCutoff = (new Date('now', new \DateTimeZone('UTC')))
            ->modify('-' . $expiryTime . ' minutes')
            ->toSql();
        $query->bind(':expiryCutoff', $expiryCutoff, ParameterType::STRING);

        if ($matchId > 0) {
            $query->where($db->quoteName('m.id') . ' = :specifiedMatchId')
                ->bind(':specifiedMatchId', $matchId, ParameterType::INTEGER);
        } else {
            $query->where(
                '(' . $db->quoteName('m.team1_result') . ' IS NULL'
                . ' OR ' . $db->quoteName('m.team2_result') . ' IS NULL)'
            );

            if ($projectTeamId > 0) {
                $query->where(
                    '(' . $db->quoteName('m.projectteam1_id') . ' = :specifiedHomeProjectTeamId'
                    . ' OR ' . $db->quoteName('m.projectteam2_id') . ' = :specifiedAwayProjectTeamId)'
                )->bind(
                    [':specifiedHomeProjectTeamId', ':specifiedAwayProjectTeamId'],
                    $projectTeamId,
                    ParameterType::INTEGER
                );
            } else {
                $query->where(
                    '(' . $db->quoteName('m.projectteam1_id') . ' > 0'
                    . ' OR ' . $db->quoteName('m.projectteam2_id') . ' > 0)'
                );
            }
        }

        if ($projectId > 0) {
            $query->where($db->quoteName('pt1.project_id') . ' = :specifiedProjectId')
                ->bind(':specifiedProjectId', $projectId, ParameterType::INTEGER);
        }

        $query->order($db->quoteName('m.match_date') . ' ASC');
        $db->setQuery($query, 0, 1);
        $this->match = $this->normaliseMatch($db->loadObject() ?: null);

        if ($this->match !== null) {
            $this->projectId = (int) $this->match->project_id;
            $this->matchId = (int) $this->match->id;
        }

        return $this->match;
    }

    /**
     * Read and cache the selected upcoming or specified match.
     * @return object|null Match record or null.
     */
    public function getMatch(): ?object
    {
        if ($this->match !== null) {
            return $this->match;
        }

        if ($this->matchId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                'm.*',
                $db->quoteName('pt1.project_id'),
                $db->quoteName('r.roundcode'),
                $db->quoteName('pl.id', 'playground_slug_id'),
                $db->quoteName('pl.alias', 'playground_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt1')
                . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_playground', 'pl')
                . ' ON ' . $db->quoteName('pl.id') . ' = ' . $db->quoteName('m.playground_id')
            )
            ->where($db->quoteName('m.id') . ' = :matchId');

        $matchId = $this->matchId;
        $query->bind(':matchId', $matchId, ParameterType::INTEGER);

        try {
            $db->setQuery($query, 0, 1);
            $this->match = $this->normaliseMatch($db->loadObject() ?: null);
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return null;
        }

        if ($this->match !== null) {
            $this->projectId = (int) $this->match->project_id;
        }

        return $this->match;
    }

    /**
     * Load the two project-team records for the selected match.
     * @return array<int,object>|null Home and away teams, or null.
     */
    public function getMatchTeams(): ?array
    {
        if ($this->teams !== null) {
            return $this->teams;
        }

        $match = $this->getMatch();
        if ($match === null) {
            return null;
        }

        $team1 = $this->loadProjectTeam((int) $match->projectteam1_id);
        $team2 = $this->loadProjectTeam((int) $match->projectteam2_id);

        if ($team1 === null || $team2 === null) {
            return null;
        }

        $this->homeDivisionId = (int) ($team1->division_id ?? 0);
        $this->awayDivisionId = (int) ($team2->division_id ?? 0);
        $this->teams = [$team1, $team2];

        return $this->teams;
    }

    /**
     * Read the referees assigned to the selected match.
     * @return array<int,object> Referee and position records.
     */
    public function getReferees(): array
    {
        $match = $this->getMatch();
        if ($match === null) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p.firstname'),
                $db->quoteName('p.nickname'),
                $db->quoteName('p.lastname'),
                $db->quoteName('p.country'),
                $db->quoteName('p.id', 'person_id'),
                $db->quoteName('pos.name', 'position_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match_referee', 'mr'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_referee', 'pref')
                . ' ON ' . $db->quoteName('mr.project_referee_id') . ' = ' . $db->quoteName('pref.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_person_id', 'spi')
                . ' ON ' . $db->quoteName('pref.person_id') . ' = ' . $db->quoteName('spi.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_person', 'p')
                . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('spi.person_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('mr.project_position_id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_position', 'pos')
                . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id')
            )
            ->where($db->quoteName('mr.match_id') . ' = :refereeMatchId')
            ->where($db->quoteName('p.published') . ' = 1');

        $refereeMatchId = (int) $match->id;
        $query->bind(':refereeMatchId', $refereeMatchId, ParameterType::INTEGER);
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Find the home team's largest win on home ground.
     * @return object|null Matching result or null.
     */
    public function getHomeHighestHomeWin(): ?object
    {
        return $this->highestForTeam(0, 'HOME', 'WIN');
    }

    /**
     * Find the away team's largest win on away ground.
     * @return object|null Matching result or null.
     */
    public function getAwayHighestHomeWin(): ?object
    {
        return $this->highestForTeam(1, 'AWAY', 'WIN');
    }

    /**
     * Find the home team's largest home defeat.
     * @return object|null Matching result or null.
     */
    public function getHomeHighestHomeDef(): ?object
    {
        return $this->highestForTeam(0, 'HOME', 'LOST');
    }

    /**
     * Find the away team's largest away defeat.
     * @return object|null Matching result or null.
     */
    public function getAwayHighestHomeDef(): ?object
    {
        return $this->highestForTeam(1, 'AWAY', 'LOST');
    }

    /**
     * Find the home team's largest away win.
     * @return object|null Matching result or null.
     */
    public function getHomeHighestAwayWin(): ?object
    {
        return $this->highestForTeam(0, 'AWAY', 'WIN');
    }

    /**
     * Find the away team's largest home win.
     * @return object|null Matching result or null.
     */
    public function getAwayHighestAwayWin(): ?object
    {
        return $this->highestForTeam(1, 'HOME', 'WIN');
    }

    /**
     * Find the home team's largest away defeat.
     * @return object|null Matching result or null.
     */
    public function getHomeHighestAwayDef(): ?object
    {
        return $this->highestForTeam(0, 'AWAY', 'LOST');
    }

    /**
     * Find the away team's largest home defeat.
     * @return object|null Matching result or null.
     */
    public function getAwayHighestAwayDef(): ?object
    {
        return $this->highestForTeam(1, 'HOME', 'LOST');
    }

    /**
     * Look up the largest win or defeat for a team and playing side.
     * @param int $teamId Team identifier.
     * @param string $whichTeam HOME or AWAY selection.
     * @param string $gameType WIN or LOST selection.
     * @return object|null Largest matching result or null.
     */
    public function _getHighestMatches(int $teamId, string $whichTeam, string $gameType): ?object
    {
        if ($teamId <= 0 || $this->projectId <= 0) {
            return null;
        }

        $whichTeam = strtoupper($whichTeam) === 'AWAY' ? 'AWAY' : 'HOME';
        $gameType = strtoupper($gameType) === 'LOST' ? 'LOST' : 'WIN';
        $db = $this->getDatabase();
        $projectId = $this->projectId;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id', 'mid'),
                $db->quoteName('m.team1_result', 'homegoals'),
                $db->quoteName('m.team2_result', 'awaygoals'),
                $db->quoteName('t1.name', 'hometeam'),
                $db->quoteName('t1.alias', 'home_alias'),
                $db->quoteName('t2.name', 'awayteam'),
                $db->quoteName('t2.alias', 'away_alias'),
                $db->quoteName('pt1.project_id', 'pid'),
                $db->quoteName('p.alias', 'project_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('m.round_id') . ' = ' . $db->quoteName('r.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id'))
            ->where($db->quoteName('pt1.project_id') . ' = :highestProjectId')
            ->where($db->quoteName('m.published') . ' = 1')
            ->where($db->quoteName('m.alt_decision') . ' = 0')
            ->bind(':highestProjectId', $projectId, ParameterType::INTEGER);

        if ($whichTeam === 'HOME') {
            $query->where($db->quoteName('t1.id') . ' = :highestHomeTeamId')
                ->bind(':highestHomeTeamId', $teamId, ParameterType::INTEGER);
            if ($gameType === 'WIN') {
                $query->where('(m.team1_result - m.team2_result > 0)')->order('(m.team1_result - m.team2_result) DESC');
            } else {
                $query->where('(m.team1_result - m.team2_result < 0)')->order('(m.team1_result - m.team2_result) ASC');
            }
        } else {
            $query->where($db->quoteName('t2.id') . ' = :highestAwayTeamId')
                ->bind(':highestAwayTeamId', $teamId, ParameterType::INTEGER);
            if ($gameType === 'WIN') {
                $query->where('(m.team2_result - m.team1_result > 0)')->order('(m.team2_result - m.team1_result) DESC');
            } else {
                $query->where('(m.team2_result - m.team1_result < 0)')->order('(m.team2_result - m.team1_result) ASC');
            }
        }

        $db->setQuery($query, 0, 1);
        $match = $db->loadObject() ?: null;

        if ($match !== null) {
            $matchId = (int) ($match->mid ?? 0);
            $homeAlias = (string) ($match->home_alias ?? '');
            $awayAlias = (string) ($match->away_alias ?? '');
            $match->match_slug = $matchId . ':' . $homeAlias . '_' . $awayAlias;
            $match->project_slug = (int) ($match->pid ?? 0) . ':' . (string) ($match->project_alias ?? '');
        }

        return $match;
    }

    /**
     * Combine historical head-to-head matches and shared projects.
     * @return array<int,object> Direct encounters and related fixtures.
     */
    public function getGames(): array
    {
        $teams = $this->getMatchTeams();
        if ($teams === null) {
            return [];
        }

        $team1Id = (int) ($teams[0]->team_id ?? 0);
        $team2Id = (int) ($teams[1]->team_id ?? 0);
        if ($team1Id <= 0 || $team2Id <= 0) {
            return [];
        }

        $result1 = $this->loadHeadToHeadGames($team1Id, $team2Id);
        $result2 = $this->loadHeadToHeadGames($team2Id, $team1Id);
        $usedProjectIds = [];

        foreach (array_merge($result1, $result2) as $row) {
            $projectId = (int) ($row->project_id ?? 0);
            if ($projectId > 0) {
                $usedProjectIds[$projectId] = $projectId;
            }
        }

        $result3 = $this->loadSharedProjectsWithoutMatches($team2Id, $team1Id, array_values($usedProjectIds));
        $result = array_merge($result1, $result2, $result3);

        usort($result, static function (object $a, object $b): int {
            $season = strnatcasecmp((string) ($b->seasonname ?? ''), (string) ($a->seasonname ?? ''));
            if ($season !== 0) {
                return $season;
            }

            $project = strnatcasecmp((string) ($a->project_name ?? ''), (string) ($b->project_name ?? ''));
            if ($project !== 0) {
                return $project;
            }

            return ((int) ($a->roundcode ?? 0)) <=> ((int) ($b->roundcode ?? 0));
        });

        return $result;
    }

    /**
     * Resolve project-team names from a supplied list of matches.
     * @param mixed $games Match rows passed by reference for compatibility.
     * @param array $config Optional team display settings.
     * @return array<int,object> Teams represented in the matches.
     */
    public function getTeamsFromMatches(&$games, $config = []): array
    {
        if (empty($games) || !is_iterable($games)) {
            return [];
        }

        $ids = [];
        foreach ($games as $match) {
            foreach ([(int) ($match->projectteam1_id ?? 0), (int) ($match->projectteam2_id ?? 0)] as $id) {
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('t.id'),
                $db->quoteName('t.name'),
                $db->quoteName('pt.id', 'ptid'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id'))
            ->whereIn($db->quoteName('pt.id'), array_values($ids), ParameterType::INTEGER);

        switch ((string) ($config['show_picture'] ?? '')) {
            case 'team_picture':
                $query->select($db->quoteName('t.picture', 'picture'));
                break;
            case 'projectteam_picture':
                $query->select($db->quoteName('st.picture', 'picture'));
                break;
            case 'logo_small':
                $query->select($db->quoteName('c.logo_small', 'picture'));
                break;
            case 'logo_middle':
                $query->select($db->quoteName('c.logo_middle', 'picture'));
                break;
            case 'logo_big':
                $query->select($db->quoteName('c.logo_big', 'picture'));
                break;
        }

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }

        $teams = [];
        foreach ($rows as $row) {
            $teams[(int) $row->ptid] = $row;
        }

        return $teams;
    }

    /**
     * Estimate home and away win or draw chances from team rankings.
     * @return array|null Calculated chances or null with insufficient history.
     */
    public function getChances(): ?array
    {
        $home = $this->getHomeRanked();
        $away = $this->getAwayRanked();
        $matches1 = (int) ($home->cnt_matches ?? 0);
        $matches2 = (int) ($away->cnt_matches ?? 0);

        if ($matches1 <= 0 || $matches2 <= 0) {
            return null;
        }

        $ax = (100 * (float) ($home->cnt_won ?? 0) / $matches1)
            + (100 * (float) ($away->cnt_lost ?? 0) / $matches2);
        $bx = (100 * (float) ($away->cnt_won ?? 0) / $matches2)
            + (100 * (float) ($home->cnt_lost ?? 0) / $matches1);
        $cx = ((float) ($home->sum_team1_result ?? 0) / $matches1)
            + ((float) ($away->sum_team2_result ?? 0) / $matches2);
        $dx = ((float) ($away->sum_team1_result ?? 0) / $matches2)
            + ((float) ($home->sum_team2_result ?? 0) / $matches1);
        $ex = $ax + $bx;
        $fx = $cx + $dx;

        if ($ex <= 0 || $fx <= 0) {
            return null;
        }

        $ax = round(10000 * $ax / $ex);
        $bx = round(10000 * $bx / $ex);
        $cx = round(10000 * $cx / $fx);
        $dx = round(10000 * $dx / $fx);

        return [
            number_format((($ax + $cx) / 200), 2, ',', '.'),
            number_format((($bx + $dx) / 200), 2, ',', '.'),
        ];
    }

    /**
     * Return the home team's ranking or a blank ranking record.
     * @return object Home team ranking data.
     */
    public function getHomeRanked(): object
    {
        return $this->getRankedTeam(0);
    }

    /**
     * Return the away team's ranking or a blank ranking record.
     * @return object Away team ranking data.
     */
    public function getAwayRanked(): object
    {
        return $this->getRankedTeam(1);
    }

    /**
     * Load and cache rankings through the legacy ranking adapter.
     * @return array Project team rankings indexed by project-team ID.
     */
    public function _getRanking(): array
    {
        if ($this->ranking !== null) {
            return $this->ranking;
        }

        $project = $this->getProject();
        if ($project === null) {
            return [];
        }

        LegacyBootstrap::bootForView('nextmatch');
        if (!class_exists(JSMRanking::class)) {
            return [];
        }

        $divisionId = $this->homeDivisionId === $this->awayDivisionId ? $this->homeDivisionId : 0;
        $ranking = JSMRanking::getNativeInstance($this, $project, $this->databaseSelector);
        $this->ranking = $ranking->getRanking(
            0,
            $this->getCurrentRound(),
            $divisionId,
            $this->databaseSelector
        ) ?: [];

        return $this->ranking;
    }

    /**
     * Load each team's configured number of previous games.
     * @param array $config Display settings for recent matches.
     * @return array<int,array> Recent matches by project-team ID.
     */
    public function getPreviousX($config = []): array
    {
        $match = $this->getMatch();
        if ($match === null) {
            return [];
        }

        return [
            (int) $match->projectteam1_id => $this->_getTeamPreviousX((int) $match->roundcode, (int) $match->projectteam1_id, $config),
            (int) $match->projectteam2_id => $this->_getTeamPreviousX((int) $match->roundcode, (int) $match->projectteam2_id, $config),
        ];
    }

    /**
     * Load one project's team matches before the selected round.
     * @param int $currentRoundCode Current round code.
     * @param int $projectTeamId Project-team identifier.
     * @param array $config Optional recent-match settings.
     * @return array<int,object> Recent matches in display order.
     */
    public function _getTeamPreviousX(int $currentRoundCode, int $projectTeamId, $config = []): array
    {
        $config = is_array($config) && $config !== [] ? $config : $this->getTemplateConfig('nextmatch');
        $limit = max(0, (int) ($config['nb_previous'] ?? 0));
        if ($projectTeamId <= 0 || $limit === 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id'),
                $db->quoteName('m.match_date'),
                $db->quoteName('m.team1_result'),
                $db->quoteName('m.team2_result'),
                $db->quoteName('m.show_report'),
                $db->quoteName('m.projectteam1_id'),
                $db->quoteName('m.projectteam2_id'),
                $db->quoteName('r.project_id'),
                $db->quoteName('r.id', 'roundid'),
                $db->quoteName('r.roundcode'),
                $db->quoteName('r.alias', 'round_alias'),
                $db->quoteName('p.alias', 'project_alias'),
                $db->quoteName('t1.alias', 'home_alias'),
                $db->quoteName('t2.alias', 'away_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c1') . ' ON ' . $db->quoteName('c1.id') . ' = ' . $db->quoteName('t1.club_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c2') . ' ON ' . $db->quoteName('c2.id') . ' = ' . $db->quoteName('t2.club_id'))
            ->where($db->quoteName('r.roundcode') . ' < :previousRoundCode')
            ->where(
                '(' . $db->quoteName('m.projectteam1_id') . ' = :previousHomeProjectTeamId'
                . ' OR ' . $db->quoteName('m.projectteam2_id') . ' = :previousAwayProjectTeamId)'
            )
            ->where($db->quoteName('m.published') . ' = 1')
            ->order($db->quoteName('r.roundcode') . ' DESC')
            ->bind(':previousRoundCode', $currentRoundCode, ParameterType::INTEGER)
            ->bind(
                [':previousHomeProjectTeamId', ':previousAwayProjectTeamId'],
                $projectTeamId,
                ParameterType::INTEGER
            );

        switch ((string) ($config['show_picture'] ?? '')) {
            case 'team_picture':
                $query->select([$db->quoteName('t1.picture', 'home_picture'), $db->quoteName('t2.picture', 'away_picture')]);
                break;
            case 'projectteam_picture':
                $query->select([$db->quoteName('st1.picture', 'home_picture'), $db->quoteName('st2.picture', 'away_picture')]);
                break;
            case 'logo_small':
                $query->select([$db->quoteName('c1.logo_small', 'home_picture'), $db->quoteName('c2.logo_small', 'away_picture')]);
                break;
            case 'logo_middle':
                $query->select([$db->quoteName('c1.logo_middle', 'home_picture'), $db->quoteName('c2.logo_middle', 'away_picture')]);
                break;
            case 'logo_big':
                $query->select([$db->quoteName('c1.logo_big', 'home_picture'), $db->quoteName('c2.logo_big', 'away_picture')]);
                break;
        }

        try {
            $db->setQuery($query, 0, $limit);
            $rows = $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'error');
            return [];
        }

        foreach ($rows as $row) {
            $matchId = (int) ($row->id ?? 0);
            $homeAlias = (string) ($row->home_alias ?? '');
            $awayAlias = (string) ($row->away_alias ?? '');
            $row->match_slug = $matchId . ':' . $homeAlias . '_' . $awayAlias;
            $row->project_slug = (int) ($row->project_id ?? 0) . ':' . (string) ($row->project_alias ?? '');
            $row->round_slug = (int) ($row->roundid ?? 0) . ':' . (string) ($row->round_alias ?? '');
        }

        return array_reverse($rows);
    }

    /**
     * Resolve the specified side's largest result for this fixture.
     * @param int $index Zero-based match team index.
     * @param string $whichTeam HOME or AWAY side.
     * @param string $gameType WIN or LOST selection.
     * @return object|null Historical match or null.
     */
    private function highestForTeam(int $index, string $whichTeam, string $gameType): ?object
    {
        $teams = $this->getMatchTeams();
        if ($teams === null || !isset($teams[$index])) {
            return null;
        }

        return $this->_getHighestMatches((int) ($teams[$index]->team_id ?? 0), $whichTeam, $gameType);
    }

    /**
     * Find a team's ranking or create a compatibility fallback.
     * @param int $index Zero-based match team index.
     * @return object Ranking data or empty ranking record.
     */
    private function getRankedTeam(int $index): object
    {
        $match = $this->getMatch();
        $teams = $this->getMatchTeams();
        $rankings = $teams === null ? [] : $this->_getRanking();
        $projectTeamId = $match === null
            ? 0
            : (int) ($index === 0 ? $match->projectteam1_id : $match->projectteam2_id);

        if ($projectTeamId > 0 && isset($rankings[$projectTeamId])) {
            return $rankings[$projectTeamId];
        }

        LegacyBootstrap::bootForView('nextmatch');
        if (class_exists(JSMRankingTeamClass::class)) {
            return new JSMRankingTeamClass(0);
        }

        return (object) [
            'cnt_matches' => 0,
            'cnt_won' => 0,
            'cnt_lost' => 0,
            'cnt_draw' => 0,
            'sum_team1_result' => 0,
            'sum_team2_result' => 0,
        ];
    }

    /**
     * Normalise match start time and playground route slug.
     * @param object|null $match Loaded match row.
     * @return object|null Updated match or null.
     */
    private function normaliseMatch(?object $match): ?object
    {
        if ($match === null) {
            return null;
        }

        $timePresent = trim((string) ($match->time_present ?? ''));
        if (preg_match('/^\d{2}:\d{2}/', $timePresent) === 1) {
            $match->time_present = substr($timePresent, 0, 5);
        }

        $playgroundId = (int) ($match->playground_slug_id ?? 0);
        $match->playground_slug = $playgroundId > 0
            ? $playgroundId . ':' . (string) ($match->playground_alias ?? '')
            : '';

        return $match;
    }

    /**
     * Find and enrich the selected project-team record.
     * @param int $projectTeamId Project-team identifier.
     * @return object|null Team record or null.
     */
    private function loadProjectTeam(int $projectTeamId): ?object
    {
        if ($projectTeamId <= 0) {
            return null;
        }

        foreach ($this->getProjectTeams(0) as $team) {
            if ((int) ($team->projectteamid ?? 0) === $projectTeamId) {
                return $team;
            }
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt.id', 'projectteamid'),
                $db->quoteName('pt.division_id'),
                $db->quoteName('pt.picture', 'projectteam_picture'),
                $db->quoteName('pt.project_id'),
                $db->quoteName('st.team_id'),
                $db->quoteName('t.id'),
                $db->quoteName('t.name'),
                $db->quoteName('t.short_name'),
                $db->quoteName('t.middle_name'),
                $db->quoteName('t.club_id'),
                $db->quoteName('t.picture', 'team_picture'),
                $db->quoteName('c.name', 'club_name'),
                $db->quoteName('c.logo_small'),
                $db->quoteName('c.logo_middle'),
                $db->quoteName('c.logo_big'),
                $db->quoteName('t.alias', 'team_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('st.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('t.club_id'))
            ->where($db->quoteName('pt.id') . ' = :projectTeamLookupId')
            ->bind(':projectTeamLookupId', $projectTeamId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $team = $db->loadObject() ?: null;

        if ($team !== null) {
            $teamAlias = (string) ($team->team_alias ?? '');
            $team->team_slug = (int) ($team->id ?? 0) . ':' . $teamAlias;
            $team->projectteam_slug = (int) ($team->projectteamid ?? 0) . ':' . $teamAlias;
        }

        return $team;
    }

    /**
     * Find direct head-to-head fixtures for an ordered pair of teams.
     * @param int $homeTeamId Home team identifier.
     * @param int $awayTeamId Away team identifier.
     * @return array<int,object> Past encounters.
     */
    private function loadHeadToHeadGames(int $homeTeamId, int $awayTeamId): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id'),
                $db->quoteName('m.match_date'),
                $db->quoteName('m.team1_result'),
                $db->quoteName('m.team2_result'),
                $db->quoteName('m.show_report'),
                $db->quoteName('m.projectteam1_id'),
                $db->quoteName('m.projectteam2_id'),
                $db->quoteName('m.time_present'),
                $db->quoteName('pt1.project_id'),
                $db->quoteName('s.name', 'seasonname'),
                $db->quoteName('s.id', 'season_id'),
                $db->quoteName('l.name', 'leaguename'),
                $db->quoteName('l.id', 'league_id'),
                $db->quoteName('p.name', 'project_name'),
                $db->quoteName('p.id', 'prid'),
                $db->quoteName('p.alias', 'project_alias'),
                $db->quoteName('r.id', 'roundid'),
                $db->quoteName('r.roundcode'),
                $db->quoteName('r.name', 'mname'),
                $db->quoteName('r.alias', 'round_alias'),
                $db->quoteName('t1.id', 'team1_id'),
                $db->quoteName('t1.alias', 'team1_alias'),
                $db->quoteName('t2.id', 'team2_id'),
                $db->quoteName('t2.alias', 'team2_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('pt1.id') . ' = ' . $db->quoteName('m.projectteam1_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.id') . ' = ' . $db->quoteName('m.projectteam2_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pt1.project_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_league', 'l') . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('p.league_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season', 's') . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('p.season_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('m.round_id') . ' = ' . $db->quoteName('r.id'))
            ->where($db->quoteName('st1.team_id') . ' = :historyHomeTeamId')
            ->where($db->quoteName('st2.team_id') . ' = :historyAwayTeamId')
            ->where($db->quoteName('p.published') . ' = 1')
            ->where($db->quoteName('m.published') . ' = 1')
            ->order([$db->quoteName('s.name') . ' DESC', $db->quoteName('m.match_date') . ' ASC'])
            ->bind(':historyHomeTeamId', $homeTeamId, ParameterType::INTEGER)
            ->bind(':historyAwayTeamId', $awayTeamId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $timePresent = trim((string) ($row->time_present ?? ''));
                if (preg_match('/^\d{2}:\d{2}/', $timePresent) === 1) {
                    $row->time_present = substr($timePresent, 0, 5);
                }

                $matchId = (int) ($row->id ?? 0);
                $homeAlias = (string) ($row->team1_alias ?? '');
                $awayAlias = (string) ($row->team2_alias ?? '');
                $row->match_slug = $matchId . ':' . $homeAlias . '_' . $awayAlias;
                $row->project_slug = (int) ($row->prid ?? 0) . ':' . (string) ($row->project_alias ?? '');
                $row->round_slug = (int) ($row->roundid ?? 0) . ':' . (string) ($row->round_alias ?? '');
            }

            return $rows;
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'notice');
            return [];
        }
    }

    /**
     * Find projects shared by teams without a previous encounter.
     * @param int $homeTeamId First team identifier.
     * @param int $awayTeamId Second team identifier.
     * @param array<int> $excludedProjectIds Projects already represented by matches.
     * @return array<int,object> Additional shared project records.
     */
    private function loadSharedProjectsWithoutMatches(int $homeTeamId, int $awayTeamId, array $excludedProjectIds): array
    {
        $db = $this->getDatabase();
        $projectType = 'SIMPLE_LEAGUE';
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pt1.project_id'),
                $db->quoteName('pt1.id', 'projectteam1_id'),
                $db->quoteName('pt2.id', 'projectteam2_id'),
                $db->quoteName('s.name', 'seasonname'),
                $db->quoteName('s.id', 'season_id'),
                $db->quoteName('l.name', 'leaguename'),
                $db->quoteName('l.id', 'league_id'),
                $db->quoteName('p.name', 'project_name'),
                $db->quoteName('p.id', 'prid'),
                $db->quoteName('p.alias', 'project_alias'),
                $db->quoteName('t1.id', 'team1_id'),
                $db->quoteName('t2.id', 'team2_id'),
                $db->quote(Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY1') . ':' . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY2')) . ' AS round_slug',
                $db->quote(Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY1') . ':' . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY2')) . ' AS roundid',
                $db->quote(Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY1') . ':' . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_HISTORY2')) . ' AS roundcode',
                $db->quote('0000-00-00 00:00:00') . ' AS match_date',
            ])
            ->from($db->quoteName('#__sportsmanagement_project_team', 'pt1'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('pt2.project_id') . ' = ' . $db->quoteName('pt1.project_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pt1.project_id') . ' AND ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pt2.project_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_league', 'l') . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('p.league_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season', 's') . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('p.season_id'))
            ->where($db->quoteName('st1.team_id') . ' = :sharedHomeTeamId')
            ->where($db->quoteName('st2.team_id') . ' = :sharedAwayTeamId')
            ->where($db->quoteName('p.published') . ' = 1')
            ->where($db->quoteName('p.project_type') . ' = :sharedProjectType')
            ->bind(':sharedHomeTeamId', $homeTeamId, ParameterType::INTEGER)
            ->bind(':sharedAwayTeamId', $awayTeamId, ParameterType::INTEGER)
            ->bind(':sharedProjectType', $projectType, ParameterType::STRING);

        if ($excludedProjectIds !== []) {
            $excludedProjectIds = array_values(array_filter(array_map('intval', $excludedProjectIds)));
            if ($excludedProjectIds !== []) {
                $excludedProjectPlaceholders = $query->bindArray($excludedProjectIds, ParameterType::INTEGER);
                $query->where(
                    $db->quoteName('p.id') . ' NOT IN (' . implode(',', $excludedProjectPlaceholders) . ')'
                );
            }
        }

        $query->order($db->quoteName('s.name') . ' DESC');

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $row->project_slug = (int) ($row->prid ?? 0) . ':' . (string) ($row->project_alias ?? '');
            }

            return $rows;
        } catch (Throwable $e) {
            $this->siteApplication()->enqueueMessage(Text::_(__METHOD__ . ' ' . $e->getMessage()), 'notice');
            return [];
        }
    }
}