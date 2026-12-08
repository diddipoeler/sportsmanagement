<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Jsonfeed;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;

/** Preserve historical HTML-format feed URLs without a surrounding page template. */
final class HtmlView extends RawView
{
    /** Serve the authorized native JSON feed with private response headers and no HTML wrapper. */
    public function display($tpl = null)
    {
        $app = SportsManagementSiteApplicationResolver::resolve();
        // Reuse the native authorized feed implementation. Capture output before
        // terminating the HTML document so Joomla cannot append page markup.
        ob_start();
        try {
            parent::display($tpl);
            $body = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'private, no-store', true);
        $app->sendHeaders();
        echo $body;
        $app->close();
    }
}
