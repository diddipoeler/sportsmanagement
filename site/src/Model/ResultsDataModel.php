<?php
/**
 * Native Joomla 5/6 reader for the regular results view.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Native Joomla 5/6 reader for the regular results view.
 *
 * Match edit/ACL behaviour remains in the legacy Results model for now.
 * Project, round, team, event, match and referee-position reads live here so
 * they use the selected SportsManagement database through SportsManagementModel.
 */
final class ResultsDataModel extends SportsManagementProjectModel
{
    /**
     * Initialise the native Joomla 5/6 results data reader.
     * Forwards configuration and the optional MVC factory to the shared project model so reads use its selected component database.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional MVC dependency factory.
     * @return void
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);
    }

    /**
     * Override URL-derived context for compatibility callers such as modules.
     */
    public function setProjectId(int $projectId): void
    {
        $this->projectId = max(0, $projectId);
    }

    /**
     * Select a division to filter results and their related records.
     * Normalises negative identifiers to zero, the convention used for an unrestricted division selection.
     * @param int $divisionId Selected division or zero for all.
     * @return void
     */
    public function setDivisionId(int $divisionId): void
    {
        $this->divisionId = max(0, $divisionId);
    }

    /**
     * Look up a saved round code for the selected project.
     * Rejects nonpositive round IDs and performs a bound single-row lookup, optionally restricted to the current project.
     * @param int $roundId Round identifier.
     * @return string Round code or an empty string when missing or unreadable.
     */
    public function getRoundCode(int $roundId): string
    {
        if ($roundId <= 0) {
            return '';
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('roundcode'))
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('id') . ' = :roundCodeId')
            ->bind(':roundCodeId', $roundId, ParameterType::INTEGER);

