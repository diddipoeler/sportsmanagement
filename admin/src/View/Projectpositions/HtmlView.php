<?php
/**
 * Native Joomla 5/6 project positions view.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Projectpositions;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectpositionsModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    public $project;
    public $pagination;
    public array $positiontool = [];
    public array $assigned = [];
    public array $available = [];
    public int $project_id = 0;
    public string $request_url = '';
    public string $sortColumn = 'po.name';
    public string $sortDirection = 'ASC';
    public string $table_data_class = 'table table-striped';

    /** Render the read-only overview or the complete assignment editor. */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $input = $app->getInput();
        $model = $this->getModel();
        if (!$model instanceof ProjectpositionsModel) {
            throw new \RuntimeException('Projectpositions model unavailable.', 500);
        }
        $this->project_id = $input->getInt('pid', 0);
        $data = $model->getAssignmentEditorData($this->project_id);
        if (!$data) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->project = $data['project'];
        $this->request_url = Route::_('index.php?option=com_sportsmanagement&view=projectpositions&pid=' . $this->project_id, false);
        $canEdit = $app->getIdentity()->authorise('core.edit', 'com_sportsmanagement');
        if (in_array($this->getLayout(), ['editlist', 'editlist_3', 'editlist_4'], true)) {
            if (!$canEdit) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            $this->setLayout('editlist');
            $this->assigned = $data['assigned'];
            $this->available = $data['available'];
            ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_EDIT_TITLE'));
        } else {
            $this->setLayout('default');
            $this->positiontool = $model->getItems() ?: [];
            $this->pagination = $model->getPagination();
            $state = $model->getState();
            $this->sortColumn = (string) $state->get('list.ordering', 'po.name');
            $this->sortDirection = (string) $state->get('list.direction', 'ASC');
            ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_TITLE'));
            ToolbarHelper::back('JPREV', Route::_('index.php?option=com_sportsmanagement&view=project&layout=panel&id=' . $this->project_id, false));
            if ($canEdit) {
                ToolbarHelper::link(Route::_('index.php?option=com_sportsmanagement&view=projectpositions&layout=editlist&pid=' . $this->project_id . '&tmpl=component', false), Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_BUTTON_UN_ASSIGN'), 'edit');
            }
        }
        parent::display($tpl);
    }
}
