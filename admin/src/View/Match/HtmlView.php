<?php
/**
 * Native Joomla 5/6 administrator view for editing a match.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Match;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\ExtendedFormHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Registry\Registry;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator views for one match. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;
    public ?object $match = null;
    public ?object $project = null;
    public ?Form $extended = null;
    public array $oldMatchOptions = [];
    public array $newMatchOptions = [];
    public array $refereePositions = [];
    public array $availableReferees = [];
    public array $assignedReferees = [];
    public bool $teamsAsReferees = false;
    public int $projectId = 0;
    public string $tmpl = '';
    public ?Registry $config = null;
    public int $match_id = 0;
    public string $request_url = '';
    public int $project_id = 0;
    public ?object $teams = null;
    public array $positions = [], $staffpositions = [], $stats = [];
    public array $homeRoster = [], $awayRoster = [], $homeStaff = [], $awayStaff = [];
    public array $playerstats = [], $staffstats = [];
    public array $lists = [], $starters = [], $substitutions = [], $playersoptionsin = [], $playersoptionsout = [];
    public ?object $projectws = null;
    public int $tid = 0;
    public string $teamname = '';
    public bool $preFillSuccess = false;

    /**
     * Prepare the match edit form with results and associated records.
     *
     * @param mixed $tpl tpl value.
     * @return mixed
     */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $input = $app->getInput();
        $input->set('hidemainmenu', true);

        $layout = preg_replace('/_[34]$/', '', strtolower((string) $this->getLayout()));
        $this->setLayout($layout ?: 'edit');

        if ($this->getLayout() === 'editlineup') {
            if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $model = $this->getModel();
            if (!$model instanceof MatchModel) {
                throw new \RuntimeException('Match view requires MatchModel.', 500);
            }
            $this->prepareLineup($model, $input->getInt('id', 0) ?: $input->getInt('match_id', 0), $input->getInt('team'));
            parent::display($tpl);
            return;
        }

        if ($this->getLayout() === 'editstats') {
            if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $model = $this->getModel();
            if (!$model instanceof MatchModel) {
                throw new \RuntimeException('Match view requires MatchModel.', 500);
            }
            $matchId = $input->getInt('id', 0) ?: $input->getInt('match_id', 0);
            $this->prepareStatistics($model, $matchId);
            parent::display($tpl);
            return;
        }

        if ($this->getLayout() === 'pressebericht') {
            if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $this->match_id = $input->getInt('match_id', 0) ?: $input->getInt('id', 0);
            $model = $this->getModel();
            if (!$model instanceof MatchModel || $this->match_id <= 0 || !$model->getMatchData($this->match_id)) {
                throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
            }
            $this->config = ComponentHelper::getParams('com_media');
            $this->request_url = 'index.php?option=com_sportsmanagement';
            ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVE_PRESSEBERICHT'), 'upload');
            parent::display($tpl);
            return;
        }

        $this->form = $this->get('Form');
        $this->item = $this->get('Item');
        $this->state = $this->get('State');
        $this->tmpl = $input->getCmd('tmpl', '');

        if ($errors = $this->get('Errors')) {
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Match form could not be loaded.', 500);
        }

        $model = $this->getModel();

        if (!$model instanceof MatchModel) {
            throw new \RuntimeException('Match view requires MatchModel.', 500);
        }

        $matchId = (int) ($this->item->id ?? $input->getInt('id', 0));
        $this->match = $model->getMatchData($matchId) ?: null;

        if (!$this->match && $matchId > 0) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        if (!$this->match) {
            $this->match = (object) [
                'id' => $matchId,
                'project_id' => 0,
                'hometeam' => '',
                'awayteam' => '',
                'old_match_id' => 0,
                'new_match_id' => 0,
                'team1_legs' => 0,
                'team2_legs' => 0,
            ];
        }

        $this->projectId = (int) ($this->match->project_id ?? 0);

        if ($this->projectId <= 0 && $matchId <= 0) {
            $this->projectId = (int) $app->getUserState('com_sportsmanagement.pid', 0);
        }

        if ($this->projectId > 0) {
            $app->setUserState('com_sportsmanagement.pid', $this->projectId);
            $this->project = ProjectModel::getProject($this->projectId) ?: null;
        }

        if ($this->getLayout() === 'editreferees') {
            if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $this->prepareReferees($model, $matchId);
            parent::display($tpl);
            return;
        }

        $oldMatchId = (int) ($this->item->old_match_id ?? $this->match->old_match_id ?? 0);
        $newMatchId = (int) ($this->item->new_match_id ?? $this->match->new_match_id ?? 0);
        $this->oldMatchOptions = $model->getMatchRelationsOptions($this->projectId, [$matchId, $newMatchId]);
        $this->newMatchOptions = $model->getMatchRelationsOptions($this->projectId, [$matchId, $oldMatchId]);

        $this->extended = (new ExtendedFormHelper())->load(
            'extended',
            'match',
            (string) ($this->item->extended ?? $this->match->extended ?? '')
        );

        $this->prepareScoreFields();
        $this->addToolbar($matchId <= 0);

        parent::display($tpl);
    }

    /** Prepare the lineup editor from the persisted fixture and season registrations. */
    private function prepareLineup(MatchModel $model, int $matchId, int $teamId): void
    {
        $match = $model->getMatchTeams($matchId);
        if (!$match || $teamId <= 0 || !in_array($teamId, [$match->projectteam1_id, $match->projectteam2_id], true)
            || (int) $match->project_id <= 0) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->match = $this->item = $this->teams = $match;
        $this->projectId = $this->project_id = (int) $match->project_id;
        $this->projectws = $this->project = ProjectModel::getProject($this->projectId);
        if (!$this->projectws) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->tid = $teamId;
        $this->teamname = (string) ($teamId === $match->projectteam1_id ? $match->team1 : $match->team2);
        $this->positions = $model->getProjectPositionsOptions(0, 1, $this->projectId);
        $this->staffpositions = $model->getProjectPositionsOptions(0, 2, $this->projectId);
        if (!$this->positions) {
            throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_NO_POS'), 400);
        }

        $options = static function (array $people, bool $shirt = false): array {
            $result = [];
            foreach ($people as $person) {
                $name = trim((string) ($person->firstname ?? '') . ' ' . (string) ($person->lastname ?? ''));
                if ($name === '') {
                    $name = (string) ($person->nickname ?? '');
                }
                $label = ($shirt ? '[' . (string) ($person->jerseynumber ?? '') . '] ' : '') . $name;
                $result[] = HTMLHelper::_('select.option', (int) $person->value, $label);
            }
            return $result;
        };
        $select = static fn (array $entries, string $name, string $id, string $class, int $size): string =>
            HTMLHelper::_('select.genericlist', $entries, $name,
                ['class' => $class, 'multiple' => 'multiple', 'size' => $size], 'value', 'text', null, $id);

        $assignedPlayers = [];
        foreach ($this->positions as $positionId => $position) {
            $rows = $model->getRoster($teamId, (int) $position->value, $matchId);
            $this->starters[$positionId] = $rows;
            $assignedPlayers += $rows;
            $this->lists['team_players' . $positionId] = $select($options($rows, true),
                'position' . $positionId . '[]', 'position' . $positionId, 'form-select position-starters', 4);
        }
        $availablePlayers = $model->getTeamPersons($teamId, array_keys($assignedPlayers), 1, $matchId);
        $this->lists['team_players'] = $select($options($availablePlayers, true), 'roster[]', 'roster', 'form-select', 18);
        $this->playersoptionsout = array_merge([HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_PLAYER_OUT'))], $options($assignedPlayers));
        $this->playersoptionsin = array_merge([HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_PLAYER_IN'))], $options($availablePlayers));
        $positionOptions = [HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_IN_POSITION'))];
        foreach ($this->positions as $position) {
            $positionOptions[] = HTMLHelper::_('select.option', (int) $position->posid, $position->text);
        }
        $this->lists['projectpositions'] = HTMLHelper::_('select.genericlist', $positionOptions, 'project_position_id',
            ['class' => 'form-select'], 'value', 'text', 0, 'project_position_id');

        $staff = $model->getMatchPersons($teamId, 0, $matchId, 'staff');
        $availableStaff = $model->getTeamPersons($teamId, array_keys($staff), 2, $matchId);
        $this->lists['team_staffs'] = $select($options($availableStaff), 'staff[]', 'staff', 'form-select', 18);
        foreach ($this->staffpositions as $positionId => $position) {
            $rows = array_filter($staff, static fn ($person): bool => (int) $person->project_position_id === (int) $position->posid);
            $this->lists['team_staffs' . $positionId] = $select($options($rows), 'staffposition' . $positionId . '[]',
                'staffposition' . $positionId, 'form-select position-staff', 4);
        }
        $this->lists['captain'] = [HTMLHelper::_('select.option', 0, Text::_('JNO')), HTMLHelper::_('select.option', 1, Text::_('JYES'))];
        $this->substitutions = array_values($model->getSubstitutions($teamId, $matchId)[$teamId] ?? []);
        $projectTime = (int) ($this->projectws->game_regular_time ?? 0) + (int) ($match->overtime ?? 0);
        if (!empty($this->projectws->allow_add_time)) {
            $projectTime += (int) ($this->projectws->add_time ?? 0);
        }
        $assets = $this->getDocument()->getWebAssetManager();
        $assets->registerAndUseScript('com_sportsmanagement.admin.lineup-timeline',
            'administrator/components/com_sportsmanagement/assets/js/diddioeler.js', ['version' => 'auto'], ['defer' => true], ['jquery', 'core']);
        $assets->addInlineScript('var baseajaxurl = ' . json_encode(Uri::root() . 'administrator/index.php?option=com_sportsmanagement', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            . '; var matchid = ' . $matchId . '; var teamid = ' . $teamId . '; var projecttime = ' . $projectTime
            . '; var str_delete = ' . json_encode(Text::_('JACTION_DELETE'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';');
    }

    /** Prepare the native statistics popup from the persisted fixture context. */
    private function prepareStatistics(MatchModel $model, int $matchId): void
    {
        $this->teams = $model->getMatchTeams($matchId);
        if (!$this->teams || (int) $this->teams->project_id <= 0) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->item = $this->teams;
        $this->match = $this->teams;
        $this->projectId = $this->project_id = (int) $this->teams->project_id;
        $homeId = (int) $this->teams->projectteam1_id;
        $awayId = (int) $this->teams->projectteam2_id;
        $this->positions = $model->getProjectPositionsOptions(0, 1, $this->projectId);
        $this->staffpositions = $model->getProjectPositionsOptions(0, 2, $this->projectId);
        $this->homeRoster = $model->getMatchPersons($homeId, 0, $matchId, 'player');
        $this->awayRoster = $model->getMatchPersons($awayId, 0, $matchId, 'player');
        $this->homeStaff = $model->getMatchPersons($homeId, 0, $matchId, 'staff');
        $this->awayStaff = $model->getMatchPersons($awayId, 0, $matchId, 'staff');
        $this->stats = $model->getInputStats($this->projectId);
        $this->playerstats = $model->getMatchStatsInput($matchId, $homeId, $awayId);
        $this->staffstats = $model->getMatchStaffStatsInput($matchId, $homeId, $awayId);
        if (!$this->stats) {
            SportsManagementAdministratorApplicationResolver::resolve()->enqueueMessage(
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_NO_STATS_POS'), 'warning'
            );
        }
    }

    /**
     * Load available referee assignments and roles for the match.
     *
     * @param MatchModel $model model value.
     * @param int $matchId matchId value.
     * @return void
     */
    private function prepareReferees(MatchModel $model, int $matchId): void
    {
        if ($matchId <= 0 || $this->projectId <= 0) {
            throw new \RuntimeException('Match referee assignment requires an existing match and project.', 400);
        }

        $this->teamsAsReferees = (int) ($this->project->teams_as_referees ?? 0) === 1;
        $this->refereePositions = $model->getRefereePositions($this->projectId);
        $this->availableReferees = $model->getAvailableRefereeOptions(
            $this->projectId,
            $matchId,
            $this->teamsAsReferees
        );
        $this->assignedReferees = $model->getAssignedReferees(
            $this->projectId,
            $matchId,
            $this->teamsAsReferees
        );

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ER_TITLE'), 'users');
    }

    /**
     * Remove unused leg-scoring fields for projects without legs.
     * @return void
     */
    private function prepareScoreFields(): void
    {
        if ((int) ($this->project->use_legs ?? 0) === 1) {
            return;
        }

        $this->form->removeField('team1_legs');
        $this->form->removeField('team2_legs');
    }

    /**
     * Register the administrator toolbar for creating or editing a match.
     *
     * @param bool $isNew isNew value.
     * @return void
     */
    private function addToolbar(bool $isNew): void
    {
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_MATCH_NEW' : 'COM_SPORTSMANAGEMENT_MATCH_EDIT'),
            'calendar'
        );
        $user = SportsManagementAdministratorApplicationResolver::resolve()->getIdentity();
        if ($user->authorise($isNew ? 'core.create' : 'core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::apply('match.apply');
            ToolbarHelper::save('match.save');
        }
        ToolbarHelper::cancel(
            $this->tmpl === 'component' ? 'match.cancelmodal' : 'match.cancel',
            $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE'
        );
    }
}
