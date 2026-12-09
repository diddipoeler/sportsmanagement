<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_youtube.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * https://www.html-seminar.de/responsive-webdesign-externe-videos-einbinden.htm
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportExtendedService;

$url = MatchReportExtendedService::videoUrl($this->youtube ?? null);
if ($url === '') {
    return;
}
?>
<h4><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_YOUTUBE'); ?></h4>
<div id="videobereich">
    <iframe class="videoextern" width="640" height="360"
        src="<?php echo htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
        title="<?php echo htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_YOUTUBE'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"
        loading="lazy" allowfullscreen></iframe>
</div>
