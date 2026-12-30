<?php
/**
 * Native Joomla 5/6 divisions list view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package     SportsManagement
 * @subpackage  com_sportsmanagement
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\View\Divisions;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\DivisionsModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Table\DivisionTable;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use RuntimeException;

/**
 * Native Joomla 5/6 divisions list view.
 */
final class HtmlView extends BaseHtmlView
{
    /**
     * Resolve the active Joomla backend application for the division view.
     * @return CMSApplicationInterface Valid administrator application.
     */
    private static function administratorApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    public $items = [];
    public $pagination;
    public $state;
    public $project;
    public $projectws;
    public $table;
    public array $lists = [];
    public int $projectId = 0;
    public int $project_id = 0;
    public int $close = 0;

    /**
     * Load the selected project's divisions, pagination and layout context.
     * @param string|null $tpl Optional template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof DivisionsModel) {
            throw new RuntimeException('Divisions view requires DivisionsModel.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->projectId = $model->getProjectId();
        $this->project_id = $this->projectId;
        $this->project = $model->getProject();
        $this->projectws = $this->project;
        $this->table = new DivisionTable($model->getSportsManagementDatabase());
        $this->lists = [];

        $app = self::administratorApplication();
        $this->close = $app->getInput()->getInt('close', 0);

        if (in_array($this->getLayout(), ['massadd', 'massadd_3', 'massadd_4'], true)) {
            $this->setLayout('massadd');
        }

        $this->addToolbar();
        parent::display($tpl);
    }

    /**
     * Register division management actions, including authorised deletion.
     * @return void
     */
    private function addToolbar(): void
    {
        $title = Text::_('COM_SPORTSMANAGEMENT_ADMIN_DIVS_TITLE');

        if ($this->project && !empty($this->project->name)) {
            $title .= ': ' . $this->project->name;
        }

        ToolbarHelper::title($title, 'tree');

        if ($this->projectId > 0) {
            ToolbarHelper::back(
                'JPREV',
                'index.php?option=com_sportsmanagement&view=project&layout=panel&id=' . $this->projectId
            );
        }

        $app = self::administratorApplication();
        $user = $app->getIdentity();

        if (($user->username ?? '') === 'admin') {
            ToolbarHelper::publish('divisions.divisiontoproject', 'Division to Projekt', true);
        }

        ToolbarHelper::publish('divisions.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('divisions.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('divisions.checkin');
        ToolbarHelper::apply('divisions.saveshort');
        ToolbarHelper::divider();

        $params = ComponentHelper::getParams('com_sportsmanagement');
        $popupUrl = 'index.php?option=com_sportsmanagement'
            . '&view=divisions'
            . '&tmpl=component'
            . '&layout=massadd'
            . '&type=0'
            . '&issueview='
            . '&issuelayout='
            . '&pid=' . $this->projectId;

        $toolbar = $app->getDocument()->getToolbar('toolbar');
        $toolbar->popupButton('massadd', Text::_('COM_SPORTSMANAGEMENT_ADMIN_DIVISIONS_MASSADD_BUTTON'))
            ->url($popupUrl)
            ->icon('new')
            ->iframeWidth((int) $params->get('modal_popup_width', 0))
            ->iframeHeight((int) $params->get('modal_popup_height', 0));

        ToolbarHelper::addNew('division.add');
        ToolbarHelper::editList('division.edit');

        if ($this->projectId > 0 && $this->getLayout() !== 'massadd'
            && $user !== null && $user->authorise('core.edit', 'com_sportsmanagement')) {
            $toolbar->confirmButton('unassign', 'COM_SPORTSMANAGEMENT_DIVISION_UNASSIGN')
                ->task('divisions.unassign')
                ->icon('icon-unlink')
                ->message('COM_SPORTSMANAGEMENT_DIVISION_UNASSIGN_CONFIRM')
                ->listCheck(true);
        }

        // Divisions support direct deletion, not a separate trash state.
        if ($this->projectId > 0 && $this->getLayout() !== 'massadd'
            && $user !== null && $user->authorise('core.delete', 'com_sportsmanagement')) {
            $toolbar->delete('divisions.delete', 'JTOOLBAR_DELETE')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }
    }
}
