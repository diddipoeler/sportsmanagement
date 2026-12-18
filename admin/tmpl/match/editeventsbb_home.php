<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage match
 * @file       editeventsbb_home.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$roster = array_values($this->homeRoster ?? []);
?>
<fieldset class="adminform">
    <legend>
		<?php
		echo $escape($this->teams->team1 ?? '');
		?>
    </legend>
    <table class='adminlist'>
        <thead>
        <tr>
            <th style="text-align: left; width: 10px;"></th>
            <th style="text-align:left;"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_EEBB_PERSON'); ?></th>
			<?php
			foreach ($this->events as $ev)
			{
				?>
                <th style="text-align: center;">
					<?php
					if (!empty($ev->icon) && is_file(JPATH_SITE . DIRECTORY_SEPARATOR . $ev->icon))
					{
						$imageTitle   = Text::sprintf('%1$s', Text::_($ev->text));
						$iconFileName = $ev->icon;
						echo HTMLHelper::_('image', $iconFileName, $imageTitle, ['title' => $imageTitle]);
					}
					else
					{
						echo $escape(Text::_($ev->text));
					}
					?>
                </th>
				<?php
			}
			?>
        </tr>
        </thead>
        <tbody>
		<?php
		$model = $this->getModel();
		$tehp  = 0;

		for ($i = 0, $n = count($roster); $i < $n; $i++)
		{
			$row = $roster[$i];

			if ($row->value == 0)
			{
				continue;
			}
			?>
            <tr id="row_h<?php echo $i; ?>">
                <td style="text-align: left;">
                    <input type="hidden" name="player_id_h_<?php echo $i; ?>" value="<?php echo (int) $row->value; ?>"/>
                    <input type="hidden" name="team_id_h_<?php echo $i; ?>"
                           value="<?php echo (int) $row->projectteam_id; ?>"/>
                    <input type="checkbox" id="cb_h<?php echo $i; ?>" name="cid_h<?php echo $i; ?>" value="cb_h"
                           onclick="Joomla.isChecked(this.checked);"/>
                </td>
                <td style="text-align: left;">
					<?php echo $escape('(' . Text::_($row->positionname) . ') - ' . SportsManagementHelper::formatName(null, $row->firstname, $row->nickname, $row->lastname, 14)) ?>
                </td>
				<?php
				// Total events home player
				$tehp = 0;

				foreach ($this->events as $ev)
				{
					$tehp++;
					$cell = isset($this->basketballEventIndex)
                        ? ($this->basketballEventIndex[(int) $row->projectteam_id][(int) $row->value][(int) $ev->value][0] ?? (object) [])
                        : ($model->getPlayerEventsbb((int) $row->value, (int) $ev->value, (int) $this->item->id)[0] ?? (object) []);
					?>
                    <td style="text-align: center;">
                        <input type="hidden" name="event_type_id_h_<?php echo $i . '_' . $tehp; ?>"
                               value="<?php echo (int) $ev->value; ?>"/>

                        <input type="hidden" name="event_id_h_<?php echo $i . '_' . $tehp; ?>"
                               value="<?php echo (int) ($cell->id ?? 0); ?>"/>

                        <input type="text" size="1" class="inputbox" name="event_sum_h_<?php echo $i . '_' . $tehp; ?>"
                               value="<?php echo $escape($cell->event_sum ?? ''); ?>"
                               title="<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_EE_VALUE_SUM') ?>"
                               onchange="document.getElementById('cb_h<?php echo $i; ?>').checked=true"/>

                        <input type="text" size="2" class="inputbox" name="event_time_h_<?php echo $i . '_' . $tehp; ?>"
                               value="<?php echo $escape($cell->event_time ?? ''); ?>"
                               title="<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_EE_TIME') ?>"
                               onchange="document.getElementById('cb_h<?php echo $i; ?>').checked=true"/>

                        <input type="text" size="2" class="inputbox" name="notice_h_<?php echo $i . '_' . $tehp; ?>"
                               value="<?php echo $escape($cell->notice ?? ''); ?>"
                               title="<?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_EE_MATCH_NOTICE') ?>"
                               onchange="document.getElementById('cb_h<?php echo $i; ?>').checked=true"/>
                        &nbsp;&nbsp;
                    </td>

					<?php
				}
				?>
            </tr>
			<?php
		}
		?>
        <input type="hidden" name="total_h_players" value="<?php echo $i; ?>"/>
        <input type="hidden" name="tehp" value="<?php echo $tehp; ?>"/>
        </tbody>
    </table>
</fieldset>
