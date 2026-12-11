<?php
/**
 * Native Joomla 5/6 administrator list view for federations.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Jlextfederations;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator list view for federations. */
final class HtmlView extends BaseHtmlView
{
    public $items = [];
    public $pagination;
    public $state;

    /** @var array<int,object> Available country dropdown options. */
    public $countryOptions = [];

    /**
     * Render the federation administrator list with available country choices.
     *
     * @param string|null $tpl Optional Joomla layout override.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\JlextfederationsModel) {
            throw new \RuntimeException('Jlextfederations view requires JlextfederationsModel.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->countryOptions = $model->getCountryOptions() ?: [];

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_FEDERATIONS_TITLE'), 'flag');
        ToolbarHelper::addNew('jlextfederation.add');
        ToolbarHelper::editList('jlextfederation.edit');
        ToolbarHelper::custom('jlextfederation.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::custom('jlextfederation.export', 'download', 'download', Text::_('JTOOLBAR_EXPORT'), false);
        ToolbarHelper::publish('jlextfederations.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('jlextfederations.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('jlextfederations.checkin');
        ToolbarHelper::trash('jlextfederations.trash');

        parent::display($tpl);
    }
}
