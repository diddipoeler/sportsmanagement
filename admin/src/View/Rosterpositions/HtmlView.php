<?php
/**
 * Native Joomla 5/6 administrator list view for roster positions.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\View\Rosterpositions;
\defined('_JEXEC') or die;
use Joomla\CMS\Language\Text; use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView; use Joomla\CMS\Toolbar\ToolbarHelper;
final class HtmlView extends BaseHtmlView
{
    public $items=[]; public $pagination; public $state; public $filterForm; public $activeFilters=[];
    public function display($tpl=null)
    {
        $model = $this->getModel();
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\RosterpositionsModel) {
            throw new \RuntimeException('Rosterpositions view requires RosterpositionsModel.', 500);
        }

        $this->items=$model->getItems()?:[]; $this->pagination=$model->getPagination(); $this->state=$model->getState(); $this->filterForm=$model->getFilterForm(); $this->activeFilters=$model->getActiveFilters()?:[];
        if ($errors=$model->getErrors()) throw new \RuntimeException(implode("\n",$errors),500);
        ToolbarHelper::title(Text::_('COM_SPORTSMANAGEMENT_ADMIN_ROSTERPOSITIONS_TITLE'),'grid'); ToolbarHelper::custom('rosterpositions.addhome','new','new',Text::_('COM_SPORTSMAMAGEMENT_ADMIN_ROSTERPOSITIONS_HOME'),false); ToolbarHelper::custom('rosterpositions.addaway','new','new',Text::_('COM_SPORTSMAMAGEMENT_ADMIN_ROSTERPOSITIONS_AWAY'),false); ToolbarHelper::editList('rosterposition.edit'); ToolbarHelper::publish('rosterpositions.publish','JTOOLBAR_PUBLISH',true); ToolbarHelper::unpublish('rosterpositions.unpublish','JTOOLBAR_UNPUBLISH',true); ToolbarHelper::checkin('rosterpositions.checkin'); ToolbarHelper::trash('rosterpositions.trash'); parent::display($tpl);
    }
}
