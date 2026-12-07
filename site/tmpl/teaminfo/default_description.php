<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage teaminfo
 * @file       deafult_description.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;

// Render team-specific information only with a valid team and project.
if (!is_object($this->team ?? null) || !is_object($this->project ?? null)) {
    return;
}

?>



<?php  
$this->notes = array();
$this->notes[] = Text::_('Beschreibung Projektteam');
echo $this->loadTemplate('jsm_notes');
?>       
    <div class="<?php echo htmlspecialchars((string) ($this->divclassrow ?? 'row'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> table-responsive" id="team_description">
		<?php
		$description = (string) ($this->team->projectteamnotes ?? '');
		$description = HTMLHelper::_('content.prepare', $description);
		echo $description;
		?>
    </div>
	
<?php  
$this->notes = array();
$this->notes[] = Text::_('Beschreibung Stammdaten Team');
echo $this->loadTemplate('jsm_notes');
?>       
    <div class="<?php echo htmlspecialchars((string) ($this->divclassrow ?? 'row'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> table-responsive" id="playground_description">
		<?php
		$description = (string) ($this->team->teamnotes ?? '');
		$description = HTMLHelper::_('content.prepare', $description);
		echo $description;
		?>
    </div>







<?php



?>
<br/>
