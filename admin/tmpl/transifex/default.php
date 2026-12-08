<?php
/**
 * SportsManagement Transifex administrator template.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage transifex
 * @file       default.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;

$templatesToLoad = array('footer', 'listheader');
sportsmanagementHelper::addTemplatePaths($templatesToLoad, $this);
?>
<form action="<?php echo htmlspecialchars((string) ($this->request_url ?? ''), ENT_QUOTES, 'UTF-8'); ?>" method="post" id="adminForm" name="adminForm">
    <?php echo $this->loadTemplate('data'); ?>
    <input type="hidden" name="task" value=""/>
    <input type="hidden" name="boxchecked" value="0"/>
    <input type="hidden" name="filter_order" value="<?php echo htmlspecialchars((string) ($this->sortColumn ?? ''), ENT_QUOTES, 'UTF-8'); ?>"/>
    <input type="hidden" name="filter_order_Dir" value="<?php echo htmlspecialchars((string) ($this->sortDirection ?? ''), ENT_QUOTES, 'UTF-8'); ?>"/>
    <?php echo HTMLHelper::_('form.token') . "\n"; ?>
</form>

<?php echo $this->loadTemplate('footer'); ?>
