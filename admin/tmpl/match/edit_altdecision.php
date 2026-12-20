<?php
/**
 * Native Joomla 5/6 match editor altdecision partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

if (!isset($renderFields)) {
    require __DIR__ . '/edit_context.php';
}
?>            <fieldset class="options-form">
                <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_AD'); ?></legend>
                <?php $renderFields($this->form->getFieldset('matchalternativ')); ?>
            </fieldset>