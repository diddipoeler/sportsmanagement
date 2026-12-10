<?php
/**
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage match
 * @file       editlineup_players_trikot_numbers.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

?>
<fieldset class="adminform">
    <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUP_TRIKOT_NUMBER'); ?></legend>
	<?php
	if ($this->positions)
	{
		foreach ($this->positions AS $position_id => $pos)
		{
			?>
            <fieldset class="adminform">
                <legend><?php echo Text::_($pos->text); ?></legend>
                <table class="table">
					<?PHP
					// Get players assigned to this position
					foreach (($this->starters[$position_id] ?? []) as $player)
					{
						// Echo ''.$player->firstname.'-'.$player->lastname.'-'.$player->jerseynumber.'-'.$player->trikot_number.'<br>';
						?>
                        <tr>

                            <td><?php echo $escape($player->firstname ?? ''); ?>
                            </td>

                            <td><?php echo $escape($player->lastname ?? ''); ?>
                            </td>

                            <td><?php echo $escape($player->jerseynumber ?? ''); ?>
                            </td>

                            <td><input type='text' name='trikot_number[<?php echo (int) $player->value; ?>]'
                                       value="<?php echo $escape($player->trikot_number ?? ''); ?>"/>
                            </td>
                            <td>
								<?PHP
								$append = ' style="background-color:#bbffff"';
								echo HTMLHelper::_(
									'select.genericlist',
									$this->lists['captain'],
									'captain[' . (int) $player->value . ']',
									'class="inputbox" size="1" ' . $append,
									'value', 'text', $player->captain
								);
								?>
                            </td>
                        </tr>
						<?PHP
					}

					?>
                </table>
            </fieldset>
			<?PHP
		}
	}

	?>
</fieldset>    
