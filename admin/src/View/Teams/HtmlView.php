<?php
/**
 * Native Joomla 5/6 administrator list view for teams.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Teams;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CountryOptionsHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamsModel;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    public $items = [];
    /** Escaped country names and flags indexed by ISO alpha-3 code. */
    public array $countryPresentation = [];
    public $pagination;
    public $state;
    public $filterForm;
    public $activeFilters = [];
    public $inlineOptions = [];
    public $clubId = 0;
    public int $seasonId = 0;

    /**
     * Render the teams administration list with its filters and pagination.
     *
     * @param mixed $tpl tpl value.
     * @return mixed
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof TeamsModel) {
            throw new \RuntimeException('Teams view requires TeamsModel.', 500);
        }

        $layout = preg_replace('/_[34]$/', '', (string) $this->getLayout());
        $this->setLayout($layout);
        $this->seasonId = (int) $model->getState('season.id');
        if ($layout === 'assignteams') {
            $app = SportsManagementAdministratorApplicationResolver::resolve();
            if (!$app->getIdentity()->authorise('core.edit', 'com_sportsmanagement')) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            if ($this->seasonId <= 0) {
                throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
            }
        }
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters() ?: [];
        $this->inlineOptions = $model->getInlineOptions();
        $this->countryPresentation = CountryOptionsHelper::getListPresentation($model->getSportsManagementDatabase());
        $this->clubId = (int) $this->state->get('filter.club_id');

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if ($layout === 'assignteams') {
            ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_SEASONS_ASSIGN_TEAM'), 'users');
            ToolbarHelper::custom('seasons.applyteams', 'apply', 'apply', 'JAPPLY', true);
            ToolbarHelper::back('JPREV', 'index.php?option=com_sportsmanagement&view=seasons');
            parent::display($tpl);
            return;
        }

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMS_TITLE'), 'users');
        ToolbarHelper::apply('teams.saveshort');
        ToolbarHelper::addNew('team.add');
        ToolbarHelper::editList('team.edit');
        ToolbarHelper::custom('teams.copysave', 'copy', 'copy', Text::_('JTOOLBAR_DUPLICATE'), true);
        ToolbarHelper::publish('teams.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('teams.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('teams.checkin');
        ToolbarHelper::trash('teams.trash');
        ToolbarHelper::custom('team.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::archiveList('team.export', Text::_('JTOOLBAR_EXPORT'));

        if ($this->clubId > 0) {
            ToolbarHelper::back('JPREV', 'index.php?option=com_sportsmanagement&view=clubs');
        }

        parent::display($tpl);
    }
}
