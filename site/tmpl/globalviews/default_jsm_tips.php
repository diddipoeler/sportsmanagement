<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage globalviews
 * @file       default_jsm_tips.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;

$boxicon = 'fas fa-quote-right fa-2x fa-pull-left';
?>

<?php
if (!empty($this->tips))
{
$tips = implode("<br>",$this->tips);  
?>
<!--Tip Box grün -->
<div class="color-box">
<div class="shadow">
<div class="<?php echo $boxicon;?>" title="<?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_TIP'); ?>"><i></i></div>
<div class="tip-box">
<p><strong><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_TIP'); ?></strong>
<?php echo $tips; ?>
</p>
</div>
</div>
</div>
<!--Tip Box grün -->

<?php  
}
