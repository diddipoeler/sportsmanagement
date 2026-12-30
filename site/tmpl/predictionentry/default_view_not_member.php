<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
?>
<div class="alert alert-info">
    <p><?php echo Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_01'); ?></p>
    <p><?php echo Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_02'); ?></p>
    <p><?php echo Text::sprintf(
        'COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_03',
        htmlspecialchars((string) ($this->config['ownername'] ?? ''), ENT_QUOTES, 'UTF-8'),
        '<b>' . htmlspecialchars($this->websiteName, ENT_QUOTES, 'UTF-8') . '</b>'
    ); ?></p>
</div>

<?php if ($this->isNotApprovedMember) : ?>
    <div class="alert alert-warning">
        <p><?php echo Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_04'); ?></p>
        <p><?php echo Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_05'); ?></p>
    </div>
<?php else : ?>
    <p><?php echo Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_06'); ?></p>
    <form method="post" action="<?php echo Route::_('index.php?option=com_sportsmanagement'); ?>">
        <button type="submit" class="btn btn-primary" name="task" value="predictionentry.register">
            <?php echo IconHelper::label('person', Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_NOT_MEMBER_INFO_07')); ?>
        </button>
        <input type="hidden" name="option" value="com_sportsmanagement">
        <input type="hidden" name="view" value="predictionentry">
        <input type="hidden" name="prediction_id" value="<?php echo (int) $this->predictionGameID; ?>">
        <input type="hidden" name="pj" value="<?php echo (int) $this->projectID; ?>">
        <input type="hidden" name="r" value="<?php echo (int) $this->roundID; ?>">
        <input type="hidden" name="pggroup" value="<?php echo (int) $this->predictionGroupID; ?>">
        <input type="hidden" name="cfg_which_database" value="<?php echo (int) $this->databaseSelector; ?>">
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
<?php endif; ?>
