<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage rankingmatrix
 * @file       view.html.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Legacy\ClubLogoHistoryAdapter;
use Diddipoeler\Component\SportsManagement\Site\Model\ClubinfoModel;
use Diddipoeler\Component\SportsManagement\Site\Model\MatrixModel;
use Diddipoeler\Component\SportsManagement\Site\Model\RankingModel;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;

$matrixViewFile = JPATH_COMPONENT_SITE . '/views/matrix/view.html.php';

if (!class_exists('sportsmanagementViewMatrix', false) && is_file($matrixViewFile)) {
    require_once $matrixViewFile;
}

if (!class_exists('sportsmanagementViewMatrix')) {
    throw new \RuntimeException('SportsManagement Matrix parent view could not be loaded.', 500);
}

$nativeDependencies = [
    MatrixModel::class => [
        JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
        JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
        JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
        JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
        JPATH_SITE . '/components/com_sportsmanagement/src/Model/MatrixModel.php',
    ],
    RankingModel::class => [
        JPATH_SITE . '/components/com_sportsmanagement/src/Model/RankingModel.php',
    ],
    ClubinfoModel::class => [
        JPATH_SITE . '/components/com_sportsmanagement/src/Model/ClubinfoModel.php',
    ],
    ClubLogoHistoryAdapter::class => [
        JPATH_SITE . '/components/com_sportsmanagement/src/Legacy/ClubLogoHistoryAdapter.php',
    ],
];

foreach ($nativeDependencies as $class => $files) {
    if (!class_exists($class)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                require_once $file;
            }
        }
    }

    if (!class_exists($class)) {
        throw new \RuntimeException('SportsManagement ranking-matrix dependency could not be loaded: ' . $class, 500);
    }
}

/**
 * Ranking and matrix combined view.
 */
class sportsmanagementViewRankingmatrix extends sportsmanagementView
{
    public $mdlClub = null;

    /** Load project ranking and match-matrix data for the combined legacy layout. */
    public function init()
    {
        $this->jinput->set('r', 0);
        $this->params = $this->app->getParams();
        $this->roundcode = '';
        $this->matchdaysoptions = [];
        $databaseSelector = $this->jinput->getInt('cfg_which_database', 0);

        $assets = null;

        if ($this->document instanceof HtmlDocument) {
            $assets = $this->document->getWebAssetManager();
            $assets->registerAndUseScript(
                'com_sportsmanagement.rankingmatrix.script',
                'components/com_sportsmanagement/assets/js/smsportsmanagement.js',
                ['version' => 'auto']
            );
        }
        $this->pagination = $this->get('Pagination');

        $matrixModel = new MatrixModel();
        $matrixModel->setDatabaseSelector($databaseSelector);
        $rankingReader = new RankingModel();
        $rankingReader->setDatabaseSelector($databaseSelector);
        $clubLogoModel = new ClubinfoModel();
        $clubLogoModel->setDatabaseSelector($databaseSelector);

        $project = $matrixModel->getProject();
        if (!$project) {
            $this->document->setTitle(
                Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE') . ' & ' . Text::_('COM_SPORTSMANAGEMENT_MATRIX_PAGE_TITLE')
            );
            return;
        }

        $this->project = $project;
        $this->overallconfig = $matrixModel->getOverallConfig();
        $rankingconfig = $matrixModel->getTemplateConfig('ranking');
        $rankingmatrixconfig = $matrixModel->getTemplateConfig('rankingmatrix');
        $this->matrixconfig = $matrixModel->getTemplateConfig('matrix');
        $this->config = array_merge($this->overallconfig, $rankingconfig, $rankingmatrixconfig);
        $this->tableconfig = $rankingconfig;

        /** Ranking calculation remains a deliberate legacy boundary. */
        $rankingmodel = new sportsmanagementModelRanking();
        $rankingmodel::$from = 0;
        $rankingmodel::$to = 0;
        $rankingmodel->computeRanking($databaseSelector, 0, (string) $project->sport_type_name);

        $this->divisionid = MatrixModel::$divisionid;
        $this->division = $matrixModel->getDivision();
        $this->divisions = $matrixModel->getDivisions();
        $this->teams = $matrixModel->getProjectTeamsIndexed(MatrixModel::$divisionid);
        $this->results = $matrixModel->getMatrixResults((int) $project->id);
        $this->favteams = $matrixModel->getFavTeams();

        $routeparameter = [];
        $routeparameter['cfg_which_database'] = $databaseSelector;
        $routeparameter['s'] = $this->jinput->getInt('s', 0);
        $routeparameter['p'] = $project->slug;
        $routeparameter['division'] = 0;
        $routeparameter['r'] = (string) ($project->round_slug ?? '');
        $this->currenturl = sportsmanagementHelperRoute::getSportsmanagementRoute('rankingmatrix', $routeparameter);

        $this->rounds = $matrixModel->getRounds('ASC');
        $this->projectevents = $matrixModel->getProjectEvents();
        $this->action = $this->uri->toString();

        $this->previousRanking = $rankingmodel::$previousRanking;
        $this->currentRanking = $rankingmodel::$currentRanking;
        $this->current_round = $rankingmodel::$current_round;
        $this->teams = $matrixModel->getProjectTeamsIndexed(0);
        $this->mdlClub = new ClubLogoHistoryAdapter($clubLogoModel, $this->teams);
        $this->previousgames = $rankingReader->getPreviousGames((int) $rankingmodel::$round);

        if (!isset($this->config['teamnames'])) {
            $this->config['teamnames'] = 'name';
        }

        if (!isset($this->config['image_placeholder'])) {
            $this->config['image_placeholder'] = '';
        }

        $pageTitle = ($this->params->get('what_to_show_first', 0) == 0)
            ? Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE') . ' & ' . Text::_('COM_SPORTSMANAGEMENT_MATRIX_PAGE_TITLE')
            : Text::_('COM_SPORTSMANAGEMENT_MATRIX_PAGE_TITLE') . ' & ' . Text::_('COM_SPORTSMANAGEMENT_RANKING_PAGE_TITLE');

        if (isset($this->project->name)) {
            $pageTitle .= ' - ' . $this->project->name;
        }

        $this->document->setTitle($pageTitle);

        if ($assets !== null) {
            $assets->registerAndUseStyle(
                'com_sportsmanagement.rankingmatrix.style',
                'components/com_sportsmanagement/assets/css/' . $this->view . '.css',
                ['version' => 'auto']
            );
        }

        sportsmanagementHelperHtml::$project = $project;
        sportsmanagementHelperHtml::$teams = $this->teams;

        if ($this->params->get('show_map', 0)) {
            $this->allteams = $matrixModel->getProjectTeams(0);
            $this->mapconfig = $matrixModel->getTemplateConfig('map');

            foreach ($this->allteams as $row) {
                $addressParts = [];

                if (!empty($row->club_address)) {
                    $addressParts[] = $row->club_address;
                }

                if (!empty($row->club_state)) {
                    $addressParts[] = $row->club_state;
                }

                if (!empty($row->club_location)) {
                    $addressParts[] = !empty($row->club_zipcode)
                        ? $row->club_zipcode . ' ' . $row->club_location
                        : $row->club_location;
                }

                if (!empty($row->club_country)) {
                    $addressParts[] = JSMCountries::getShortCountryName($row->club_country);
                }

                $row->address_string = implode(', ', $addressParts);
            }
        }
    }
}
