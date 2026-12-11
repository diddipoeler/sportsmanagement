<?php
/**
 * Joomla 5/6 administrator edit view for an alternative club name.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package    SportsManagement
 * @subpackage com_sportsmanagement
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\View\Clubname;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\ClubnameModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for an alternative club name. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    public function display($tpl = null)
    {
        SportsManagementAdministratorApplicationResolver::resolve()->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof ClubnameModel) {
            throw new \RuntimeException('Clubname view requires ClubnameModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Club name form could not be loaded.', 500);
        }

        $isNew = empty($this->item->id);
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_CLUBNAME_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_CLUBNAME_EDIT'),
            'clubname'
        );
        ToolbarHelper::apply('clubname.apply');
        ToolbarHelper::save('clubname.save');
        ToolbarHelper::save2new('clubname.save2new');
        ToolbarHelper::save2copy('clubname.save2copy');
        ToolbarHelper::cancel('clubname.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }
}
