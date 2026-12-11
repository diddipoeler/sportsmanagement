<?php
/**
 * Native Joomla 5/6 administrator list view for sport types.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Sportstypes;
\defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
final class HtmlView extends BaseHtmlView
{
    public $items = []; public $pagination; public $state; public $filterForm; public $activeFilters = [];
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\SportstypesModel) {
            throw new \RuntimeException('Sportstypes view requires SportstypesModel.', 500);
        }

        $this->items = $model->getItems() ?: []; $this->pagination = $model->getPagination(); $this->state = $model->getState(); $this->filterForm = $model->getFilterForm(); $this->activeFilters = $model->getActiveFilters() ?: [];
        if ($errors = $model->getErrors()) { throw new \RuntimeException(implode("\n", $errors), 500); }
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_SPORTSTYPES_TITLE'), 'list'); ToolbarHelper::addNew('sportstype.add'); ToolbarHelper::editList('sportstype.edit'); ToolbarHelper::publish('sportstypes.publish', 'JTOOLBAR_PUBLISH', true); ToolbarHelper::unpublish('sportstypes.unpublish', 'JTOOLBAR_UNPUBLISH', true); ToolbarHelper::checkin('sportstypes.checkin'); ToolbarHelper::trash('sportstypes.trash'); ToolbarHelper::custom('sportstype.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false); ToolbarHelper::archiveList('sportstype.export', Text::_('JTOOLBAR_EXPORT'));
        parent::display($tpl);
    }
}
