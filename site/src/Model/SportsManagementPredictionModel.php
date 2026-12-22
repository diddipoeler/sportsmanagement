<?php
/**
 * Base model for native Joomla 5/6 SportsManagement prediction models.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\PredictionScoringService;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

abstract class SportsManagementPredictionModel extends SportsManagementModel
{
    protected int $predictionGameId = 0;
    protected int $predictionMemberId = 0;
    protected int $projectId = 0;
    protected int $roundId = 0;
    protected int $fromRoundId = 0;
    protected int $toRoundId = 0;
    protected int $groupId = 0;
    protected int $groupRank = 0;
    protected int $joomlaUserId = 0;
    protected int $databaseSelector = 0;
    protected int $isNewMember = 0;
    protected int $tippEntryDone = 0;
    protected int $type = 0;
    protected int $page = 1;
    private array $requestedSelection = [];

    /**
     * Initialise the prediction model from the active Joomla site request.
     * Delegates to Joomla's database model constructor, reads prediction game, member, project, round, group and display parameters from the current request, and sets the selected database context.
     * @param array $config Joomla model configuration settings.
     * @param MVCFactoryInterface|null $factory Optional Joomla MVC factory instance.
     * @return void Initialises the prediction request state.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);

        $input = $this->siteApplication()->getInput();
        $selection = new PredictionScoringService();
        $this->predictionGameId = $selection->selectionId($input->get('prediction_id', 0, 'raw'));
        $this->predictionMemberId = $selection->selectionId($input->get('uid', 0, 'raw'));
        $this->projectId = $selection->selectionId($input->get('pj', 0, 'raw'));
        $this->roundId = $selection->selectionId($input->get('r', 0, 'raw'));
        $this->fromRoundId = $selection->selectionId($input->get('from', $this->roundId, 'raw'));
        $this->toRoundId = $selection->selectionId($input->get('to', $this->roundId, 'raw'));
        $this->groupId = $selection->selectionId($input->get('pggroup', 0, 'raw'));
        $this->groupRank = $input->getInt('pggrouprank', 0);
        $this->joomlaUserId = $selection->selectionId($input->get('juid', 0, 'raw'));
        $this->databaseSelector = $selection->databaseSelector($input->get('cfg_which_database', 0, 'raw'));
        $this->isNewMember = $input->getInt('s', 0);
        $this->tippEntryDone = $input->getInt('eok', 0);
        $this->type = $input->getInt('type', 0);
        $this->page = max(1, $input->getInt('page', 1));
        $this->captureRequestedSelection();
    }

    /**
     * Apply the historical static prediction context to a native model instance.
     */
    public function setLegacyContext(
        int $predictionGameId = 0,
        int $predictionMemberId = 0,
        int $projectId = 0,
        int $roundId = 0,
        int $databaseSelector = 0
    ): void {
        $this->predictionGameId = max(0, $predictionGameId);
        $this->predictionMemberId = max(0, $predictionMemberId);
        $this->projectId = max(0, $projectId);
        $this->roundId = max(0, $roundId);
        // Explicit callers must not inherit a range from another game or project.
        $this->fromRoundId = $this->roundId;
        $this->toRoundId = $this->roundId;
        $this->captureRequestedSelection();
        $this->setDatabaseSelector($databaseSelector);
    }

    /**
     * Rebind the native prediction database and discard context-dependent data.
     * @param int $selector Main or alternate database selector.
     * @return void
     */
    public function setDatabaseSelector(int $selector): void
    {
        $selector = $selector === 1 ? 1 : 0;
        parent::setDatabaseSelector($selector);
        $this->databaseSelector = $selector;
        foreach ($this->requestedSelection as $property => $value) {
            $this->$property = $value;
        }
        $this->clearPredictionCaches();
    }

    /**
     * Remember the explicit IDs before a view resolves current project, member and round fallbacks.
     * @return void
     */
    private function captureRequestedSelection(): void
    {
        $this->requestedSelection = [
            'predictionMemberId' => $this->predictionMemberId,
            'projectId' => $this->projectId,
            'roundId' => $this->roundId,
            'fromRoundId' => $this->fromRoundId,
            'toRoundId' => $this->toRoundId,
        ];
    }

    /**
     * Clear cached prediction records after an explicit context or database change.
     * Child read models override this hook for their own derived data.
     * @return void
     */
    protected function clearPredictionCaches(): void
    {
    }

    /**
     * Return the prediction game currently selected by the frontend request.
     * Exposes the positive or default identifier captured during model initialisation.
     * @return int Requested prediction game ID, or zero when not selected.
     */
    public function getPredictionGameId(): int
    {
        return $this->predictionGameId;
    }

    /**
     * Return the prediction member selected by the current request.
     * Uses the identifier cached during construction rather than reparsing query parameters.
     * @return int Selected prediction member ID.
     */
    public function getPredictionMemberId(): int
    {
        return $this->predictionMemberId;
    }

    /**
     * Return the sports project selected for prediction statistics.
     * Exposes the project identifier captured from the frontend request.
     * @return int Current project ID, or zero when absent.
     */
    public function getProjectId(): int
    {
        return $this->projectId;
    }

    /**
     * Return the active prediction round identifier.
     * Provides the round selected by the current frontend request.
     * @return int Active round ID.
     */
    public function getRoundId(): int
    {
        return $this->roundId;
    }

    /**
     * Return the beginning of the requested prediction round interval.
     * Uses the active round as a default when no separate start round is supplied.
     * @return int Starting round ID for prediction summaries.
     */
    public function getFromRoundId(): int
    {
        return $this->fromRoundId;
    }

    /**
     * Return the final round of the requested prediction interval.
     * Exposes the upper round boundary captured from request parameters.
     * @return int Ending round ID for prediction summaries.
     */
    public function getToRoundId(): int
    {
        return $this->toRoundId;
    }

    /**
     * Return the selected prediction-member group identifier.
     * Reads the group selection stored during prediction model initialisation.
     * @return int Active prediction group ID.
     */
    public function getGroupId(): int
    {
        return $this->groupId;
    }

    /**
     * Return the current prediction group ranking selection.
     * Exposes the rank filtering or display value cached from the site request.
     * @return int Selected group rank.
     */
    public function getGroupRank(): int
    {
        return $this->groupRank;
    }

    /**
     * Return the Joomla user identifier resolved for the prediction request.
     * Provides the cached account ID used when looking up the associated prediction membership.
     * @return int Joomla user ID for the current prediction context.
     */
    public function getJoomlaUserId(): int
    {
        return $this->joomlaUserId;
    }

    /**
     * Return the SportsManagement database selected for prediction operations.
     * Keeps lookups in the database context established by the Joomla site request.
     * @return int Selected SportsManagement database number.
     */
    public function getDatabaseSelector(): int
    {
        return $this->databaseSelector;
    }

    /**
     * Check whether the prediction page is in new-member registration mode.
     * Recognises the historical integer flag for requesting a new prediction membership.
     * @return bool True when the request is flagged as a new membership.
     */
    public function isNewMemberRequest(): bool
    {
        return $this->isNewMember === 1;
    }

    /**
     * Check whether the prediction entry has been marked as submitted.
     * Interprets the legacy integer completion state stored in the model.
     * @return bool True when the prediction entry is marked complete.
     */
    public function isTippEntryDone(): bool
    {
        return $this->tippEntryDone === 1;
    }

    /**
     * Return the active prediction display or betting type.
     * Exposes the legacy type parameter used by prediction templates and views.
     * @return int Current prediction type selector.
     */
    public function getPredictionType(): int
    {
        return $this->type;
    }

    /**
     * Return the requested prediction pagination page.
     * Exposes the page value captured by the model from the Joomla request.
     * @return int Current prediction page selection.
     */
    public function getPage(): int
    {
        return $this->page;
    }

    /**
     * Load the active prediction game and its URL slug.
     * Queries the prediction game table using a bound game identifier, returning null when no valid prediction game is selected.
     * @return object|null Prediction game record including slug, or null.
     */
    public function getPredictionGame(): ?object
    {
        if ($this->predictionGameId <= 0) {
            return null;
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_prediction_game'))
            ->where($db->quoteName('id') . ' = :predictionGameId')
            ->where($db->quoteName('published') . ' = 1')
            ->bind(':predictionGameId', $predictionGameId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        $game = $db->loadObject() ?: null;
        if ($game !== null) {
            $game->slug = self::formatPredictionSlug((int) $game->id, $game->alias ?? null);
        }

        return $game;
    }

    /**
     * Resolve the effective configuration for one prediction template.
     * Loads the default template XML configuration and merges saved configuration for the selected prediction game, falling back to its master template when appropriate.
     * @param string $template Template identifier used for saved settings.
     * @return array<string,mixed> Effective prediction template configuration.
     */
    public function getPredictionTemplateConfig(string $template): array
    {
        $defaults = $this->loadDefaultTemplateConfig($template);
        if ($this->predictionGameId <= 0) {
            return $defaults;
        }

        $params = $this->loadSavedTemplateParams($template, $this->predictionGameId);
        if ($params === null) {
            $game = $this->getPredictionGame();
            $masterId = (int) ($game->master_template ?? 0);
            if ($masterId > 0 && $masterId !== $this->predictionGameId) {
                $params = $this->loadSavedTemplateParams($template, $masterId);
            }
        }

        if ($params === null || $params === '') {
            return $defaults;
        }

        try {
            $registry = new Registry();
            $registry->loadString((string) $params);
            $values = array_merge($defaults, $registry->toArray());
        } catch (\Throwable) {
            $values = $defaults;
        }

        if ($template === 'predictionoverall') {
            $values += [
                'sort_order_1' => 'points',
                'sort_order_2' => 'correct_tipps',
                'sort_order_3' => 'correct_diffs',
                'sort_order_4' => 'correct_tend',
                'sort_order_5' => 'count_tipps_p',
            ];
        }

        return $values;
    }

    /**
     * Load the prediction membership record for the active game and account.
     * Joins membership and Joomla user data, and supplies an empty member identity object when no prediction game or member record is available.
     * @return object Member details or an empty member record with zero identifiers.
     */
    public function getPredictionMember(): object
    {
        $empty = (object) ['id' => 0, 'pmID' => 0, 'user_id' => 0];
        if ($this->predictionGameId <= 0) {
            return $empty;
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('u.id', 'jsm_route_user_id'),
                $db->quoteName('pm.registerDate', 'pmRegisterDate'),
                'pm.*',
                $db->quoteName('u.name'),
                $db->quoteName('u.username'),
                $db->quoteName('pg.id', 'pg_group_id'),
                $db->quoteName('pg.name', 'pg_group_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_member', 'pm'))
            ->join('LEFT', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pm.user_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_prediction_groups', 'pg') . ' ON ' . $db->quoteName('pg.id') . ' = ' . $db->quoteName('pm.group_id'))
            ->where($db->quoteName('pm.prediction_id') . ' = :predictionMemberGameId')
            ->bind(':predictionMemberGameId', $predictionGameId, ParameterType::INTEGER);

        if ($this->predictionMemberId > 0) {
            $predictionMemberId = $this->predictionMemberId;
            $query->where($db->quoteName('pm.id') . ' = :predictionMemberId')
                ->bind(':predictionMemberId', $predictionMemberId, ParameterType::INTEGER);
        } else {
            $userId = (int) $this->siteApplication()->getIdentity()->id;
            if ($userId <= 0) {
                return $empty;
            }
            $query->where($db->quoteName('pm.user_id') . ' = :predictionMemberUserId')
                ->bind(':predictionMemberUserId', $userId, ParameterType::INTEGER);
        }

        $db->setQuery($query, 0, 1);

        $member = $db->loadObject();
        if (!$member) {
            return $empty;
        }

        $member->pmID = self::formatPredictionSlug((int) $member->id, $member->username ?? null);
        $member->joomuserID = self::formatPredictionSlug((int) ($member->jsm_route_user_id ?? 0), $member->username ?? null);
        unset($member->jsm_route_user_id);

        return $member;
    }

    /**
     * List sports projects associated with the selected prediction game.
     * Queries joined prediction-project and project tables for the active prediction game and returns an empty collection when it is not selected.
     * @return array<int,object> Configured prediction projects and project metadata.
     */
    public function getPredictionProjects(): array
    {
        if ($this->predictionGameId <= 0) {
            return [];
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                'pp.*',
                $db->quoteName('p.name', 'projectName'),
                $db->quoteName('p.start_date'),
                $db->quoteName('p.start_time'),
                $db->quoteName('p.timezone'),
                $db->quoteName('p.id', 'jsm_route_project_id'),
                $db->quoteName('p.alias', 'jsm_route_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_project', 'pp'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('pp.project_id'))
            ->where($db->quoteName('pp.prediction_id') . ' = :predictionProjectsGameId')
            ->where($db->quoteName('pp.published') . ' = 1')
            ->bind(':predictionProjectsGameId', $predictionGameId, ParameterType::INTEGER);
        $db->setQuery($query);
        $projects = $db->loadObjectList() ?: [];

        foreach ($projects as $project) {
            $project->project_slug = self::formatPredictionSlug((int) ($project->jsm_route_project_id ?? 0), $project->jsm_route_alias ?? null);
            unset($project->jsm_route_project_id, $project->jsm_route_alias);
            if (($project->start_date ?? '') === '0000-00-00') {
                $roundProjectId = (int) $project->project_id;
                $roundQuery = $db->createQuery()
                    ->select('MIN(' . $db->quoteName('round_date_first') . ')')
                    ->from($db->quoteName('#__sportsmanagement_round'))
                    ->where($db->quoteName('project_id') . ' = :predictionRoundProjectId')
                    ->bind(':predictionRoundProjectId', $roundProjectId, ParameterType::INTEGER);
                $db->setQuery($roundQuery);
                $project->start_date = $db->loadResult();
            }
        }

        return $projects;
    }

    /**
     * Decide whether the current site user may administer a prediction member.
     * Accepts the member's own account and applicable Joomla administrator group permissions, then checks the prediction game's configured administrators.
     * @param int $memberUserId Optional Joomla user identifier of the member being edited.
     * @return bool Whether the current account can administer the requested prediction context.
     */
    public function isAllowedAdmin(int $memberUserId = 0): bool
    {
        $user = $this->siteApplication()->getIdentity();
        if ((int) $user->id <= 0) {
            return false;
        }

        if ($memberUserId > 0 && $memberUserId === (int) $user->id) {
            return true;
        }

        $groups = method_exists($user, 'getAuthorisedGroups') ? $user->getAuthorisedGroups() : [];
        if (array_intersect([7, 8], array_map('intval', $groups))) {
            return true;
        }

        $game = $this->getPredictionGame();
        if (!$game || empty($game->admin_tipp)) {
            return false;
        }

        $gameId = (int) $game->id;
        $userId = (int) $user->id;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_admin'))
            ->where($db->quoteName('prediction_id') . ' = :predictionAdminGameId')
            ->where($db->quoteName('user_id') . ' = :predictionAdminUserId')
            ->bind(':predictionAdminGameId', $gameId, ParameterType::INTEGER)
            ->bind(':predictionAdminUserId', $userId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return (bool) $db->loadResult();
    }

    /**
     * Calculate the points awarded by the configured prediction scoring rules.
     * Supports basic match-tendency scoring or exact-result and goal-difference rules, applying separate configured point values when the prediction uses a joker.
     * @param object $project Prediction project containing scoring configuration.
     * @param int $home Home team's actual goals.
     * @param int $away Away team's actual goals.
     * @param int $tipp Predicted tendency or result category.
     * @param int $tippHome Predicted home goals.
     * @param int $tippAway Predicted away goals.
     * @param bool $joker Whether the bonus scoring rules are enabled.
     * @return int Points awarded for the submitted prediction.
     */
    public function scoreRuleExample(object $project, int $home, int $away, int $tipp, int $tippHome, int $tippAway, bool $joker = false): int
    {
        if ((int) ($project->mode ?? 0) !== 0) {
            $correct = ($home > $away && $tipp === 1)
                || ($home < $away && $tipp === 2)
                || ($home === $away && $tipp === 0);

            return $correct ? (int) ($project->points_tipp ?? 0) : 0;
        }

        $suffix = $joker ? '_joker' : '';
        $pointsTip = (int) ($project->{'points_tipp' . $suffix} ?? 0);
        $correctResult = (int) ($project->{'points_correct_result' . $suffix} ?? 0);
        $correctDiff = (int) ($project->{'points_correct_diff' . $suffix} ?? 0);
        $correctDraw = (int) ($project->{'points_correct_draw' . $suffix} ?? 0);
        $correctTendency = (int) ($project->{'points_correct_tendence' . $suffix} ?? 0);

        if ($home === $tippHome && $away === $tippAway) {
            return $correctResult;
        }
        if ($home === $away && ($home - $away) === ($tippHome - $tippAway)) {
            return $correctDraw;
        }
        if (($home - $away) === ($tippHome - $tippAway)) {
            return $correctDiff;
        }
        if ((($home - $away) > 0 && ($tippHome - $tippAway) > 0)
            || (($home - $away) < 0 && ($tippHome - $tippAway) < 0)) {
            return $correctTendency;
        }

        return $pointsTip;
    }

    /**
     * Read a prediction template's persisted JSON or registry settings.
     * Queries the prediction template table by bound template name and game ID and returns the saved serialized parameter string when available.
     * @param string $template Prediction template identifier.
     * @param int $predictionId Prediction game whose settings are requested.
     * @return string|null Persisted template parameters or null.
     */
    private function loadSavedTemplateParams(string $template, int $predictionId): ?string
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__sportsmanagement_prediction_template'))
            ->where($db->quoteName('template') . ' = :predictionTemplateName')
            ->where($db->quoteName('prediction_id') . ' = :predictionTemplateId')
            ->bind(':predictionTemplateName', $template, ParameterType::STRING)
            ->bind(':predictionTemplateId', $predictionId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        $value = $db->loadResult();

        return $value === null ? null : (string) $value;
    }

    /**
     * Load the bundled XML defaults for a prediction template.
     * Reads the template's component default configuration and converts its declared field settings into an array, returning an empty collection for missing or malformed XML.
     * @param string $template Template name used to locate the bundled XML definition.
     * @return array<string,mixed> Default template configuration.
     */
    private function loadDefaultTemplateConfig(string $template): array
    {
        $file = JPATH_SITE . '/components/com_sportsmanagement/settings/default/' . basename($template) . '.xml';
        if (!is_file($file)) {
            return [];
        }

        try {
            $xml = simplexml_load_file($file);
        } catch (\Throwable) {
            return [];
        }
        if ($xml === false) {
            return [];
        }

        $defaults = [];
        foreach ($xml->xpath('//field[@name]') ?: [] as $field) {
            $attributes = $field->attributes();
            if (isset($attributes['default'])) {
                $defaults[(string) $attributes['name']] = (string) $attributes['default'];
            }
        }

        return $defaults;
    }

    /** Return Joomla user ids configured as administrators for one prediction game. */
    public function getPredictionGameAdminIds(int $predictionGameId): array
    {
        if ($predictionGameId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_admin'))
            ->where($db->quoteName('prediction_id') . ' = :predictionAdminGameListId')
            ->bind(':predictionAdminGameListId', $predictionGameId, ParameterType::INTEGER);

        $db->setQuery($query);

        return array_map('intval', $db->loadColumn() ?: []);
    }

    /** Return the highest round id used by a project, preserving the legacy contract. */
    public function getProjectLastRoundId(int $projectId): int
    {
        if ($projectId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('MAX(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :predictionProjectRoundId')
            ->bind(':predictionProjectRoundId', $projectId, ParameterType::INTEGER);

        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /** Check whether the current Joomla user is an approved member of the active prediction game. */
    public function isCurrentUserApprovedMember(): bool
    {
        if ($this->predictionGameId <= 0) {
            return false;
        }

        $userId = (int) $this->siteApplication()->getIdentity()->id;
        if ($userId <= 0) {
            return false;
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_member'))
            ->where($db->quoteName('prediction_id') . ' = :approvedMemberGameId')
            ->where($db->quoteName('user_id') . ' = :approvedMemberUserId')
            ->where($db->quoteName('approved') . ' = 1')
            ->bind(':approvedMemberGameId', $predictionGameId, ParameterType::INTEGER)
            ->bind(':approvedMemberUserId', $userId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);

        return (bool) $db->loadResult();
    }

    /**
     * Return legacy membership status: 0 approved, 1 pending, 2 not registered.
     */
    public function getCurrentUserMembershipStatus(): int
    {
        if ($this->predictionGameId <= 0) {
            return 2;
        }

        $userId = (int) $this->siteApplication()->getIdentity()->id;
        if ($userId <= 0) {
            return 2;
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('approved'))
            ->from($db->quoteName('#__sportsmanagement_prediction_member'))
            ->where($db->quoteName('prediction_id') . ' = :membershipStatusGameId')
            ->where($db->quoteName('user_id') . ' = :membershipStatusUserId')
            ->bind(':membershipStatusGameId', $predictionGameId, ParameterType::INTEGER)
            ->bind(':membershipStatusUserId', $userId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $approved = $db->loadResult();

        if ($approved === null) {
            return 2;
        }

        return (int) $approved === 1 ? 0 : 1;
    }

    /** Return one prediction project with the historical start-date fallback. */
    public function getPredictionProjectById(int $projectId): ?object
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :predictionProjectById')
            ->bind(':predictionProjectById', $projectId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $project = $db->loadObject();

        if (!$project) {
            return null;
        }

        if (($project->start_date ?? '') === '0000-00-00') {
            $roundQuery = $db->createQuery()
                ->select('MIN(' . $db->quoteName('round_date_first') . ')')
                ->from($db->quoteName('#__sportsmanagement_round'))
                ->where($db->quoteName('project_id') . ' = :predictionProjectStartId')
                ->bind(':predictionProjectStartId', $projectId, ParameterType::INTEGER);
            $db->setQuery($roundQuery);
            $project->start_date = $db->loadResult();
        }

        return $project;
    }

    /**
     * Build a canonical route reference, including for imports without an alias.
     * @param int $id Positive entity identifier.
     * @param mixed $alias Optional stored alias.
     * @return string Route reference, or an empty string for invalid identifiers.
     */
    protected static function formatPredictionSlug(int $id, mixed $alias): string
    {
        return $id > 0 ? (string) $id . (is_string($alias) && $alias !== '' ? ':' . $alias : '') : '';
    }

    /**
     * Return project-bound round options in the historical value/text shape.
     * Builds route references in PHP rather than using MySQL CONCAT_WS.
     * @param int $projectId Sports project identifier.
     * @param string $ordering ASC or DESC by round identifier.
     * @param array $roundIds Optional allowed round identifiers; empty means all.
     * @return array Round choices containing only value and text.
     */
    public function getPredictionRoundOptions(int $projectId, string $ordering = 'ASC', array $roundIds = []): array
    {
        if ($projectId <= 0) {
            return [];
        }

        $direction = strtoupper($ordering) === 'DESC' ? 'DESC' : 'ASC';
        $ids = [];
        foreach ($roundIds as $rawId) {
            if (is_int($rawId)) {
                $id = $rawId;
            } elseif (is_string($rawId) && preg_match('/^[0-9]+$/D', $rawId) === 1) {
                $id = filter_var(ltrim($rawId, '0'), FILTER_VALIDATE_INT);
            } else {
                continue;
            }
            if ($id !== false && $id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($roundIds !== [] && $ids === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('alias'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_round'))
            ->where($db->quoteName('project_id') . ' = :predictionRoundOptionsProjectId')
            ->bind(':predictionRoundOptionsProjectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ' . $direction);

        if ($ids) {
            $query->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER);
        }

        $db->setQuery($query);
        $options = [];
        foreach ($db->loadObjectList() ?: [] as $round) {
            $options[] = (object) [
                'value' => self::formatPredictionSlug((int) $round->id, $round->alias ?? null),
                'text' => $round->text,
            ];
        }

        return $options;
    }


    /** Return the active Joomla account for one prediction member. */
    public function getPredictionMemberEmailAddress(int $predictionMemberId): ?object
    {
        if ($predictionMemberId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('u.email'),
                $db->quoteName('u.username'),
                $db->quoteName('u.id', 'user_id'),
            ])
            ->from($db->quoteName('#__users', 'u'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_prediction_member', 'pm')
                . ' ON ' . $db->quoteName('pm.user_id') . ' = ' . $db->quoteName('u.id')
            )
            ->where($db->quoteName('pm.id') . ' = :predictionMemberEmailId')
            ->where($db->quoteName('u.block') . ' = 0')
            ->bind(':predictionMemberEmailId', $predictionMemberId, ParameterType::INTEGER)
            ->order($db->quoteName('u.email') . ' ASC');

        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /** Return email addresses for unblocked Joomla users authorised for core administration. */
    public function getSystemAdminEmailAddresses(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('u.id'),
                $db->quoteName('u.email'),
            ])
            ->from($db->quoteName('#__users', 'u'))
            ->where($db->quoteName('u.sendEmail') . ' = 1')
            ->where($db->quoteName('u.block') . ' = 0')
            ->order($db->quoteName('u.email') . ' ASC');

        $db->setQuery($query);
        $rows = $db->loadObjectList() ?: [];
        $emails = [];
        $userFactory = Factory::getContainer()->get(UserFactoryInterface::class);

        foreach ($rows as $row) {
            $user = $userFactory->loadUserById((int) $row->id);

            if ($user->authorise('core.admin')) {
                $emails[] = (string) $row->email;
            }
        }

        return $emails;
    }

    /** Return email addresses for administrators assigned to the active prediction game. */
    public function getPredictionGameAdminEmailAddresses(): array
    {
        if ($this->predictionGameId <= 0) {
            return [];
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('u.email'))
            ->from($db->quoteName('#__users', 'u'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_prediction_admin', 'pa')
                . ' ON ' . $db->quoteName('pa.user_id') . ' = ' . $db->quoteName('u.id')
            )
            ->where($db->quoteName('u.block') . ' = 0')
            ->where($db->quoteName('u.sendEmail') . ' = 1')
            ->where($db->quoteName('pa.prediction_id') . ' = :predictionAdminEmailGameId')
            ->bind(':predictionAdminEmailGameId', $predictionGameId, ParameterType::INTEGER)
            ->order($db->quoteName('u.email') . ' ASC');

        $db->setQuery($query);

        return array_values(array_filter(array_map('strval', $db->loadColumn() ?: [])));
    }

    /** Count stored prediction results for one Joomla user in the active prediction game. */
    public function getMemberPredictionTotalCount(int $userId): int
    {
        if ($this->predictionGameId <= 0 || $userId <= 0) {
            return 0;
        }

        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_prediction_result', 'pr'))
            ->where($db->quoteName('pr.prediction_id') . ' = :memberResultCountGameId')
            ->where($db->quoteName('pr.user_id') . ' = :memberResultCountUserId')
            ->bind(':memberResultCountGameId', $predictionGameId, ParameterType::INTEGER)
            ->bind(':memberResultCountUserId', $userId, ParameterType::INTEGER);

        $db->setQuery($query);

        return (int) $db->loadResult();
    }


    /**
     * Return a fallback round slug only when the requested legacy round is missing.
     */
    public function resolveLegacyRoundSlug(int $projectId, int $roundId): ?string
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();

        if ($roundId > 0) {
            $query = $db->createQuery()
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__sportsmanagement_round'))
                ->where($db->quoteName('project_id') . ' = :roundCheckProjectId')
                ->where($db->quoteName('id') . ' = :roundCheckRoundId')
                ->bind(':roundCheckProjectId', $projectId, ParameterType::INTEGER)
                ->bind(':roundCheckRoundId', $roundId, ParameterType::INTEGER);

            $db->setQuery($query, 0, 1);

            if ((int) $db->loadResult() > 0) {
                return null;
            }
        }

        return $this->getProjectCurrentRoundSlug($projectId);
    }

    /** Return champion evaluation settings for the active prediction project. */
    public function getPredictionChampionSettings(): ?object
    {
        if ($this->predictionGameId <= 0 || $this->projectId <= 0) {
            return null;
        }

        $enabled = 1;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('league_champ'),
                $db->quoteName('points_tipp_champ'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_project'))
            ->where($db->quoteName('prediction_id') . ' = :championPredictionId')
            ->where($db->quoteName('project_id') . ' = :championProjectId')
            ->where($db->quoteName('champ') . ' = :championEnabled')
            ->bind(':championPredictionId', $this->predictionGameId, ParameterType::INTEGER)
            ->bind(':championProjectId', $this->projectId, ParameterType::INTEGER)
            ->bind(':championEnabled', $enabled, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /** Return final-four evaluation settings for the active prediction project. */
    public function getPredictionFinal4Settings(): ?object
    {
        if ($this->predictionGameId <= 0 || $this->projectId <= 0) {
            return null;
        }

        $enabled = 1;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('league_final4'),
                $db->quoteName('points_tipp_final4'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_project'))
            ->where($db->quoteName('prediction_id') . ' = :final4PredictionId')
            ->where($db->quoteName('project_id') . ' = :final4ProjectId')
            ->where($db->quoteName('final4') . ' = :final4Enabled')
            ->bind(':final4PredictionId', $this->predictionGameId, ParameterType::INTEGER)
            ->bind(':final4ProjectId', $this->projectId, ParameterType::INTEGER)
            ->bind(':final4Enabled', $enabled, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /** Return published prediction round rating overrides keyed by round id. */
    public function getPredictionRoundRatingCharts(int $predictionId): array
    {
        if ($predictionId <= 0) {
            return [];
        }

        $published = 1;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('round_id'),
                $db->quoteName('points_tipp'),
                $db->quoteName('points_correct_result'),
                $db->quoteName('points_correct_diff'),
                $db->quoteName('points_correct_draw'),
                $db->quoteName('points_correct_tendence'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_tippround', 'ptr'))
            ->where($db->quoteName('ptr.prediction_id') . ' = :ratingPredictionId')
            ->where($db->quoteName('ptr.published') . ' = :ratingPublished')
            ->bind(':ratingPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':ratingPublished', $published, ParameterType::INTEGER);

        $db->setQuery($query);

        return $db->loadObjectList('round_id') ?: [];
    }

    /** Return the current project round slug, falling back to the first project round. */
    public function getProjectCurrentRoundSlug(int $projectId): ?string
    {
        if ($projectId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([$db->quoteName('r.id'), $db->quoteName('r.alias')])
            ->from($db->quoteName('#__sportsmanagement_round', 'r'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project', 'p')
                . ' ON ' . $db->quoteName('p.current_round') . ' = ' . $db->quoteName('r.id')
                . ' AND ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('r.project_id')
            )
            ->where($db->quoteName('p.id') . ' = :currentRoundProjectId')
            ->bind(':currentRoundProjectId', $projectId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $round = $db->loadObject();

        if ($round && (int) $round->id > 0) {
            return self::formatPredictionSlug((int) $round->id, $round->alias ?? null);
        }

        $fallbackQuery = $db->createQuery()
            ->select([$db->quoteName('r.id'), $db->quoteName('r.alias')])
            ->from($db->quoteName('#__sportsmanagement_round', 'r'))
            ->where($db->quoteName('r.project_id') . ' = :fallbackRoundProjectId')
            ->bind(':fallbackRoundProjectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('r.id') . ' ASC');

        $db->setQuery($fallbackQuery, 0, 1);
        $round = $db->loadObject();

        return $round && (int) $round->id > 0
            ? self::formatPredictionSlug((int) $round->id, $round->alias ?? null)
            : null;
    }

    /** Count jokers already used by one member in the active prediction game. */
    public function getMemberPredictionJokerCount(int $userId, int $projectId = 0): int
    {
        if ($this->predictionGameId <= 0 || $userId <= 0) {
            return 0;
        }

        $joker = 1;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(' . $db->quoteName('id') . ')')
            ->from($db->quoteName('#__sportsmanagement_prediction_result'))
            ->where($db->quoteName('prediction_id') . ' = :jokerPredictionId')
            ->where($db->quoteName('user_id') . ' = :jokerUserId')
            ->where($db->quoteName('joker') . ' = :jokerEnabled')
            ->bind(':jokerPredictionId', $this->predictionGameId, ParameterType::INTEGER)
            ->bind(':jokerUserId', $userId, ParameterType::INTEGER)
            ->bind(':jokerEnabled', $joker, ParameterType::INTEGER);

        if ($projectId > 0) {
            $query
                ->where($db->quoteName('project_id') . ' = :jokerProjectId')
                ->bind(':jokerProjectId', $projectId, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return (int) $db->loadResult();
    }


    /** Return a configured team display field for one project-team id. */
    public function getProjectTeamDisplayValue(int $projectTeamId, string $field = 'name'): ?string
    {
        if ($projectTeamId <= 0) {
            return null;
        }

        $field = in_array($field, ['name', 'short_name', 'middle_name'], true) ? $field : 'name';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('t.' . $field))
            ->from($db->quoteName('#__sportsmanagement_team', 't'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt')
                . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
            )
            ->where($db->quoteName('pt.id') . ' = :displayProjectTeamId')
            ->bind(':displayProjectTeamId', $projectTeamId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $value = $db->loadResult();

        return $value !== null ? (string) $value : null;
    }

    /** Return one permitted club logo field for a project-team id. */
    public function getProjectTeamClubLogo(int $projectTeamId, string $field = 'logo_big'): ?string
    {
        if ($projectTeamId <= 0) {
            return null;
        }

        $field = in_array($field, ['logo_big', 'logo_middle', 'logo_small'], true) ? $field : 'logo_big';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('c.' . $field))
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt')
                . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
            )
            ->where($db->quoteName('pt.id') . ' = :logoProjectTeamId')
            ->bind(':logoProjectTeamId', $projectTeamId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $value = $db->loadResult();

        return $value !== null ? (string) $value : null;
    }

    /** Return the club country for a project-team id. */
    public function getProjectTeamClubCountry(int $projectTeamId): ?string
    {
        if ($projectTeamId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('c.country'))
            ->from($db->quoteName('#__sportsmanagement_club', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_team', 't')
                . ' ON ' . $db->quoteName('t.club_id') . ' = ' . $db->quoteName('c.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                . ' ON ' . $db->quoteName('st.team_id') . ' = ' . $db->quoteName('t.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_project_team', 'pt')
                . ' ON ' . $db->quoteName('pt.team_id') . ' = ' . $db->quoteName('st.id')
            )
            ->where($db->quoteName('pt.id') . ' = :countryProjectTeamId')
            ->bind(':countryProjectTeamId', $projectTeamId, ParameterType::INTEGER);

        $db->setQuery($query, 0, 1);
        $value = $db->loadResult();

        return $value !== null ? (string) $value : null;
    }

    /** Return prediction group options for legacy select lists. */
    public function getPredictionGroupOptions(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id', 'value'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_groups'))
            ->order($db->quoteName('name') . ' ASC');

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /** Return prediction member options with the historical visibility filter. */
    public function getPredictionMemberOptions(bool $showFullName = false, ?int $activeUserId = null): array
    {
        if ($this->predictionGameId <= 0) {
            return [];
        }

        $nameField = $showFullName ? 'name' : 'username';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pm.id', 'value'),
                $db->quoteName('u.' . $nameField, 'text'),
                $db->quoteName('pg.id', 'pg_group_id'),
                $db->quoteName('pg.name', 'pg_group_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_member', 'pm'))
            ->join(
                'LEFT',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pm.user_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_prediction_groups', 'pg')
                . ' ON ' . $db->quoteName('pg.id') . ' = ' . $db->quoteName('pm.group_id')
            )
            ->where($db->quoteName('pm.prediction_id') . ' = :memberOptionsPredictionId')
            ->bind(':memberOptionsPredictionId', $this->predictionGameId, ParameterType::INTEGER);

        if ($activeUserId !== null) {
            $approved = 1;
            $showProfile = 1;
            $query
                ->where($db->quoteName('pm.approved') . ' = :memberOptionsApproved')
                ->where(
                    '(' . $db->quoteName('pm.show_profile') . ' = :memberOptionsShowProfile'
                    . ' OR ' . $db->quoteName('pm.user_id') . ' = :memberOptionsActiveUserId)'
                )
                ->bind(':memberOptionsApproved', $approved, ParameterType::INTEGER)
                ->bind(':memberOptionsShowProfile', $showProfile, ParameterType::INTEGER)
                ->bind(':memberOptionsActiveUserId', $activeUserId, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /** Return projects assigned to one prediction game in legacy option shape. */
    public function getPredictionProjectNameOptions(int $predictionId, string $ordering = 'ASC'): array
    {
        if ($predictionId <= 0) {
            return [];
        }

        $direction = strtoupper($ordering) === 'DESC' ? 'DESC' : 'ASC';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ppj.id'),
                $db->quoteName('pj.id', 'prediction_id'),
                $db->quoteName('pj.name', 'pjName'),
                $db->quoteName('pj.alias', 'jsm_route_alias'),
            ])
            ->from($db->quoteName('#__sportsmanagement_project', 'pj'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_prediction_project', 'ppj')
                . ' ON ' . $db->quoteName('ppj.project_id') . ' = ' . $db->quoteName('pj.id')
            )
            ->where($db->quoteName('ppj.prediction_id') . ' = :projectNamesPredictionId')
            ->bind(':projectNamesPredictionId', $predictionId, ParameterType::INTEGER)
            ->order($db->quoteName('ppj.id') . ' ' . $direction);

        $db->setQuery($query);

        $options = $db->loadObjectList() ?: [];
        foreach ($options as $option) {
            $option->slug = self::formatPredictionSlug((int) $option->prediction_id, $option->jsm_route_alias ?? null);
            unset($option->jsm_route_alias);
        }

        return $options;
    }


    /**
     * Resolve a prediction-member avatar from one of the historically supported integrations.
     */
    public function getPredictionMemberAvatarValue(int $userId, string $source): ?string
    {
        if ($userId <= 0) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery();

        switch ($source) {
            case 'prediction':
                if ($this->predictionGameId <= 0) {
                    return null;
                }

                $query
                    ->select($db->quoteName('picture'))
                    ->from($db->quoteName('#__sportsmanagement_prediction_member'))
                    ->where($db->quoteName('user_id') . ' = :avatarPredictionUserId')
                    ->where($db->quoteName('prediction_id') . ' = :avatarPredictionGameId')
                    ->bind(':avatarPredictionUserId', $userId, ParameterType::INTEGER)
                    ->bind(':avatarPredictionGameId', $this->predictionGameId, ParameterType::INTEGER);
                break;

            case 'com_cbe':
            case 'com_cbe25':
                $query
                    ->select($db->quoteName('avatar'))
                    ->from($db->quoteName('#__cbe_users'))
                    ->where($db->quoteName('userid') . ' = :avatarCbeUserId')
                    ->bind(':avatarCbeUserId', $userId, ParameterType::INTEGER);
                break;

            case 'com_kunena':
                $query
                    ->select($db->quoteName('avatar'))
                    ->from($db->quoteName('#__kunena_users'))
                    ->where($db->quoteName('userid') . ' = :avatarKunenaUserId')
                    ->bind(':avatarKunenaUserId', $userId, ParameterType::INTEGER);
                break;

            case 'com_community':
                $query
                    ->select($db->quoteName('avatar'))
                    ->from($db->quoteName('#__community_users'))
                    ->where($db->quoteName('userid') . ' = :avatarCommunityUserId')
                    ->bind(':avatarCommunityUserId', $userId, ParameterType::INTEGER);
                break;

            case 'com_comprofiler':
                $query
                    ->select($db->quoteName('avatar'))
                    ->from($db->quoteName('#__comprofiler'))
                    ->where($db->quoteName('user_id') . ' = :avatarProfilerUserId')
                    ->bind(':avatarProfilerUserId', $userId, ParameterType::INTEGER);
                break;

            default:
                return null;
        }

        $db->setQuery($query, 0, 1);
        $value = $db->loadResult();

        return $value !== null ? (string) $value : null;
    }

    /**
     * Return published betting rules and the first published, non-cancelled match per round.
     * @param int $predictionId Prediction game identifier.
     * @param int $projectId Optional selected project; zero keeps the game-wide legacy result.
     * @return array Rules indexed by round identifier.
     */
    public function getPredictionRoundBettingRules(int $predictionId, int $projectId = 0): array
    {
        if ($predictionId <= 0) {
            return [];
        }

        $published = 1;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('ptr.round_id'),
                $db->quoteName('ptr.rien_ne_va_plus'),
                'MIN(' . $db->quoteName('m.match_date') . ') AS ' . $db->quoteName('first_match_date'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_tippround', 'ptr'))
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_match', 'm')
                . ' ON ' . $db->quoteName('m.round_id') . ' = ' . $db->quoteName('ptr.round_id')
                . ' AND ' . $db->quoteName('m.project_id') . ' = ' . $db->quoteName('ptr.project_id')
                . ' AND ' . $db->quoteName('m.published') . ' = ' . (int) $published
                . ' AND (' . $db->quoteName('m.cancel') . ' IS NULL OR ' . $db->quoteName('m.cancel') . ' = 0)'
            )
            ->where($db->quoteName('ptr.prediction_id') . ' = :bettingRulesPredictionId')
            ->where($db->quoteName('ptr.published') . ' = :bettingRulesPublished')
            ->bind(':bettingRulesPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':bettingRulesPublished', $published, ParameterType::INTEGER)
            ->group([
                $db->quoteName('ptr.round_id'),
                $db->quoteName('ptr.rien_ne_va_plus'),
            ]);

        if ($projectId > 0) {
            $query->where($db->quoteName('ptr.project_id') . ' = :bettingRulesProjectId')
                ->bind(':bettingRulesProjectId', $projectId, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return $db->loadObjectList('round_id') ?: [];
    }

    /** Return member prediction results for a project and round range. */
    public function getPredictionMemberResults(
        int $projectId,
        int $fromRoundId,
        int $toRoundId = 0,
        int $userId = 0
    ): array {
        if ($this->predictionGameId <= 0) {
            return [];
        }

        $fromRoundId = max(1, $fromRoundId);
        $predictionGameId = $this->predictionGameId;
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id', 'matchID'),
                $db->quoteName('m.match_date'),
                $db->quoteName('m.team1_result', 'homeResult'),
                $db->quoteName('m.team2_result', 'awayResult'),
                $db->quoteName('m.team1_result_decision', 'homeDecision'),
                $db->quoteName('m.team2_result_decision', 'awayDecision'),
                $db->quoteName('m.team1_result_split', 'homeResultSplit'),
                $db->quoteName('m.team2_result_split', 'awayResultSplit'),
                $db->quoteName('m.team1_result_ot', 'homeResultOT'),
                $db->quoteName('m.team2_result_ot', 'awayResultOT'),
                $db->quoteName('m.team1_result_so', 'homeResultSO'),
                $db->quoteName('m.team2_result_so', 'awayResultSO'),
                $db->quoteName('pr.id', 'prID'),
                $db->quoteName('pr.user_id', 'prUserID'),
                $db->quoteName('pr.tipp', 'prTipp'),
                $db->quoteName('pr.tipp_home', 'prHomeTipp'),
                $db->quoteName('pr.tipp_away', 'prAwayTipp'),
                $db->quoteName('pr.joker', 'prJoker'),
                $db->quoteName('pr.points', 'prPoints'),
                $db->quoteName('pr.top', 'prTop'),
                $db->quoteName('pr.diff', 'prDiff'),
                $db->quoteName('pr.tend', 'prTend'),
                $db->quoteName('pm.id', 'pmID'),
                $db->quoteName('m.round_id', 'matchRoundId'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_round', 'r')
                . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_prediction_result', 'pr')
                . ' ON ' . $db->quoteName('pr.match_id') . ' = ' . $db->quoteName('m.id')
            )
            ->join(
                'INNER',
                $db->quoteName('#__sportsmanagement_prediction_member', 'pm')
                . ' ON ' . $db->quoteName('pm.user_id') . ' = ' . $db->quoteName('pr.user_id')
            )
            ->where($db->quoteName('r.id') . ' >= :memberResultsFromRound')
            ->where($db->quoteName('pm.prediction_id') . ' = :memberResultsMemberGame')
            ->where($db->quoteName('pr.prediction_id') . ' = :memberResultsResultGame')
            ->where(
                '(' . $db->quoteName('m.cancel') . ' IS NULL OR '
                . $db->quoteName('m.cancel') . ' = 0)'
            )
            ->bind(':memberResultsFromRound', $fromRoundId, ParameterType::INTEGER)
            ->bind(':memberResultsMemberGame', $predictionGameId, ParameterType::INTEGER)
            ->bind(':memberResultsResultGame', $predictionGameId, ParameterType::INTEGER)
            ->order([
                $db->quoteName('pm.id') . ' ASC',
                $db->quoteName('m.match_date') . ' ASC',
                $db->quoteName('m.id') . ' ASC',
            ]);

        if ($projectId > 0) {
            $query
                ->where($db->quoteName('r.project_id') . ' = :memberResultsProjectId')
                ->bind(':memberResultsProjectId', $projectId, ParameterType::INTEGER);
        }

        if ($toRoundId > 0) {
            $query
                ->where($db->quoteName('r.id') . ' <= :memberResultsToRound')
                ->bind(':memberResultsToRound', $toRoundId, ParameterType::INTEGER);
        }

        if ($userId > 0) {
            $query
                ->where($db->quoteName('pr.user_id') . ' = :memberResultsUserId')
                ->bind(':memberResultsUserId', $userId, ParameterType::INTEGER);
        }

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /** Persist the calculated result columns for one prediction result row. */
    public function updatePredictionResult(object $result): bool
    {
        $id = (int) ($result->id ?? 0);

        if ($id <= 0) {
            return false;
        }

        $row = (object) [
            'id' => $id,
            'tipp_home' => $result->tipp_home ?? null,
            'tipp_away' => $result->tipp_away ?? null,
            'tipp' => $result->tipp ?? null,
            'joker' => $result->joker ?? null,
            'points' => $result->points ?? null,
            'top' => $result->top ?? null,
            'diff' => $result->diff ?? null,
            'tend' => $result->tend ?? null,
        ];

        return (bool) $this->getDatabase()->updateObject(
            '#__sportsmanagement_prediction_result',
            $row,
            'id',
            true
        );
    }


    /**
     * Build the historical prediction members query for callers that still need the query object.
     */
    public function buildPredictionMembersQuery(
        bool $showFullName = false,
        string $avatarSource = '',
        int $groupId = 0
    ) {
        $nameField = $showFullName ? 'name' : 'username';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pm.id', 'pmID'),
                $db->quoteName('pm.user_id', 'user_id'),
                $db->quoteName('pm.picture', 'avatar'),
                $db->quoteName('pm.show_profile', 'show_profile'),
                $db->quoteName('pm.champ_tipp', 'champ_tipp'),
                $db->quoteName('pm.final4_tipp', 'final4_tipp'),
                $db->quoteName('pm.aliasName', 'aliasName'),
                $db->quoteName('u.' . $nameField, 'name'),
                $db->quoteName('pg.id', 'pg_group_id'),
                $db->quoteName('pg.name', 'pg_group_name'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_member', 'pm'))
            ->join(
                'INNER',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pm.user_id')
            )
            ->join(
                'LEFT',
                $db->quoteName('#__sportsmanagement_prediction_groups', 'pg')
                . ' ON ' . $db->quoteName('pg.id') . ' = ' . $db->quoteName('pm.group_id')
            )
            ->where($db->quoteName('pm.prediction_id') . ' = :membersListPredictionId')
            ->bind(':membersListPredictionId', $this->predictionGameId, ParameterType::INTEGER)
            ->order($db->quoteName('pm.id') . ' ASC');

        if ($avatarSource === 'com_cbe') {
            $query
                ->select([
                    $db->quoteName('cbeu.latitude'),
                    $db->quoteName('cbeu.longitude'),
                ])
                ->join(
                    'LEFT',
                    $db->quoteName('#__cbe_users', 'cbeu')
                    . ' ON ' . $db->quoteName('cbeu.userid') . ' = ' . $db->quoteName('u.id')
                );
        } elseif ($avatarSource === 'com_comprofiler') {
            $query->join(
                'LEFT',
                $db->quoteName('#__comprofiler', 'cf')
                . ' ON ' . $db->quoteName('cf.user_id') . ' = ' . $db->quoteName('u.id')
            );
        } elseif ($avatarSource === 'com_kunena') {
            $query->join(
                'LEFT',
                $db->quoteName('#__kunena_users', 'cf')
                . ' ON ' . $db->quoteName('cf.userid') . ' = ' . $db->quoteName('u.id')
            );
        }

        if ($groupId > 0) {
            $query
                ->where($db->quoteName('pm.group_id') . ' = :membersListGroupId')
                ->bind(':membersListGroupId', $groupId, ParameterType::INTEGER);
        }

        return $query;
    }

    /** Return prediction members using the historical result shape. */
    public function getPredictionMembers(
        bool $showFullName = false,
        string $avatarSource = '',
        int $groupId = 0,
        ?int $limit = null
    ): array {
        if ($this->predictionGameId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $this->buildPredictionMembersQuery($showFullName, $avatarSource, $groupId);

        if ($limit !== null && $limit > 0) {
            $db->setQuery($query, 0, $limit);
        } else {
            $db->setQuery($query);
        }

        return $db->loadObjectList() ?: [];
    }

}
