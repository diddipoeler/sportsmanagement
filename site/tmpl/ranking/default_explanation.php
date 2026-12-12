<?php
/**
 * Native ranking explanation partial.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
?>
    <?php if (!empty(($rankingContext['config'] ?? $this->config)['show_explanation']) && ($rankingContext['columns'] ?? $this->columns) !== []) : ?>
        <section class="ranking-explanation my-3" aria-labelledby="ranking-explanation-title">
            <h3 class="h6" id="ranking-explanation-title"><?php echo Text::_('COM_SPORTSMANAGEMENT_RANKING_EXPLANATION'); ?></h3>
            <dl class="row mb-0">
                <?php foreach (($rankingContext['columns'] ?? $this->columns) as $column) : ?>
                    <dt class="col-sm-2"><?php echo $this->escape((string) $column['label']); ?></dt>
                    <dd class="col-sm-10"><?php
                        $key = 'COM_SPORTSMANAGEMENT_' . $column['code'];
                        $description = Text::_($key);
                        echo $this->escape($description === $key ? (string) $column['label'] : $description);
                        ?></dd>
                <?php endforeach; ?>
            </dl>
        </section>
    <?php endif; ?>
