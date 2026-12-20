<?php
/**
 * Native Joomla 5/6 match editor scoredetails partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

if (!isset($renderFields, $escape)) {
    require __DIR__ . '/edit_context.php';
}
?>            <fieldset class="options-form">
                <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_SD'); ?></legend>
                <?php if (($this->match->hometeam ?? '') !== '' || ($this->match->awayteam ?? '') !== '') : ?>
                    <p class="text-muted">
                        <?php echo $escape($this->match->hometeam ?? ''); ?>
                        &nbsp;&ndash;&nbsp;
                        <?php echo $escape($this->match->awayteam ?? ''); ?>
                    </p>
                <?php endif; ?>
                <?php $renderFields($this->form->getFieldset('scoredetails')); ?>
            </fieldset>