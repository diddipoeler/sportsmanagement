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

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

?>
<form
    action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=sportsmanagements'); ?>"
    method="post"
    name="adminForm"
    id="adminForm"
>
    <div class="table-responsive">
        <table class="table table-striped" id="sportsmanagementList">
            <thead>
                <?php require __DIR__ . '/default_head.php'; ?>
            </thead>
            <tbody>
                <?php require __DIR__ . '/default_body.php'; ?>
            </tbody>
        </table>
    </div>

    <?php if ($this->pagination) : ?>
        <?php echo $this->pagination->getListFooter(); ?>
    <?php endif; ?>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
