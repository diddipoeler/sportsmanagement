<?php
/**
 * Native Joomla 5/6 match editor matchrelation partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

if (!isset($relationSelect, $oldMatchId, $newMatchId)) {
    require __DIR__ . '/edit_context.php';
}
?>            <fieldset class="options-form">
                <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_MREL_DETAILS'); ?></legend>

                <div class="control-group mb-3">
                    <div class="control-label">
                        <label for="jsm-old-match"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_MREL_OLD_ID'); ?></label>
                    </div>
                    <div class="controls" id="jsm-old-match">
                        <?php $relationSelect('old_match_id', $this->oldMatchOptions, $oldMatchId, 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_OLD_MATCH'); ?>
                        <?php if ($oldMatchId > 0) : ?>
                            <a class="btn btn-sm btn-outline-secondary mt-2" href="<?php echo Route::_('index.php?option=com_sportsmanagement&view=match&layout=edit&tmpl=component&id=' . $oldMatchId); ?>">
                                <?php echo Text::_('JEDIT'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="control-group mb-3">
                    <div class="control-label">
                        <label for="jsm-new-match"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_MREL_NEW_ID'); ?></label>
                    </div>
                    <div class="controls" id="jsm-new-match">
                        <?php $relationSelect('new_match_id', $this->newMatchOptions, $newMatchId, 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_NEW_MATCH'); ?>
                        <?php if ($newMatchId > 0) : ?>
                            <a class="btn btn-sm btn-outline-secondary mt-2" href="<?php echo Route::_('index.php?option=com_sportsmanagement&view=match&layout=edit&tmpl=component&id=' . $newMatchId); ?>">
                                <?php echo Text::_('JEDIT'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </fieldset>