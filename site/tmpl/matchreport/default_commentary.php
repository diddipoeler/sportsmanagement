<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_commentary.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;

?>
    <!-- START of match commentary -->
<?php

if (!empty($this->matchcommentary))
{
	?>
    <table class="table table-responsive">
        <tr>
            <td class="contentheading">
				<?php
				echo '&nbsp;' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_COMMENTARY');
				?>
            </td>
        </tr>
    </table>

    <table class="table table-responsive">
		<?php
		$farbe = '';
		foreach ($this->matchcommentary as $commentary)
		{
			echo $farbe = ($farbe == '<tr class="weiss">') ? '<tr class="grau">' : '<tr class="weiss">';
			?>


            <td class="list">
                <dl>
					<?php echo htmlspecialchars((string) ($commentary->event_time ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                </dl>
            </td>
            <td class="list">
                <dl>
					<?php
					echo HTMLHelper::image(Uri::root() . 'media/com_sportsmanagement/jl_images/discuss_active.gif', Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_COMMENTARY'), ['title' => Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_COMMENTARY')]);
					?>
                </dl>
            </td>
            <td class="list">
                <dl>
					<?php echo $commentary->notes; ?>
                </dl>
            </td>
            </tr>
			<?php
		}
		?>
    </table>
	<?PHP
}

