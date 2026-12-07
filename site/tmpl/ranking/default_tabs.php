<?php
/**
 * Native ranking tab renderer; included with selected table context.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
        <?php if (count($tables) > 1) : ?>
            <?php echo HTMLHelper::_('bootstrap.startTabSet', 'ranking-tabs', ['active' => $tables[0]['id']]); ?>
            <?php foreach ($tables as $table) : ?>
                <?php echo HTMLHelper::_('bootstrap.addTab', 'ranking-tabs', $table['id'], $table['title']); ?>
                <?php
                $this->activeRanking = (array) $table['data'];
                $this->activeTableId = (string) $table['id'];
                $this->activeTableTitle = (string) $table['title'];
                echo $this->loadTemplate('table');
                ?>
                <?php echo HTMLHelper::_('bootstrap.endTab'); ?>
            <?php endforeach; ?>
            <?php echo HTMLHelper::_('bootstrap.endTabSet'); ?>
        <?php else : ?>
            <?php
            $table = $tables[0];
            $this->activeRanking = (array) $table['data'];
            $this->activeTableId = (string) $table['id'];
            $this->activeTableTitle = (string) $table['title'];
            echo $this->loadTemplate('table');
            ?>
        <?php endif; ?>
