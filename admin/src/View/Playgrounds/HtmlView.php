<?php
/**
 * Native Joomla 5/6 administrator list view for playgrounds.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Playgrounds;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\PlaygroundsModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

final class HtmlView extends BaseHtmlView
{
    public $items = [];
    public $pagination;
    public $state;
    public $filterForm;
    public $activeFilters = [];

    /**
     * Render the native administrator playgrounds view.
     * @param mixed $tpl Optional template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof PlaygroundsModel) {
            throw new \RuntimeException('Playgrounds view requires PlaygroundsModel.', 500);
        }
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters() ?: [];
        if ($errors = $model->getErrors()) throw new \RuntimeException(implode("\n", $errors), 500);

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUNDS_TITLE'), 'location');
        ToolbarHelper::addNew('playground.add');
        ToolbarHelper::editList('playground.edit');
        ToolbarHelper::publish('playgrounds.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('playgrounds.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('playgrounds.checkin');
        ToolbarHelper::trash('playgrounds.trash');
        ToolbarHelper::custom('playground.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::archiveList('playground.export', Text::_('JTOOLBAR_EXPORT'));
        parent::display($tpl);
    }
}