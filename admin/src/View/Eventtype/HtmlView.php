<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Eventtype edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Eventtype;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\EventtypeModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 event-type edit view. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    /**
     * Render the native administrator eventtype view.
     * @param mixed $tpl Optional template suffix.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof EventtypeModel) {
            throw new \RuntimeException('Eventtype view requires EventtypeModel.', 500);
        }
        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        $isNew = empty($this->item->id);
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_EVENTTYPE_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_EVENTTYPE_EDIT'),
            'pencil-alt'
        );
        ToolbarHelper::apply('eventtype.apply');
        ToolbarHelper::save('eventtype.save');
        ToolbarHelper::save2new('eventtype.save2new');
        ToolbarHelper::save2copy('eventtype.save2copy');
        ToolbarHelper::cancel('eventtype.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }
}
