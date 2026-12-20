<?php
/**
 * Native Joomla 5/6 match editor extended partial.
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
                <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_TABS_EXTENDED'); ?></legend>
                <?php if ($this->extended) : ?>
                    <?php $hasExtended = false; ?>
                    <?php foreach ($this->extended->getFieldsets() as $fieldset) : ?>
                        <?php $fields = $this->extended->getFieldset($fieldset->name); ?>
                        <?php if (!$fields) { continue; } ?>
                        <?php $hasExtended = true; ?>
                        <h3 class="h6 mt-3"><?php echo Text::_((string) $fieldset->name); ?></h3>
                        <?php $renderFields($fields); ?>
                    <?php endforeach; ?>
                    <?php if (!$hasExtended) : ?>
                        <p class="text-muted"><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NO_PARAMS'); ?></p>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="text-muted"><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NO_PARAMS'); ?></p>
                <?php endif; ?>
            </fieldset>