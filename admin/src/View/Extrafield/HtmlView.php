<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Extrafield edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Extrafield;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 extra-field edit view. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\ExtrafieldModel) {
            throw new \RuntimeException('Extrafield view requires ExtrafieldModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        $isNew = empty($this->item->id);
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_EXTRAFIELD_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_EXTRAFIELD_EDIT'),
            'pencil-alt'
        );
        ToolbarHelper::apply('extrafield.apply');
        ToolbarHelper::save('extrafield.save');
        ToolbarHelper::save2new('extrafield.save2new');
        ToolbarHelper::save2copy('extrafield.save2copy');
        ToolbarHelper::cancel('extrafield.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }
}
