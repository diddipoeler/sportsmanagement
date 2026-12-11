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
use Joomla\CMS\Language\Text;


?>
<form action="<?php echo htmlspecialchars((string) ($this->request_url ?? ''), ENT_QUOTES, 'UTF-8'); ?>" method="post" id="adminForm" name="adminForm">
    <?php if ($this->canSynchronise) : ?>
        <button type="submit" name="synchronise" value="1" class="btn btn-primary mb-3"><?php echo Text::_('JTOOLBAR_REFRESH'); ?></button>
    <?php endif; ?>
    <?php echo $this->loadTemplate('data'); ?>
    <input type="hidden" name="task" value=""/>
    <input type="hidden" name="boxchecked" value="0"/>
    <input type="hidden" name="filter_order" value="<?php echo htmlspecialchars((string) ($this->sortColumn ?? ''), ENT_QUOTES, 'UTF-8'); ?>"/>
    <input type="hidden" name="filter_order_Dir" value="<?php echo htmlspecialchars((string) ($this->sortDirection ?? ''), ENT_QUOTES, 'UTF-8'); ?>"/>
    <?php echo HTMLHelper::_('form.token') . "\n"; ?>
</form>

<?php require JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/tmpl/footer/default_footer.php'; ?>
