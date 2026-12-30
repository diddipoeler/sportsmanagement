<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage rankingalltime
 * @file       default_rankingnav.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

?>

<form name="adminForm" id="adminForm" method="post"
      action="<?php echo $this->action; ?>">
    <table>
        <tr>
			<?php
			echo "<td>" . HTMLHelper::_('select.genericlist', $this->lists['type'], 'type', 'class="form-select" size="1"', 'value', 'text', $this->type) . "</td>";
			echo "<td>" . HTMLHelper::_('select.genericlist', $this->lists['frommatchday'], 'from', 'class="form-select" size="1"', 'value', 'text', $this->from) . "</td>";
			echo "<td>" . HTMLHelper::_('select.genericlist', $this->lists['tomatchday'], 'to', 'class="form-select" size="1"', 'value', 'text', $this->to) . "</td>";

			?>
            <td><button type="submit" class="btn btn-primary" name="reload View" value="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_FILTER')); ?>"><?php echo IconHelper::label('filter', Text::_('COM_SPORTSMANAGEMENT_RANKING_FILTER')); ?></button></td>
        </tr>
    </table>
	<?php echo HTMLHelper::_('form.token'); ?></form>
<br/>

