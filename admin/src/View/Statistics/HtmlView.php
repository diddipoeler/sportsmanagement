<?php
/**
 * Native Joomla 5/6 administrator list view for statistic definitions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Statistics;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\StatisticsModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

/** Native Joomla 5/6 administrator list view for statistic definitions. */
final class HtmlView extends BaseHtmlView
{
    public array $items = [];
    public $pagination;
    public $state;
    public $filterForm;
    public array $activeFilters = [];
    public array $lists = [];

    /**
     * Prepare and display the native statistics list view.
     * Ensures the MVC model is a StatisticsModel, loads its records, pagination and state, builds filter controls and toolbar actions, then renders the requested template.
     * @param string|null $tpl Optional Joomla layout template override.
     * @return void
     * @throws \RuntimeException If the statistics model cannot be loaded.
     */
    public function display($tpl = null)
    {
        $model = $this->getModel();

        if (!$model instanceof StatisticsModel) {
            throw new \RuntimeException('StatisticsModel could not be loaded.', 500);
        }

        $this->items = $model->getItems() ?: [];
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters() ?: [];

        if ($errors = $model->getErrors()) {
            Log::add(__METHOD__ . ': model reported ' . count((array) $errors) . ' errors.', Log::ERROR, 'com_sportsmanagement');
            throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
        }

        // Preserve the public list entry for existing administrator overrides.
        if ($this->filterForm) {
            $this->lists['sportstypes'] = $this->filterForm->getInput('sports_type', 'filter');
        }
        $this->addToolbar();

        parent::display($tpl);
    }

    /**
     * Register administrator toolbar actions for statistics management.
     * Adds the translated title and the create, edit, publishing, check-in, trash, import and export tasks via Joomla ToolbarHelper.
     * @return void
     */
    private function addToolbar(): void
    {
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_STATISTICS_TITLE'), 'chart');
        ToolbarHelper::addNew('statistic.add');
        ToolbarHelper::editList('statistic.edit');
        ToolbarHelper::publish('statistics.publish', 'JTOOLBAR_PUBLISH', true);
        ToolbarHelper::unpublish('statistics.unpublish', 'JTOOLBAR_UNPUBLISH', true);
        ToolbarHelper::checkin('statistics.checkin');
        ToolbarHelper::trash('statistics.trash');
        ToolbarHelper::custom('statistic.import', 'upload', 'upload', Text::_('JTOOLBAR_UPLOAD'), false);
        ToolbarHelper::archiveList('statistic.export', Text::_('JTOOLBAR_EXPORT'));
    }
}
