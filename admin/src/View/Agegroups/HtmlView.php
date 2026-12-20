<?php
/**
 * Native Joomla 5/6 administrator list view for age groups.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package     SportsManagement
 * @subpackage  com_sportsmanagement
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Agegroups;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\AgegroupsModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * Native Joomla 5/6 age-groups list view.
 */
final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public $pagination;
    public $state;
    public $filterForm;
    public $activeFilters = [];

    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof AgegroupsModel) {
            throw new \RuntimeException('Agegroups model could not be loaded.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        $this->addToolbar();
        parent::display($tpl);
    }

    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_AGEGROUPS_TITLE'), 'users');
        $user = $this->getCurrentUser();

        if ($user->authorise('core.create', 'com_sportsmanagement')) {
            ToolbarHelper::addNew('agegroup.add');
            ToolbarHelper::custom('agegroups.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        }

        if ($user->authorise('core.edit', 'com_sportsmanagement')) {
            ToolbarHelper::editList('agegroup.edit');
            ToolbarHelper::apply('agegroups.saveshort');
        }
        ToolbarHelper::archiveList('agegroup.export', Text::_('JTOOLBAR_EXPORT'));
    }
}
