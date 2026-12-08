<?php
/**
 * Compatibility partial for the native imagehandler; not a standalone Results editor.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if ($this instanceof \Diddipoeler\Component\SportsManagement\Site\View\Imagehandler\HtmlView) {
    echo $this->loadTemplate('imagelist');
}
