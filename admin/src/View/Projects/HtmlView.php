<?php
/**
 * Native Joomla 5/6 administrator projects list view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Projects;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CountryOptionsHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectsModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\ProjectsViewDataService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * Native Joomla 5/6 administrator projects list view.
 */
final class HtmlView extends BaseHtmlView
{
    /**
     * Resolve the active Joomla administrator application.
     * @return CMSApplicationInterface
     */
    private static function administratorApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    public $items = [];
    public $pagination;
    public $state;
    public $filterForm;
    public $activeFilters = [];
    public $model;
    public $user;
    public $projectData;
    public $lists = [];
    public $userfields = [];
    public $league = [];
    public $sports_type = [];
    public $season = [];
    public $search_agegroup = [];
    public $search_association = [];
    public $search_nation = [];
    /** Escaped country names and flags indexed by ISO alpha-3 code. */
    public array $countryPresentation = [];
    public $season_ids = [];
    public $show_notassign = 0;
    public string $sortDirection = 'ASC';
    public string $sortColumn = 'p.name';

    /**
     * Prepare and render the projects administration list.
     * Retrieves items, pagination and state directly from the native list
     * model and uses its already resolved connection for supplementary
     * project data. Optional filter failures are logged without SQL details.
     *
     * @param mixed $tpl Optional Joomla layout subtemplate.
     * @return mixed
     */
    public function display($tpl = null)
    {
        $this->model = $this->getModel();

        if (!$this->model instanceof ProjectsModel) {
            throw new \RuntimeException('ProjectsModel is unavailable.', 500);
        }

        $this->items = $this->model->getItems() ?: [];
        $this->pagination = $this->model->getPagination();
        $this->state = $this->model->getState();

        if ($errors = $this->model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        $app = self::administratorApplication();
        $this->user = $app->getIdentity();
        $this->show_notassign = (int) $this->state->get('filter.show_notassign', 0);
        $this->sortDirection = (string) $this->state->get('list.direction', 'ASC');
        $this->sortColumn = (string) $this->state->get('list.ordering', 'p.name');

        // Keep supplementary rows and filters on exactly the connection used
        // by the list model, including authorised external databases.
        $sportsManagementDatabase = $this->model->getSportsManagementDatabase();
        $service = new ProjectsViewDataService($sportsManagementDatabase);
        $this->projectData = $service;
        $this->userfields = $service->getExtraFields('project');
        $this->league = $service->getLeagues();
        $this->sports_type = $service->getSportsTypes();
        $this->season = $service->getSeasons();
        $this->search_agegroup = $service->getAgeGroups();
        $this->search_association = $service->getAssociations();
        $this->search_nation = $service->getCountries();
        $this->countryPresentation = CountryOptionsHelper::getListPresentation($sportsManagementDatabase);

        foreach ($this->items as $row) {
            $row->user_field = $service->getProjectExtraFieldNames((int) $row->id);
        }

        $this->lists = [
            'league' => $this->league,
            'sportstype' => $this->sports_type,
            'seasons' => $this->season,
            'nation' => array_merge(
                [HTMLHelper::_('select.option', '', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_COUNTRY'))],
                $this->search_nation
            ),
            'project_type' => [
                HTMLHelper::_('select.option', '', Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_PROJECTTYPE_FILTER')),
                HTMLHelper::_('select.option', 'SIMPLE_LEAGUE', Text::_('COM_SPORTSMANAGEMENT_SIMPLE_LEAGUE')),
                HTMLHelper::_('select.option', 'DIVISIONS_LEAGUE', Text::_('COM_SPORTSMANAGEMENT_DIVISIONS_LEAGUE')),
                HTMLHelper::_('select.option', 'TOURNAMENT_MODE', Text::_('COM_SPORTSMANAGEMENT_TOURNAMENT_MODE')),
                HTMLHelper::_('select.option', 'FRIENDLY_MATCHES', Text::_('COM_SPORTSMANAGEMENT_FRIENDLY_MATCHES')),
            ],
            'mastertemplates' => array_merge(
                [HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECT_TEMPLATES'))],
                $service->getMasterTemplates()
            ),
            'agegroup' => array_merge(
                [HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_AGEGROUP'))],
                $this->search_agegroup
            ),
            'yesno' => [
                HTMLHelper::_('select.option', 0, Text::_('JNO')),
                HTMLHelper::_('select.option', 1, Text::_('JYES')),
            ],
        ];

        $this->season_ids = (array) ComponentHelper::getParams('com_sportsmanagement')->get('current_season', []);

        try {
            $this->filterForm = $this->model->getFilterForm();
            // The query and the visible search controls must use the same
            // resolved model state, regardless of Joomla form-data defaults.
            if ($this->filterForm instanceof \Joomla\CMS\Form\Form) {
                foreach (['search', 'state', 'sports_type', 'search_agegroup',
                    'search_nation', 'search_associations_leagues', 'search_league',
                    'userfields', 'season', 'copytoseason', 'project_type',
                    'show_notassign'] as $filter) {
                    $value = $this->state->get('filter.' . $filter, '');
                    // Empty-value placeholders must match the actual HTML
                    // option, otherwise a native select can pick its first ID.
                    if (in_array($filter, ['sports_type', 'search_agegroup', 'userfields', 'season', 'copytoseason', 'show_notassign'], true)
                        && ($value === 0 || $value === '0')) {
                        $value = '';
                    }
                    $this->filterForm->setValue($filter, 'filter', $value);
                }
            }
            $this->activeFilters = $this->model->getActiveFilters() ?: [];
        } catch (\Throwable $e) {
            $this->filterForm = null;
            $this->activeFilters = [];
            Log::add(__METHOD__ . ' filter loading failed (' . get_class($e) . ').', Log::WARNING, 'com_sportsmanagement');
            $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'warning');
        }

        $this->addToolbar();
        parent::display($tpl);
    }

    /**
     * Register project list actions and permission-dependent toolbar entries.
     * @return void
     */
    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_TITLE'), 'projects');
        ToolbarHelper::publish('projects.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('projects.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::apply('projects.saveshort');
        ToolbarHelper::addNew('project.add');
        ToolbarHelper::editList('project.edit');
        ToolbarHelper::archiveList(
            'projects.setleaguechampion',
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_PROJECT_LEAGUECHAMPION')
        );
        ToolbarHelper::custom('projects.copy', 'copy', 'copy', Text::_('JTOOLBAR_DUPLICATE'), false);
        ToolbarHelper::checkin('projects.checkin');
        ToolbarHelper::trash('projects.trash');

        // Permanent deletion is distinct from moving a project to the trash.
        if (is_object($this->user) && (int) ($this->user->id ?? 0) > 0
            && $this->user->authorise('core.delete', 'com_sportsmanagement')) {
            self::administratorApplication()->getDocument()->getToolbar('toolbar')
                ->delete('projects.delete', 'JTOOLBAR_DELETE')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        if ($this->user && $this->user->authorise('core.admin', 'com_sportsmanagement')) {
            ToolbarHelper::preferences('com_sportsmanagement');
        }
    }
}
