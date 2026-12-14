<?php
/**
 * Native Joomla 5/6 administrator list view for countries.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Jlextcountries;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextcountriesModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator list view for countries. */
final class HtmlView extends BaseHtmlView
{
    public $items = [];
    public $pagination;
    public $state;
    public bool $canDelete = false;

    /** Render the country overview with its permission-aware administrator toolbar. */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof JlextcountriesModel) {
            throw new \RuntimeException('Country overview requires JlextcountriesModel.', 500);
        }
        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_COUNTRIES_TITLE'), 'flag');
        ToolbarHelper::addNew('jlextcountry.add');
        ToolbarHelper::editList('jlextcountry.edit');
        ToolbarHelper::custom('jlextcountry.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::custom(
            'jlextcountries.importplz',
            'upload',
            'upload',
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_COUNTRY_IMPORT_PLZ'),
            true
        );
        ToolbarHelper::custom('jlextcountry.export', 'download', 'download', Text::_('JTOOLBAR_EXPORT'), false);
        ToolbarHelper::publish('jlextcountries.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('jlextcountries.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('jlextcountries.checkin');
        ToolbarHelper::trash('jlextcountries.trash');
        $identity = SportsManagementAdministratorApplicationResolver::resolve()->getIdentity();
        $this->canDelete = $identity && $identity->authorise('core.delete', 'com_sportsmanagement');
        if ($this->canDelete) {
            ToolbarHelper::deleteList('JGLOBAL_CONFIRM_DELETE', 'jlextcountries.delete', 'JTOOLBAR_DELETE');
        }

        parent::display($tpl);
    }
}
