<?php
/**
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage match
 * @file       editlineup_substitutions.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$formatName = static function ($first, $nick, $last): string {
    $name = trim((string) $first . ' ' . (string) $last);
    return $name !== '' ? $name : (string) $nick;
};

?>
<script type="text/javascript">

</script>
<!-- SUBSTITUTIONS START -->
<div id="io">
    <!-- Don't remove this "<div id"ajaxresponse"></div> as it is neede for ajax changings -->
    <div id="ajaxresponse">&nbsp;</div>
    <fieldset class="adminform">
        <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUSUBST_SUBST'); ?></legend>
        <table class='adminlist' id="table-substitutions">
            <thead>
            <tr>
                <th>
					<?php
					echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/out.png', Text::_('Out'));
					echo '&nbsp;' . Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUSUBST_OUT');
					?>
                </th>
                <th>
					<?php
					echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUSUBST_IN') . '&nbsp;';
					echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/in.png', Text::_('In'));
					?>
                </th>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUSUBST_POS'); ?></th>
                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_ELUSUBST_TIME'); ?></th>
                <th>&nbsp;</th>
            </tr>
            </thead>
            <tbody>
			<?php
			$k = 0;
			if ($this->substitutions)
			{
				for ($i = 0; $i < count($this->substitutions); $i++)
				{
					$substitution = $this->substitutions[$i];
					?>
                    <tr id="sub-<?php echo (int) $substitution->id; ?>" class="<?php echo "row$k"; ?>">
                        <td>
							<?php
							if ($substitution->came_in == 2)
							{
								echo $escape($formatName($substitution->firstname, $substitution->nickname, $substitution->lastname));
							}
							else
							{
								echo $escape($formatName($substitution->out_firstname, $substitution->out_nickname, $substitution->out_lastname));
							}
							?>
                        </td>
                        <td>
							<?php
							if ($substitution->came_in == 1)
							{
								echo $escape($formatName($substitution->firstname, $substitution->nickname, $substitution->lastname));
							}
							?>
                        </td>
                        <td>
							<?php echo $escape(Text::_((string) ($substitution->in_position ?? ''))); ?>
                        </td>
                        <td>
							<?php
							$time = (!is_null($substitution->in_out_time) && $substitution->in_out_time > 0) ? $substitution->in_out_time : '--';
							echo $escape($time);
							?>
                        </td>
                        <td>
                            <input id="deletesubst-<?php echo (int) $substitution->id; ?>" type="button"
                                   class="inputbox button-delete-subst"
                                   onClick="deletesubst(<?php echo (int) $substitution->id; ?>)"
                                   value="<?php echo $escape(Text::_('JTOOLBAR_REMOVE')); ?>"/>
                        </td>
                    </tr>
					<?php
					$k = (1 - $k);
				}
			}
			?>
            <tr id="row-new">
                <td><?php echo HTMLHelper::_('select.genericlist', $this->playersoptionsout, 'out', 'class="inputbox player-out"'); ?></td>
                <td><?php echo HTMLHelper::_('select.genericlist', $this->playersoptionsin, 'in', 'class="inputbox player-in"'); ?></td>
                <td><?php echo $this->lists['projectpositions']; ?></td>
                <td><input type="text" size="3" id="in_out_time" name="in_out_time" class="inputbox"/></td>
                <td>
                    <input id="save-new-subst" type="button" class="inputbox button-save-subst"
                           value="<?php echo $escape(Text::_('JTOOLBAR_APPLY')); ?>"/>
                </td>
            </tr>
            </tbody>
        </table>
    </fieldset>
</div>
<!-- SUBSTITUTIONS END -->
