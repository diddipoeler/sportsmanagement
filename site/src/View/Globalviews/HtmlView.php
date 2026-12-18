<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage globalviews
 * @file       HtmlView.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Globalviews;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\View\SportsManagementHtmlView;

/**
 * Shared native context for global sublayouts, not a standalone page.
 * Inherits Joomla's template paths and frontend request context.
 */
class HtmlView extends SportsManagementHtmlView
{
    /** Preserve the historical no-op initialisation hook for sublayout callers. */
    public function init(): void
    {
    }
}
