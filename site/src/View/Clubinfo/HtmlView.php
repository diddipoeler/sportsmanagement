<?php
/**
 * Joomla 5/6 Clubinfo migration.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Clubinfo;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\ClubHistoryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ClubKmlHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ExtendedDataHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ExtraFieldsReadHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\LocationAddressHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\ClubHistoryViewDataModel;
use Diddipoeler\Component\SportsManagement\Site\Model\ClubinfoModel;
use Diddipoeler\Component\SportsManagement\Site\Model\ClubinfoViewDataModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementProjectHtmlView;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

final class HtmlView extends SportsManagementProjectHtmlView
{
    public $model;
    public $jinput;
    public $document;
    public ?object $club = null;
    public ?object $clubassoc = null;
    public ?object $new_club = null;
    public $geo = null;
    public int $databaseSelector = 0;
    public bool $checkextrafields = false;
    public array $extrafields = [];
    public array $extended = [];
    public array $teams = [];
    public array $stadiums = [];
    public array $playgrounds = [];
    public bool $showediticon = false;
    public ?string $address_string = null;
    public $rssfeeditems = null;
    public $rssDoc = null;
    public array $mapconfig = ['map_kmlfile' => 0];
    public array $logohistory = [];
    public array $logohistory_detail = [];

    /** @deprecated Kept for third-party template compatibility. */
    public array $clubhistory = [];

    public string $clubhistoryhtml = '';

    /** @deprecated Kept for third-party template compatibility. */
    public array $clubhistoryfamilytree = [];

    /** @deprecated Kept for third-party template compatibility. */
    public $genfamilytree = null;

    public string $familytree = '';

    /** @deprecated Kept for third-party template compatibility. */
    public array $clubhistorytree = [];

    /** @deprecated Kept for third-party template compatibility. */
    public $clubhistorysorttree = '';

    public int $show_debug_info = 0;
    public int $modid = 0;
    public array $output = [];
    public string $kmlpath = '';
    public string $kmlfile = '';

    /**
     * Initialise the club profile view with legacy template input access.
     * @param array $config Joomla view configuration.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);

        $this->jinput = $this->input;
    }

    /**
     * Skip historical presentation bootstrap for native club profile views.
     * @return bool False because native services provide the dependencies.
     */
    protected function requiresLegacyPresentationDependencies(): bool
    {
        return false;
    }

    /**
     * Avoid legacy jQuery loading on the native club profile page.
     * @return bool False when no legacy jQuery is required.
     */
    protected function requiresJquery(): bool
    {
        return false;
    }

    /**
     * Determine whether the configured legacy JCE media box is needed.
     * @return bool True only for the historic modal mode 2.
     */
    protected function requiresJceMediaBox(): bool
    {
        return (int) ($this->overallconfig['use_jquery_modal'] ?? 0) === 2;
    }

    /**
     * Prepare the full frontend club profile and historical information.
     * Validates the club model, fetches the club, association, teams,
     * venues, extended data and logo history, and optionally builds RSS,
     * KML, predecessor trees and successor history. Sets the translated
     * browser title and registers assets through Joomla document services.
     * @return void
     * @throws \RuntimeException If the required club model is unavailable.
     */
    protected function prepareView(): void
    {
        $this->document = $this->getDocument();
        if ($this->document instanceof HtmlDocument) {
            $this->document->getWebAssetManager()->useStyle('fontawesome');
        }

        /** @var ClubinfoModel $model */
        $model = $this->getModel();
        if (!$model instanceof ClubinfoModel) {
            throw new \RuntimeException('Clubinfo view requires ClubinfoModel.', 500);
        }

        $this->model = $model;
        $viewName = $this->input->getCmd('view', 'clubinfo');
        $clubId = max(0, $this->input->getInt('cid', 0));
        // The shared view constructor has already validated the raw mode.
        // Do not reinterpret it with Joomla's coercing integer filter.
        $this->logohistory_detail = [];
        $this->mapconfig = ['map_kmlfile' => 0];

        $database = $model->getSportsManagementDatabase();
        $viewDataModel = $this->createRelatedSiteModel(ClubinfoViewDataModel::class, $this->databaseSelector);
        $this->checkextrafields = ExtraFieldsReadHelper::hasFields($database, $viewName);

        $this->club = $viewDataModel->getClubById($clubId, true);
        if (!$this->club) {
            $this->headertitle = Text::_('COM_SPORTSMANAGEMENT_CLUBINFO_PAGE_TITLE');
            $this->document->setTitle($this->headertitle);
            return;
        }

        $clubId = (int) $this->club->id;
        $this->logohistory = $model->getLogoHistory($clubId, 0);
        foreach ($this->logohistory as $entry) {
            $logo = (string) ($entry->logo_big ?? '');
            if ($logo !== '') {
                $this->logohistory_detail[$logo][] = (string) ($entry->seasonname ?? '');
            }
        }

        if ($this->checkextrafields) {
            $this->extrafields = ExtraFieldsReadHelper::load($database, $clubId, $viewName);
        }

        $this->clubassoc = $viewDataModel->getAssociationById((int) ($this->club->associations ?? 0));
        $this->extended = ExtendedDataHelper::toArray((string) ($this->club->extended ?? ''));

        $showTeams = (int) ($this->config['show_teams_of_club'] ?? 1);
        $this->teams = $viewDataModel->getTeamsByClub($clubId, $showTeams);

        if ((int) ($this->project->id ?? 0) > 0) {
            $this->stadiums = $viewDataModel->getStadiumIds($clubId, $this->teams);
            $this->playgrounds = $viewDataModel->getPlaygroundsByIds($this->stadiums);
        }

        $identity = $this->app->getIdentity();
        $this->showediticon = $identity !== null && (int) ($identity->id ?? 0) > 0 && (
            $identity->authorise('core.edit', 'com_sportsmanagement')
            || $identity->authorise('club.edit', 'com_sportsmanagement')
            || ((int) $identity->id > 0 && (int) ($this->club->admin ?? 0) === (int) $identity->id)
        );
        $this->address_string = LocationAddressHelper::build($database, $this->club);

        if (!empty($this->config['show_club_rssfeed'])) {
            $rssfeedlink = (string) ($this->extended['COM_SPORTSMANAGEMENT_CLUB_RSS_FEED'] ?? '');
            if ($rssfeedlink !== '') {
                $this->rssfeeditems = $viewDataModel->getRssFeeds(
                    $rssfeedlink,
                    (int) ($this->overallconfig['rssitems'] ?? 10)
                );
            }
        }

        if (!empty($this->config['show_maps'])) {
            if (!empty($this->config['use_which_map'])) {
                $this->mapconfig = array_merge(
                    ['map_kmlfile' => 0],
                    $model->getTemplateConfig('map')
                );
            }

            if (!empty($this->mapconfig['map_kmlfile'])) {
                $latitude = is_numeric($this->club->latitude ?? null)
                    ? (float) $this->club->latitude
                    : null;
                $longitude = is_numeric($this->club->longitude ?? null)
                    ? (float) $this->club->longitude
                    : null;

                if (ClubKmlHelper::write(
                    $clubId,
                    (string) $this->address_string,
                    (string) ($this->club->name ?? ''),
                    (string) ($this->club->logo_big ?? ''),
                    $latitude,
                    $longitude
                )) {
                    $this->kmlfile = $clubId . '-club.kml';
                    $this->kmlpath = rtrim((string) Uri::root(), '/') . '/tmp/' . $this->kmlfile;
                }
            }
        }

        $this->show_debug_info = (int) ComponentHelper::getParams('com_sportsmanagement')
            ->get('show_debug_info', 0);

        $pageTitle = Text::_('COM_SPORTSMANAGEMENT_CLUBINFO_PAGE_TITLE')
            . ': ' . (string) ($this->club->name ?? '');
        $this->headertitle = $pageTitle;
        $this->modid = $clubId;

        if (!empty($this->config['show_fusion'])) {
            $historyModel = $this->createRelatedSiteModel(ClubHistoryViewDataModel::class, $this->databaseSelector);
            $relations = $historyModel->getRelations();
            $treeMode = (int) ($this->config['show_bootstrap_tree'] ?? 0);

            $this->familytree = ClubHistoryPresentationHelper::renderPredecessorTree(
                $relations,
                $clubId,
                $treeMode,
                $this->databaseSelector
            );

            if ((int) ($this->club->new_club_id ?? 0) > 0) {
                $this->new_club = $viewDataModel->getClubById((int) $this->club->new_club_id, false);
                $this->clubhistoryhtml = ClubHistoryPresentationHelper::renderSuccessorHistory(
                    $relations,
                    $clubId,
                    $this->new_club,
                    $this->databaseSelector
                );
            }

            if ($this->document instanceof HtmlDocument) {
                $assets = $this->document->getWebAssetManager();

                if ($treeMode > 0) {
                    $assets->registerAndUseStyle(
                        'com_sportsmanagement.clubinfo.familytree',
                        'components/com_sportsmanagement/assets/css/bootstrap-familytree.css',
                        ['version' => 'auto']
                    );
                } else {
                    $assets->registerAndUseScript(
                        'com_sportsmanagement.clubinfo.familytree',
                        Uri::root(true) . '/components/com_sportsmanagement/assets/js/clubinfo-familytree.js',
                        ['version' => 'auto'],
                        ['defer' => true]
                    );
                    $assets->registerAndUseStyle(
                        'com_sportsmanagement.clubinfo.tree',
                        'components/com_sportsmanagement/assets/css/bootstrap-tree2.css',
                        ['version' => 'auto']
                    );
                }
            }
        }

        $this->document->setTitle($pageTitle);

        if (!isset($this->config['table_class'])) {
            $this->config['table_class'] = 'table';
        }
    }
}
