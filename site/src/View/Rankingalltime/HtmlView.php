<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Rankingalltime view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Rankingalltime;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Model\RankingalltimeCalculatorModel;
use Diddipoeler\Component\SportsManagement\Site\Model\RankingalltimeModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementProjectHtmlView;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;

/** Joomla 5/6 site view for the all-time ranking. */
final class HtmlView extends SportsManagementProjectHtmlView
{
    public array $ranking_order = [];
    public array $projectids = [];
    public array $projectnames = [];
    public string $project_ids = '';
    public array $teams = [];
    public array $matches = [];
    public array $ranking = [];
    public array $tableconfig = [];
    public array $currentRanking = [];
    public array $current = [];
    public array $previousRanking = [];
    public array $previousgames = [];
    public array $colors = [];
    public array $divisions = [];
    public string $action = '';
    public array $mapTeams = [];
    public array $mapconfig = [];

    /**
     * Prefer migrated native layouts while preserving site template overrides
     * without falling back to historical map layouts.
     *
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->addTemplatePath(JPATH_SITE . '/components/com_sportsmanagement/tmpl/rankingalltime');
        $template = (string) $this->app->getTemplate();
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $template)) {
            $override = JPATH_SITE . '/templates/' . $template . '/html/com_sportsmanagement/rankingalltime';
            if (is_dir($override)) {
                $this->addTemplatePath($override);
            }
        }
    }

    /**
     * The standard all-time ranking layout uses native links and disclosures.
     * @return bool False because no general jQuery script is needed.
     */
    protected function requiresJquery(): bool
    {
        return false;
    }

    /**
     * Load JCE MediaBox only for its explicitly configured image popup mode.
     * @return bool True if JCE MediaBox is selected.
     */
    protected function requiresJceMediaBox(): bool
    {
        return (int) ($this->overallconfig['use_jquery_modal'] ?? 0) === 2;
    }

    /**
     * Assemble all-time standings over the configured projects and seasons.
     *
     * Resolves the native RankingalltimeModel and calculator, merges active
     * menu settings, loads teams and optional match history, prepares
     * ranking tables and colours, then sets the page title and messages.
     *
     * @return void
     * @throws \RuntimeException If the all-time ranking model is missing.
     */
    protected function prepareView(): void
    {
        $dataModel = $this->getModel();
        if (!$dataModel instanceof RankingalltimeModel) {
            throw new \RuntimeException('All-time ranking view requires RankingalltimeModel.', 500);
        }

        $comeFromMenu = $this->mergeActiveMenuParameters();
        $this->ranking_order = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) ($this->config['ranking_order'] ?? ''))
        )));

        $databaseSelector = $this->databaseSelector;
        $dataModel->setDatabaseSelector($databaseSelector);

        $calculator = $this->createRelatedSiteModel(RankingalltimeCalculatorModel::class, $databaseSelector);

        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
        }


        $this->projectids = $dataModel->getProjectIds();
        $this->projectnames = $dataModel->getProjectNames();
        $this->project_ids = implode(',', $this->projectids);

        $teamRows = $dataModel->getAllTeams($this->projectids);
        $this->teams = $dataModel->initialiseTeams($teamRows);
        $calculator->_teams = $teamRows;
        $calculator->teams = $this->teams;
        $calculator->project_ids_array = $this->projectids;
        $calculator->project_ids = $this->project_ids;

        RankingalltimeCalculatorModel::$rankingalltimetips[] = Text::_(
            'Wir verarbeiten ' . count($this->projectids) . ' Projekte/Saisons !'
        );
        RankingalltimeCalculatorModel::$rankingalltimetips[] = Text::_(
            'Wir verarbeiten ' . count($this->teams) . ' Vereine !'
        );

        $forceRankingCache = (bool) ComponentHelper::getParams('com_sportsmanagement')->get('force_ranking_cache', 0);
        if ($forceRankingCache) {
            $this->matches = [];
            $calculator->_matches = [];
        } else {
            $this->matches = $dataModel->getAllMatches($this->projectids);
            $calculator->_matches = $this->matches;
            RankingalltimeCalculatorModel::$rankingalltimetips[] = Text::_(
                'Wir verarbeiten ' . count($this->matches) . ' Spiele !'
            );
        }

        $useNegPoints = (int) ($this->config['use_negpoints_ranking_all_time'] ?? 0);
        $this->ranking = $calculator->getAllTimeRanking($useNegPoints);
        $this->tableconfig = $calculator->getAllTimeParams($comeFromMenu, $this->config);
        $this->currentRanking = $calculator->getCurrentRanking($this->ranking_order);
        $this->config = $calculator->getAllTimeParams($comeFromMenu, $this->config);

        if (!empty($this->config['show_ranking_maps'])) {
            $this->mapTeams = $dataModel->getMapClubs($this->projectids);
            if ($this->mapTeams && $document instanceof HtmlDocument) {
                $wa = $document->getWebAssetManager();
                $wa->registerAndUseStyle('com_sportsmanagement.ranking.leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
                $wa->registerAndUseScript('com_sportsmanagement.ranking.leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js');
                $wa->registerAndUseScript('com_sportsmanagement.ranking.map', 'components/com_sportsmanagement/assets/js/ranking-map.js', ['version' => 'auto'], ['defer' => true], ['com_sportsmanagement.ranking.leaflet']);
            }
        }

        $this->action = $this->uri->toString();
        $this->colors = $dataModel->parseColors((string) ($this->config['colors'] ?? ''));
        $document->setTitle(Text::_('COM_SPORTSMANAGEMENT_RANKINGALLTIME_PAGE_TITLE'));

        $this->warnings = RankingalltimeCalculatorModel::$rankingalltimewarnings;
        $this->tips = RankingalltimeCalculatorModel::$rankingalltimetips;
        $this->notes = RankingalltimeCalculatorModel::$rankingalltimenotes;
    }

    /**
     * Merge ranking options from an active all-time ranking menu item.
     *
     * Leaves the view configuration unchanged when the active Joomla menu
     * item targets another view, preserving the standard view defaults.
     *
     * @return bool True when matching menu options were applied.
     */
    private function mergeActiveMenuParameters(): bool
    {
        $menu = $this->app->getMenu();
        $item = $menu->getActive();

        if (!$item || (($item->query['view'] ?? '') !== 'rankingalltime')) {
            return false;
        }

        foreach ($menu->getParams((int) $item->id)->toArray() as $key => $value) {
            $this->config[$key] = $value;
        }

        return true;
    }
}
