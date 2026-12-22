<?php
/**
 * Joomla 5/6 administrator view for individual-sport match rows.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Jlextindividualsportes;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextindividualsportesModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchPairingService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchViewService;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\LegacyModelDatabaseHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\IndividualMatchSetupService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Uri\Uri;

/** Joomla 5/6 administrator view for individual-sport match rows. */
final class HtmlView extends BaseHtmlView
{
    public $state;
    public $pagination;
    public int $total = 0;
    public array $matches = [];
    public array $singlematches = [];
    public array $lists = [];
    public array $ProjectTeams = [];
    public array $getHomePlayer = [];
    public array $getAwayPlayer = [];
    public array $homeplayers = [];
    public array $awayplayers = [];
    public array $homeplayers_position = [];
    public array $awayplayers_position = [];
    public array $show_matches = [];
    public array $match_generated = [];
    public ?object $projectws = null;
    public ?object $roundws = null;
    public ?object $project = null;
    public string $sortDirection = 'ASC';
    public string $sortColumn = 'mc.id';
    public string $request_url = '';
    public string $view = 'jlextindividualsportes';
    public int $project_id = 0;
    public int $pid = 0;
    public int $id = 0;
    public int $match_id = 0;
    public int $rid = 0;
    public int $projectteam1_id = 0;
    public int $projectteam2_id = 0;
    public int $massadd = 0;
    public int $generate_matches = 0;
    public int $close = 0;
    public bool $debug = false;

    public int $databaseSelector = 0;
    public bool $canSetup = false;
    public bool $setupRequired = false;

