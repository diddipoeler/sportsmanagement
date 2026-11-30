<?php
/**
 * Native Joomla 5/6 administrator database-tools form layout.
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
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=databasetools'); ?>" method="post" id="adminForm" name="adminForm">
    <?php echo $this->loadTemplate('data'); ?>
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=databasetools'); ?>" method="post" id="jsmEngineMigrationForm" class="card mt-4">
    <div class="card-body">
        <h2 class="h4"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_TITLE'); ?></h2>
        <div class="alert alert-warning" role="alert">
            <?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_BACKUP'); ?>
        </div>
        <div class="mb-3">
            <label for="jsm_engine_confirmation" class="form-label">
                <?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_INPUT'); ?>
            </label>
            <input type="text" name="jsm_engine_confirmation" id="jsm_engine_confirmation"
                   class="form-control" required pattern="INNODB" maxlength="6"
                   autocomplete="off" spellcheck="false">
        </div>
        <input type="hidden" name="task" value="databasetool.migrateengines">
        <?php echo HTMLHelper::_('form.token'); ?>
        <button type="submit" class="btn btn-danger">
            <?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_DBTOOLS_MIGRATE_BUTTON'); ?>
        </button>
    </div>
</form>
