<?php
/**
 * Native administrator project referee overview.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Projectreferees;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CountryOptionsHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\ProjectrefereesModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public $pagination;
    public $user;
    public $item;
    public int $count_i = 0;
    public string $dragable_group = '';
    public bool $saveOrder = false;
    public ?object $project = null;
    public int $project_id = 0;
    public array $lists = [];
    public array $countryPresentation = [];
    public string $request_url = '';
    public string $sortColumn = 'p.lastname';
    public string $sortDirection = 'ASC';
    public string $view = 'projectreferees';
    public string $table_data_class = 'table table-striped';

    /** Prepare the project-scoped referee list and permission-aware toolbar. */
    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $model = $this->getModel();
        if (!$model instanceof ProjectrefereesModel) {
            throw new \RuntimeException('Projectreferees model unavailable.', 500);
        }
        $state = $model->getState();
        $this->project_id = $model->project_id;
        $this->project = $model->getProject($this->project_id) ?: null;
        if (!$this->project) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
        }
        $this->user = $app->getIdentity();
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->sortColumn = (string) $state->get('list.ordering', 'p.lastname');
        $this->sortDirection = strtoupper((string) $state->get('list.direction', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $this->lists = [
            'search_mode' => '',
            'project_position_id' => array_merge(
                [HTMLHelper::_('select.option', 0, Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_REFEREE_FUNCTION'))],
                $model->getProjectPositions($this->project_id, 3)
            ),
        ];
        $this->countryPresentation = CountryOptionsHelper::getListPresentation($model->getSportsManagementDatabase());
        $this->request_url = Route::_('index.php?option=com_sportsmanagement&view=projectreferees&pid=' . $this->project_id, false);
        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useScript('multiselect');
        }
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_TITLE'), 'users');
        ToolbarHelper::back('JPREV', Route::_('index.php?option=com_sportsmanagement&view=project&layout=panel&id=' . $this->project_id, false));
        if ($this->user->authorise('core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::apply('projectreferees.saveshort', Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_APPLY'));
            ToolbarHelper::link(Route::_('index.php?' . http_build_query([
                'option' => 'com_sportsmanagement', 'view' => 'players', 'layout' => 'assignpersons',
                'tmpl' => 'component', 'pid' => $this->project_id, 'persontype' => 3,
                'season_id' => (int) ($this->project->season_id ?? 0), 'whichview' => 'projectreferees',
                'type' => 0,
            ]), false), Text::_('COM_SPORTSMANAGEMENT_ADMIN_PREF_ASSIGN'), 'upload');
        }
        if ($this->user->authorise('core.edit.state', 'com_sportsmanagement')) {
            ToolbarHelper::publish('projectreferees.publish', 'JTOOLBAR_PUBLISH', true);
            ToolbarHelper::unpublish('projectreferees.unpublish', 'JTOOLBAR_UNPUBLISH', true);
            ToolbarHelper::trash('projectreferees.trash');
        }
        parent::display($tpl);
    }
}
