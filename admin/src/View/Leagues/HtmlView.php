<?php
/**
 * Native Joomla 5/6 administrator list view for leagues.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Leagues;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\CountryOptionsHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\LeaguesModel;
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
    public $inlineOptions = [];
    /** Escaped country names and flags indexed by ISO alpha-3 code. */
    public array $countryPresentation = [];

    /**
     * Load league records, filter state and inline selection options.
     * Configure administrator toolbar actions and render the native list layout.
     * @param string|null $tpl Optional layout template.
     * @return void
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();
        if (!$model instanceof LeaguesModel) {
            throw new \RuntimeException('Leagues view requires LeaguesModel.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters() ?: [];
        $this->inlineOptions = $model->getInlineOptions();
        $this->countryPresentation = CountryOptionsHelper::getListPresentation($model->getSportsManagementDatabase());

        if ($errors = $model->getErrors()) {
            throw new \RuntimeException(implode("\n", $errors), 500);
        }

        Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
        Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
        $this->getDocument()->getWebAssetManager()
            ->usePreset('choicesjs')
            ->useScript('webcomponent.field-fancy-select');

        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_LEAGUES_TITLE'), 'list');
        ToolbarHelper::apply('leagues.saveshort');
        ToolbarHelper::addNew('league.add');
        ToolbarHelper::editList('league.edit');
        ToolbarHelper::publish('leagues.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('leagues.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('leagues.checkin');
        ToolbarHelper::trash('leagues.trash');
        ToolbarHelper::custom('league.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::archiveList('league.export', Text::_('JTOOLBAR_EXPORT'));

        parent::display($tpl);
    }
}