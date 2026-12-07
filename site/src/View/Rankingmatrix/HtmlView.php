<?php
namespace Diddipoeler\Component\SportsManagement\Site\View\Rankingmatrix;
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** Native read-only combined standings and cross-table. */
final class HtmlView extends \Diddipoeler\Component\SportsManagement\Site\View\Resultsrankingmatrix\HtmlView
{
    protected function prepareView(): void
    {
        parent::prepareView();
        $this->getDocument()->setTitle(Text::_('COM_SPORTSMANAGEMENT_XML_RANKING_MATRIX_LAYOUT_TITLE') . ($this->project ? ': ' . (string) $this->project->name : ''));
    }
}
