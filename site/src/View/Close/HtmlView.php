<?php
/**
 * Native Joomla 5/6 frontend SportsManagement Close view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Close;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;
use Joomla\CMS\Document\HtmlDocument;

final class HtmlView extends SportsManagementHtmlView
{
    /**
     * Register the close-page browser action without rendering a layout.
     * Reload the parent frame when embedded; otherwise navigate back when
     * browser history is available. Non-HTML documents remain unchanged.
     * @param string|null $tpl Optional layout suffix, intentionally unused.
     * @return void
     */
    public function display($tpl = null)
    {
        $document = $this->getDocument();

        if ($document instanceof HtmlDocument) {
            $document->getWebAssetManager()->addInlineScript(<<<'JS'
if (window.parent && window.parent !== window) {
    window.parent.location.reload();
} else if (window.history.length > 1) {
    window.history.back();
}
JS);
        }
    }
}
