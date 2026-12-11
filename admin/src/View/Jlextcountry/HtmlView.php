<?php
/**
 * Native Joomla 5/6 administrator edit view for a country.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Jlextcountry;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextcountryModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator edit view for a country. */
final class HtmlView extends BaseHtmlView
{
    public $form;
    public $item;
    public $state;

    public function display($tpl = null)
    {
        $app = SportsManagementAdministratorApplicationResolver::resolve();
        $app->getInput()->set('hidemainmenu', true);

        $model = $this->getModel();
        if (!$model instanceof JlextcountryModel) {
            throw new \RuntimeException('Country view requires JlextcountryModel.', 500);
        }
        $this->form = $model->getForm();
        $this->item = $model->getItem();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        if (!$this->form) {
            throw new \RuntimeException('Country form could not be loaded.', 500);
        }

        $isNew = empty($this->item->id);
        ToolbarHelper::title(
            Text::_($isNew ? 'JTOOLBAR_NEW' : 'JTOOLBAR_EDIT') . ': ' . Text::_('COM_SPORTSMANAGEMENT_ADMIN_COUNTRIES_TITLE'),
            'flag'
        );
        ToolbarHelper::apply('jlextcountry.apply');
        ToolbarHelper::save('jlextcountry.save');
        ToolbarHelper::save2new('jlextcountry.save2new');
        ToolbarHelper::save2copy('jlextcountry.save2copy');
        ToolbarHelper::cancel('jlextcountry.cancel', $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE');

        parent::display($tpl);
    }
}