    /**
     * Render the editor using the verified parent fixture without creating games.
     * @param string|null $tpl Optional template name.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof JlextindividualsportesModel) {
            throw new \RuntimeException('JlextindividualsportesModel is required.');
        }

        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $input = $app->getInput();
        $this->request_url = Uri::getInstance()->toString();
        $this->pid = self::positiveId($input->get('pid', $app->getUserState('com_sportsmanagement.pid', 0), 'raw'));
        $this->project_id = $this->pid;
        $this->id = self::positiveId($input->get('id', 0, 'raw'));
        $this->match_id = $this->id;
        $this->databaseSelector = LegacyModelDatabaseHelper::selector();
        $this->canSetup = $app->getIdentity()->authorise('core.create', 'com_sportsmanagement');
        $this->massadd = $input->getInt('massadd', 0);
        $this->close = $input->getInt('close', 0);
        $this->debug = (bool) $app->get('debug', false);

        $database = $model->getSportsManagementDatabase();
        if ($this->databaseSelector === 1 && $database === Factory::getContainer()->get(DatabaseInterface::class)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $service = new IndividualMatchViewService($database);
        $fixture = $service->getFixture($this->pid, $this->id);
        if (!$fixture) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $model->setFixtureId($this->id);
        $this->rid = (int) $fixture->round_id;
        $this->projectteam1_id = (int) $fixture->projectteam1_id;
        $this->projectteam2_id = (int) $fixture->projectteam2_id;
        $this->projectws = $service->getProject($this->pid);
        $this->project = $this->projectws;

        if (!$this->projectws) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }

        $seasonId = (int) ($this->projectws->season_id ?? 0);
        $app->setUserState('com_sportsmanagement.pid', $this->pid);
        $app->setUserState('com_sportsmanagement.rid', $this->rid);
        $app->setUserState('com_sportsmanagement.season_id', $seasonId);
        $this->roundws = $service->getRound($this->rid)
            ?: (object) ['id' => 0, 'project_id' => $this->pid, 'name' => '', 'round_date_first' => ''];

        $layout = preg_replace('/_(3|4)$/', '', (string) $this->getLayout());

        if ($layout === 'generate') {
            $this->prepareGenerate($service, $seasonId);
        } else {
            $this->prepareDefault($model, $service, $seasonId);
        }

        parent::display($tpl);
    }

    /**
     * Load existing games and available players; offer explicit setup if games are absent.
     * @param JlextindividualsportesModel $model List model.
     * @param IndividualMatchViewService $service Read service.
     * @param int $seasonId Project season.
     * @return void
     */
    private function prepareDefault(
        JlextindividualsportesModel $model,
        IndividualMatchViewService $service,
        int $seasonId
    ): void {
        $this->state = $model->getState();
        $this->sortDirection = (string) $this->state->get('list.direction', 'ASC');
        $this->sortColumn = (string) $this->state->get('list.ordering', 'mc.id');

        $this->singlematches = $service->getSingleMatches($this->match_id);
        $counts = [];
        $numbers = [];
        foreach ($this->singlematches as $game) {
            $type = (string) ($game->match_type ?? '');
            $counts[$type] = ($counts[$type] ?? 0) + 1;
            if (preg_match('/^0*[1-5]$/D', (string) ($game->match_number ?? ''))) {
                $numbers[(int) $game->match_number] = true;
            }
        }
        foreach (IndividualMatchSetupService::targetCounts($this->projectws) as $type => $target) {
            if (($counts[$type] ?? 0) < $target) {
                $this->setupRequired = true;
            }
        }
        if (($this->projectws->sports_type_name ?? '') === 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD') {
            $this->setupRequired = count($numbers) < 5;
        }
        $this->matches = $model->getItems() ?: [];
        $this->total = (int) $model->getTotal();
        $this->pagination = $model->getPagination();

        $homePlayers = $service->getAvailableTeamPersons(
            $this->pid,
            $seasonId,
            $this->projectteam1_id,
            1
        );
        $awayPlayers = $service->getAvailableTeamPersons(
            $this->pid,
            $seasonId,
            $this->projectteam2_id,
            1
        );
        $placeholder = HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_TEAM_PLAYER'));
        $this->lists = [
            'search_mode' => '',
            'homeplayer' => array_merge([$placeholder], $homePlayers),
            'awayplayer' => array_merge([$placeholder], $awayPlayers),
            'match_result_type' => [
                HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_RT')),
                HTMLHelper::_('select.option', 1, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_OT')),
                HTMLHelper::_('select.option', 2, Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_SO')),
            ],
        ];
        $this->ProjectTeams = $model->getProjectTeams($this->pid) ?: [];
        $this->getHomePlayer = $homePlayers ?: [$this->temporaryPlayer()];
        $this->getAwayPlayer = $awayPlayers ?: [$this->temporaryPlayer()];
        $this->setLayout('default');
    }

    /**
     * Read the two team rosters and build the pairing preview.
     * @param IndividualMatchViewService $service Read service.
     * @param int $seasonId Project season.
     * @return void
     */
    private function prepareGenerate(IndividualMatchViewService $service, int $seasonId): void
    {
        $this->homeplayers = $service->getProjectTeamPlayers($seasonId, $this->projectteam1_id);
        $this->awayplayers = $service->getProjectTeamPlayers($seasonId, $this->projectteam2_id);
        $homeRoster = $service->getMatchRosterPlayers($seasonId, $this->projectteam1_id, $this->match_id);
        $awayRoster = $service->getMatchRosterPlayers($seasonId, $this->projectteam2_id, $this->match_id);
        $this->homeplayers_position = $this->positionMap($homeRoster);
        $this->awayplayers_position = $this->positionMap($awayRoster);
        $this->generate_matches = count($homeRoster);

        $pairing = new IndividualMatchPairingService();
        $this->match_generated = $pairing->patterns();
        $this->show_matches = $pairing->build(
            (int) ($this->projectws->match_generated ?? 0),
            $this->homeplayers_position,
            $this->awayplayers_position,
            count($homeRoster),
            count($awayRoster)
        );

        if (!$this->show_matches && ($homeRoster || $awayRoster)) {
            Log::add(
                sprintf('No individual-match pairing card for %d home and %d away players.', count($homeRoster), count($awayRoster)),
                Log::WARNING,
                'jsmerror'
            );
        }

        $this->setLayout('default_generate');
    }

    /**
     * Map nominated roster positions to player IDs.
     * @param array $rows Roster entries.
     * @return array<string,int> Position map.
     */
    private function positionMap(array $rows): array
    {
        $positions = [];

        foreach ($rows as $row) {
            $name = trim((string) ($row->project_position_name ?? ''));
            $playerId = (int) ($row->teamplayer_id ?? 0);
            if ($name !== '' && $playerId > 0) {
                $positions[$name] = $playerId;
            }
        }

        return $positions;
    }

    /**
     * Validate a positive request identifier without coercing malformed input.
     * @param mixed $value Raw identifier.
     * @return int Positive ID, or zero when invalid.
     */
    private static function positiveId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]+$/D', (string) $value)) {
            return 0;
        }
        return (int) filter_var(ltrim((string) $value, '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    /**
     * Provide the existing empty roster option when no players are available.
     * @return object Placeholder option.
     */
    private function temporaryPlayer(): object
    {
        return (object) ['value' => 0, 'text' => 'TempPlayer'];
    }
}
