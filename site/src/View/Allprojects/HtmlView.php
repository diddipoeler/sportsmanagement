<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Allprojects view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Allprojects;

\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Model\AllprojectsModel;
use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

final class HtmlView extends SportsManagementHtmlView
{
    public $state = null;
    public array $items = [];
    public $pagination = null;
    public string $tableclass = 'table';
    public string $template = 'ranking';
    public int $use_jquery_modal = 2;
    public string $filter = '';
    public object $form;
    public $user = null;
    public string $sortDirection = 'ASC';
    public string $sortColumn = 'v.name';
    public array $lists = [];
    public string $divclasscontainer = 'container-fluid';
    public string $divclassrow = 'row';
    public int $modalheight = 600;
    public int $modalwidth = 900;

    /**
     * Initialise the native project directory with shared component layouts.
     *
     * @param array $config Joomla view configuration options.
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->addTemplatePath(JPATH_SITE . '/components/com_sportsmanagement/tmpl/globalviews');
    }

    /**
     * Prepare and render the public SportsManagement project directory.
     *
     * Requires the native AllprojectsModel, loads list state and pagination,
     * sanitises the requested table CSS class, and prepares country, league
     * and season filters before rendering the Joomla view.
     *
     * @param string|null $tpl Optional Joomla layout template.
     * @return mixed Parent view display result.
     * @throws \RuntimeException If the expected list model is missing.
     */
    public function display($tpl = null)
    {
        $iconDocument = $this->getDocument();
        if ($iconDocument instanceof HtmlDocument) {
            $iconDocument->getWebAssetManager()->useStyle('fontawesome');
        }

        $model = $this->getModel();

        if (!$model instanceof AllprojectsModel) {
            throw new \RuntimeException('Allprojects view requires AllprojectsModel.', 500);
        }

        $tableClass = trim($this->input->getString('table_class', 'table'));
        $this->tableclass = preg_replace('/[^A-Za-z0-9_\- ]/', '', $tableClass) ?: 'table';
        $this->template = $this->input->getCmd('template', 'ranking') ?: 'ranking';
        $this->use_jquery_modal = $this->input->getInt('use_jquery_modal', 2);
        $this->modalheight = (int) $this->params->get('modal_popup_height', 600);
        $this->modalwidth = (int) $this->params->get('modal_popup_width', 900);

        $this->state = $model->getState();
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->filter = (string) $this->state->get('filter.search', '');
        $this->sortDirection = (string) $this->state->get('filter_order_Dir', 'ASC');
        $this->sortColumn = (string) $this->state->get('filter_order', 'v.name');
        $this->user = $this->app->getIdentity();
        $this->lists = $this->buildFilterLists($model);
        $this->form = (object) ['limitField' => $this->pagination->getLimitBox()];

        $this->getDocument()->setTitle(Text::_('COM_SPORTSMANAGEMENT_ALLPROJECTS_PAGE_TITLE'));
        parent::display($tpl);
    }

    /**
     * Build country, league and season selectors for the projects list.
     *
     * The selectors use the native SportsManagement database and the
     * existing Joomla HTML select API for compatibility with templates.
     *
     * @param AllprojectsModel $model Native projects listing model.
     * @return array<string,string> Rendered filter controls.
     */
    private function buildFilterLists(AllprojectsModel $model): array
    {
        $countryOptions = [
            HTMLHelper::_('select.option', '0', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_COUNTRY')),
            ...CountryPresentationHelper::options($model->getSportsManagementDatabase()),
        ];
        $lists = [
            'nation2' => HTMLHelper::_(
                'select.genericlist',
                $countryOptions,
                'filter_search_nation',
                'class="inputbox" style="width:140px;" onchange="this.form.submit();"',
                'value',
                'text',
                $this->state->get('filter.search_nation')
            ),
        ];

        $leagueOptions = [
            HTMLHelper::_('select.option', '', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_LEAGUES'), 'id', 'name'),
        ];
        $leagueOptions = array_merge($leagueOptions, $model->getLeagueOptions());
        $lists['leagues'] = HTMLHelper::_(
            'select.genericlist',
            $leagueOptions,
            'filter_search_leagues',
            'class="inputbox" style="width:140px;" onchange="this.form.submit();"',
            'id',
            'name',
            $this->state->get('filter.search_leagues')
        );

        $seasonOptions = [
            HTMLHelper::_('select.option', '', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_SEASONS'), 'id', 'name'),
        ];
        $seasonOptions = array_merge($seasonOptions, $model->getSeasonOptions());
        $lists['seasons'] = HTMLHelper::_(
            'select.genericlist',
            $seasonOptions,
            'filter_search_seasons',
            'class="inputbox" style="width:140px;" onchange="this.form.submit();"',
            'id',
            'name',
            $this->state->get('filter.search_seasons')
        );

        return $lists;
    }
}