        if ($this->projectId > 0) {
            $projectId = $this->projectId;
            $query->where($db->quoteName('project_id') . ' = :roundCodeProjectId')
                ->bind(':roundCodeProjectId', $projectId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query, 0, 1);
            return (string) ($db->loadResult() ?? '');
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return '';
        }
    }

    /**
     * Create the translated round options for the current project.
     * Fetches rounds by bound project ID, restricts sort direction to ASC/DESC, and populates slug, value and display text.
     * @param string $ordering Round-code sort direction (ASC or DESC).
     * @return array Round option records, empty when none are available.
     */
    public function getRoundOptions(string $ordering = 'ASC'): array
    {
        if ($this->projectId <= 0) {
            return [];
        }

        $direction = strtoupper($ordering) === 'DESC' ? 'DESC' : 'ASC';
        $db = $this->getDatabase();
        $matchdayName = Text::_('COM_SPORTSMANAGEMENT_MATCHDAY_NAME');
        $projectId = $this->projectId;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('alias'),
                $db->quoteName('name'),
                $db->quoteName('round_date_first'),
                $db->quoteName('id', 'value'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :roundOptionsProjectId')
            ->bind(':roundOptionsProjectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('roundcode') . ' ' . $direction);

        try {
            $db->setQuery($query);
            $rows = $db->loadObjectList() ?: [];

            foreach ($rows as $row) {
                $alias = (string) ($row->alias ?? '');
                $row->slug = (string) (int) ($row->id ?? 0) . ($alias !== '' ? ':' . $alias : '');
                $name = trim((string) ($row->name ?? ''));
                $row->text = $name === ''
                    ? $matchdayName . ' ' . (int) ($row->id ?? 0)
                    : $name . ' (' . (string) ($row->round_date_first ?? '') . ')';
            }

            return $rows;
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /** Preserve the legacy id-keyed event list used by results templates. */
    public function getProjectEvents(int $positionId = 0): array
    {
        if ($this->projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $projectId = $this->projectId;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('et.id'),
                $db->quoteName('et.name'),
                $db->quoteName('et.icon'),
            ])
            ->from($db->quoteName('#__sportsmanagement_eventtype', 'et'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_position_eventtype', 'pet')
                . ' ON ' . $db->quoteName('pet.eventtype_id') . ' = ' . $db->quoteName('et.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('pet.position_id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :eventProjectId')
            ->bind(':eventProjectId', $projectId, ParameterType::INTEGER)
            ->group([
                $db->quoteName('et.id'),
                $db->quoteName('et.name'),
                $db->quoteName('et.icon'),
            ]);

        if ($positionId > 0) {
            $query->where($db->quoteName('ppos.position_id') . ' = :eventPositionId')
                ->bind(':eventPositionId', $positionId, ParameterType::INTEGER);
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
     * Index teams in the project by their project-team identifiers.
     * Uses the division-aware team reader and drops records without a positive project-team ID to avoid invalid array keys.
     * @param int $divisionId Optional division restriction.
     * @return array<int, object> Team records keyed by project-team ID.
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
     * Build the regular results match query without legacy global DB helpers.
     *
     * The returned query deliberately does not carry a limit. Callers that use
     * Joomla list pagination can apply their own start/limit to the same query.
     */
    public function getResultsQuery(
        int $roundId = 0,
        int $divisionId = 0,
        $params = null,
        int $teamId = 0
    ) {
        $project = $this->getProject();
        if (!$project) {
            return false;
        }

        if ($roundId <= 0) {
            $roundId = (int) ($project->current_round ?? 0);
        }

        $db = $this->getDatabase();
        $resultsProjectId = (int) $project->id;
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m') . '.*',
                $db->quoteName('playground.name', 'playground_name'),
                $db->quoteName('playground.short_name', 'playground_short_name'),
                $db->quoteName('playground.address', 'playground_address'),
                $db->quoteName('playground.zipcode', 'playground_zipcode'),
                $db->quoteName('playground.city', 'playground_city'),
                $db->quoteName('pt1.project_id'),
                $db->quoteName('d1.name', 'divhome'),
                $db->quoteName('d1.id', 'divhomeid'),
                $db->quoteName('d2.name', 'divaway'),
                $db->quoteName('d2.id', 'divawayid'),
                $db->quoteName('t1.alias', 'home_alias'),
                $db->quoteName('t2.alias', 'away_alias'),
                $db->quoteName('p.id', 'project_slug_id'),
                $db->quoteName('p.alias', 'project_alias'),
                $db->quoteName('r.id', 'round_slug_id'),
                $db->quoteName('r.alias', 'round_alias'),
                $db->quoteName('playground.id', 'playground_slug_id'),
                $db->quoteName('playground.alias', 'playground_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('m.round_id') . ' = ' . $db->quoteName('r.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('m.projectteam1_id') . ' = ' . $db->quoteName('pt1.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('m.projectteam2_id') . ' = ' . $db->quoteName('pt2.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c1') . ' ON ' . $db->quoteName('c1.id') . ' = ' . $db->quoteName('t1.club_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c2') . ' ON ' . $db->quoteName('c2.id') . ' = ' . $db->quoteName('t2.club_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_division', 'd1') . ' ON ' . $db->quoteName('m.division_id') . ' = ' . $db->quoteName('d1.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_division', 'd2') . ' ON ' . $db->quoteName('m.division_id') . ' = ' . $db->quoteName('d2.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_playground', 'playground') . ' ON ' . $db->quoteName('playground.id') . ' = ' . $db->quoteName('m.playground_id'))
            ->where($db->quoteName('m.published') . ' = 1')
            ->where($db->quoteName('r.project_id') . ' = :resultsProjectId')
            ->bind(':resultsProjectId', $resultsProjectId, ParameterType::INTEGER)
            ->order([
                $db->quoteName('m.match_date') . ' ASC',
                $db->quoteName('m.match_number') . ' ASC',
            ]);

        if ($params && method_exists($params, 'get')) {
            $pictureField = $this->normaliseField(
                (string) $params->get('picture_type', 'logo_small'),
                ['logo_small', 'logo_middle', 'logo_big'],
                'logo_small'
            );
            $teamNameField = $this->normaliseField(
                (string) $params->get('team_names', 'name'),
                ['name', 'short_name', 'middle_name'],
                'name'
            );

            $query->select([
                $db->quoteName('c1.' . $pictureField, 'logohome'),
                $db->quoteName('c2.' . $pictureField, 'logoaway'),
                $db->quoteName('t1.' . $teamNameField, 'teamhome'),
                $db->quoteName('t2.' . $teamNameField, 'teamaway'),
            ]);

            if ((int) $params->get('use_fav', 0) === 1) {
                $favoriteIds = array_values(array_unique(array_filter(
                    array_map('intval', explode(',', (string) ($project->fav_team ?? ''))),
                    static fn (int $id): bool => $id > 0
                )));
                if ($favoriteIds) {
                    $homeFavoriteIds = $favoriteIds;
                    $awayFavoriteIds = $favoriteIds;
                    $homeFavoriteKeys = $query->bindArray($homeFavoriteIds, ParameterType::INTEGER);
                    $awayFavoriteKeys = $query->bindArray($awayFavoriteIds, ParameterType::INTEGER);
                    $query->where(
                        '(' . $db->quoteName('t1.id') . ' IN (' . implode(',', $homeFavoriteKeys) . ')'
                        . ' OR ' . $db->quoteName('t2.id') . ' IN (' . implode(',', $awayFavoriteKeys) . '))'
                    );
                }
            }

            if ((int) $params->get('project_season', 0) === 0) {
                $query->where($db->quoteName('r.id') . ' = :resultsRoundId')
                    ->bind(':resultsRoundId', $roundId, ParameterType::INTEGER);
            }
        } else {
            $query->where($db->quoteName('r.id') . ' = :resultsRoundId')
                ->bind(':resultsRoundId', $roundId, ParameterType::INTEGER);
        }

        if ($teamId > 0) {
            $query->where(
                '(' . $db->quoteName('st1.team_id') . ' = :homeTeamId'
                . ' OR ' . $db->quoteName('st2.team_id') . ' = :awayTeamId)'
            )->bind([':homeTeamId', ':awayTeamId'], $teamId, ParameterType::INTEGER);
        }

        if ($divisionId > 0) {
            $query->where(
                '(' . $db->quoteName('d1.id') . ' = :homeDivisionId'
                . ' OR ' . $db->quoteName('d1.parent_id') . ' = :homeParentDivisionId'
                . ' OR ' . $db->quoteName('d2.id') . ' = :awayDivisionId'
                . ' OR ' . $db->quoteName('d2.parent_id') . ' = :awayParentDivisionId)'
            )->bind(
                [':homeDivisionId', ':homeParentDivisionId', ':awayDivisionId', ':awayParentDivisionId'],
                $divisionId,
                ParameterType::INTEGER
            );
        }

        return $query;
    }

    /** Preserve the legacy id-keyed match result contract. */
    public function getResultsRows(
        int $roundId = 0,
        int $divisionId = 0,
        $params = null,
        int $teamId = 0,
        int $offset = 0,
        int $limit = 0
    ): array {
        $query = $this->getResultsQuery($roundId, $divisionId, $params, $teamId);
        if (!$query) {
            return [];
        }

        try {
            $this->getDatabase()->setQuery($query, max(0, $offset), max(0, $limit));
            $rows = $this->getDatabase()->loadObjectList('id') ?: [];

            foreach ($rows as $row) {
                $timePresent = trim((string) ($row->time_present ?? ''));
                if (preg_match('/^\d{2}:\d{2}/', $timePresent) === 1) {
                    $row->time_present = substr($timePresent, 0, 5);
                }

                $matchId = (int) ($row->id ?? 0);
                $homeAlias = trim((string) ($row->home_alias ?? ''));
                $awayAlias = trim((string) ($row->away_alias ?? ''));
                $row->slug = $homeAlias !== '' && $awayAlias !== ''
                    ? $matchId . ':' . $homeAlias . '_' . $awayAlias
                    : (string) $matchId;
                $row->project_slug = (int) ($row->project_slug_id ?? 0) . ':' . (string) ($row->project_alias ?? '');
                $row->round_slug = (int) ($row->round_slug_id ?? 0) . ':' . (string) ($row->round_alias ?? '');
                $playgroundId = (int) ($row->playground_slug_id ?? 0);
                $row->playground_slug = $playgroundId > 0
                    ? $playgroundId . ':' . (string) ($row->playground_alias ?? '')
                    : '';
            }

            return $rows;
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /**
     * Return project position options in the same shape as the legacy
     * sportsmanagementModelMatch::getProjectPositionsOptions() helper.
     */
    public function getProjectPositionsOptions(
        int $positionId = 0,
        int $personType = 1,
        int $projectId = 0
    ): array {
        $projectId = $projectId > 0 ? $projectId : $this->projectId;

        if ($projectId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppos.id', 'value'),
                $db->quoteName('pos.name', 'text'),
                $db->quoteName('pos.id', 'posid'),
                $db->quoteName('pos.id', 'pposid'),
            ])
            ->from($db->quoteName('#__sportsmanagement_position', 'pos'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_position', 'ppos')
                . ' ON ' . $db->quoteName('ppos.position_id') . ' = ' . $db->quoteName('pos.id')
            )
            ->where($db->quoteName('ppos.project_id') . ' = :positionProjectId')
            ->where($db->quoteName('pos.persontype') . ' = :personType')
            ->bind(':positionProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':personType', $personType, ParameterType::INTEGER)
            ->order($db->quoteName('pos.ordering') . ' ASC');

        if ($positionId > 0) {
            $query->where($db->quoteName('ppos.position_id') . ' = :positionId')
                ->bind(':positionId', $positionId, ParameterType::INTEGER);
        }

        try {
            $db->setQuery($query);
            return $db->loadObjectList() ?: [];
        } catch (Throwable $e) {
            $this->reportDatabaseError($e);
            return [];
        }
    }

    /**
     * Validate a requested SQL field against an explicit allowlist.
     * Returns the safe fallback when the requested identifier is not one of the permitted field names.
     * @param string $value Requested field.
     * @param array $allowed Allowed column identifiers.
     * @param string $fallback Safe default column identifier.
     * @return string Allowed field name or fallback.
     */
    private function normaliseField(string $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    /**
     * Notify the frontend when a results database query fails.
     * Writes exception diagnostics to Joomla's private log and displays a generic error instead of leaking SQL or connection details to visitors.
     * @param Throwable $e Exception raised while reading results data.
     * @return void
     */
    private function reportDatabaseError(Throwable $e): void
    {
        Log::add(
            'SportsManagement results read failed: ' . $e->getMessage(),
            Log::ERROR,
            'com_sportsmanagement'
        );

        // Never send SQL statements, connection details or exception text to visitors.
        $this->siteApplication()->enqueueMessage(
            Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            'error'
        );
    }
}
