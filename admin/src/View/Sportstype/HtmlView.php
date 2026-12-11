<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Sportstype edit view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Sportstype;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\SportstypeModel;
use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for a sports type. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    public function display($tpl = null)
    {
        self::administratorApplication()->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof SportstypeModel) {
            throw new \RuntimeException('Sportstype view requires SportstypeModel.', 500);
        }

        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Sports type form could not be loaded.', 500);
        }

        $isNew = empty($this->item->id);
        ToolbarHelper::title(
            Text::_($isNew ? 'COM_SPORTSMANAGEMENT_ADMIN_SPORTSTYPE_NEW' : 'COM_SPORTSMANAGEMENT_ADMIN_SPORTSTYPE_EDIT'),
            'sportstype'
        );
        ToolbarHelper::apply('sportstype.apply');
        ToolbarHelper::save('sportstype.save');
        ToolbarHelper::save2new('sportstype.save2new');
        ToolbarHelper::save2copy('sportstype.save2copy');
        ToolbarHelper::cancel('sportstype.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }

    private static function administratorApplication(): AdministratorApplication
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }
}
