<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage imagehandler
 * @file       uploaddraganddrop.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$task = $this->folder === 'projectteams' ? 'imagehandler.uploadprojectteams' : 'imagehandler.upload';
?>
<div class="container my-4">
    <form action="<?php echo $this->escape($this->request_url); ?>" enctype="multipart/form-data"
          id="adminForm" name="adminForm" method="post">
        <div class="mb-3">
            <label for="userfile" class="form-label">
                <?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_IMAGEHANDLER_SEL_IMG_UPLOAD'); ?>
            </label>
            <input name="userfile" id="userfile" type="file" class="form-control"
                   accept="image/gif,image/jpeg,image/png,image/webp" required>
        </div>

        <button type="submit" class="btn btn-primary">
            <?php echo Text::_('JLIB_HTML_BEHAVIOR_UPLOADER_CURRENT_TITLE'); ?>
        </button>

        <input type="hidden" name="option" value="<?php echo $this->escape($this->option); ?>"/>
        <input type="hidden" name="task" value="<?php echo $task; ?>"/>
        <input type="hidden" name="type" value="<?php echo $this->escape((string) ($this->type ?? '')); ?>"/>
        <input type="hidden" name="field" value="<?php echo $this->escape((string) ($this->field ?? '')); ?>"/>
        <input type="hidden" name="fieldid" value="<?php echo $this->escape((string) ($this->fieldid ?? '')); ?>"/>
        <input type="hidden" name="folder" value="<?php echo $this->escape($this->folder); ?>"/>
        <input type="hidden" name="pid" value="<?php echo (int) $this->pid; ?>"/>
        <input type="hidden" name="mid" value="<?php echo (int) $this->mid; ?>"/>
        <input type="hidden" name="imagelist" value="<?php echo (int) $this->imagelist; ?>"/>
        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
