<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Rankingmatrix;
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Document\HtmlDocument;

/** Native read-only combined standings and cross-table. */
final class HtmlView extends \Diddipoeler\Component\SportsManagement\Site\View\Resultsrankingmatrix\HtmlView
{
    /** Prepare the inherited ranking and matrix data and set the combined project page title. */
    protected function prepareView(): void
    {
        parent::prepareView();
        $document = $this->getDocument();
        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->useStyle('fontawesome');
        }
        if ($this->project && $document instanceof HtmlDocument
            && (!empty($this->config['show_button_download_pdf'])
                || !empty($this->config['show_button_download_excel'])
                || !empty($this->config['show_button_download_mediawiki']))) {
            $wa = $document->getWebAssetManager();
            $assetName = 'com_sportsmanagement.ranking.export';
            if (!$wa->assetExists('script', $assetName)) {
                $wa->registerScript(
                    $assetName,
                    'components/com_sportsmanagement/assets/js/ranking-export.js',
                    ['version' => 'auto'],
                    ['defer' => true]
                );
            }
            $wa->useScript($assetName);
        }
        $this->getDocument()->setTitle(Text::_('COM_SPORTSMANAGEMENT_XML_RANKING_MATRIX_LAYOUT_TITLE') . ($this->project ? ': ' . (string) $this->project->name : ''));
    }
}
