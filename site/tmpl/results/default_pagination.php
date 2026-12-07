<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <?php echo Text::_('JGLOBAL_DISPLAY_NUM'); ?>&#160;
                <?php echo $this->pagination ? $this->pagination->getLimitBox() : ''; ?>
            </div>
            <?php if ($this->pagination) : ?>
                <div><?php echo $this->pagination->getPagesCounter(); ?></div>
                <div><?php echo $this->pagination->getResultsCounter(); ?></div>
            <?php endif; ?>
        </div>

        <?php if ($this->pagination) : ?>
            <div class="mb-3"><?php echo $this->pagination->getPagesLinks(); ?></div>
        <?php endif; ?>

