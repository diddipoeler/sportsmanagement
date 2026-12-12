<?php
/**
 * Native ranking table headings; included with renderer context.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\Language\Text;
?>
            <thead>
            <tr>
                <th class="text-end"><?php echo $heading(Text::_('COM_SPORTSMANAGEMENT_RANKING_POSITION'), 'rank'); ?></th>
                <?php if ($showLastRank) : ?>
                    <th class="text-center" title="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_PREVIOUS_RANK')); ?>">±</th>
                    <th class="text-end"><?php echo Text::_('COM_SPORTSMANAGEMENT_RANKING_PREVIOUS_RANK'); ?></th>
                <?php endif; ?>
                <?php if ($showLogo) : ?>
                    <th class="text-center" aria-label="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_RANKING_TEAM')); ?>">&nbsp;</th>
                <?php endif; ?>
                <th><?php echo $heading(Text::_('COM_SPORTSMANAGEMENT_RANKING_TEAM'), 'name'); ?></th>
                <?php foreach (($rankingContext['columns'] ?? $this->columns) as $column) : ?>
                    <th class="text-end" title="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_' . $column['code'])); ?>">
                        <?php echo $heading((string) $column['label'], (string) $column['sort']); ?>
                    </th>
                <?php endforeach; ?>
            </tr>
            </thead>
