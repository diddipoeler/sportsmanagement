<?php

/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage globalviews
 * @file       default_jsm_notes.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;

?>

<?php
if (ComponentHelper::getParams('com_sportsmanagement')->get('show_jsm_notes_front', 0) == 1 && $this->notes)
{
	$notes = implode("<br>", $this->notes);
?>
	<!--Note box blau -->
	<div class="color-box">
		<div class="shadow">
			<div class="fs-4 float-start me-2 text-info"><?php echo IconHelper::icon('info', Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NOTE')); ?></div>
			<div class="note-box">
				<p>
					<strong>
						<!-- <?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NOTE'); ?> -->
						<?php echo $notes; ?>
					</strong>
				</p>
			</div>
		</div>
	</div>
	<!--Note box blau -->

<?php
}
