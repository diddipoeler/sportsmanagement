<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_summary.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

?>
<!-- START of match summary -->
<div class="<?php echo $this->divclassrow; ?> table-responsive" id="matchreport-summary">
	<?php

	if (!empty($this->match->summary))
	{
		?>
        <table class="table ">
            <tr>
                <td class="contentheading">
					<?php
					echo '&nbsp;' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_SUMMARY');
					?>
                </td>
            </tr>
        </table>
        <table class="table ">
            <tr>
                <td>
					<?php
					// Content plugins must see the original comment directives before they are hidden.
					$summary = HTMLHelper::_('content.prepare', (string) $this->match->summary);
					$summary = preg_replace('#{jcomments\s+(off|lock)}#is', '', (string) $summary);

					echo $summary;

					?>
                </td>
            </tr>
        </table>
		<?php
	}

	?>
</div>
<!-- END of match summary -->

