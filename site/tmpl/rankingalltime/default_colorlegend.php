<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage rankingalltime
 * @file       default_colorlegend.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
?>
<!-- colors legend START -->
<?php
if (!isset($this->tableconfig['show_colors_legend']))
{
	$this->tableconfig['show_colors_legend'] = 1;
}


if ($this->tableconfig['show_colors_legend'])
{
	?>
    <br/>
    <div class="<?php echo $this->divclassrow; ?> table-responsive" id="colorlegend">
        <table class="table">
            <tr>
				<?php
				SportsManagementHelper::showColorsLegend($this->colors);
				?>
            </tr>
        </table>
    </div>
	<?php
}
?>
<!-- colors legend END -->
