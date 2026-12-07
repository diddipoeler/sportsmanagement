<?php
/**
 * Native ranking pagnav partial.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$roundMap = [];
foreach ($this->rounds as $index => $round) {
    $roundMap[(int) ($round->id ?? 0)] = $index;
}
$currentRoundIndex = $roundMap[$this->round] ?? null;
?>
    <?php if (!empty($this->config['show_pagnav']) && is_int($currentRoundIndex)) : ?>
        <nav class="d-flex justify-content-between my-3" aria-label="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_RANKING')); ?>">
            <span>
                <?php if ($currentRoundIndex > 0) : ?>
                    <?php
                    $previousRound = $this->rounds[$currentRoundIndex - 1];
                    $previousUri = clone $this->uri;
                    $previousUri->setVar('r', (int) $previousRound->id);
                    $previousUri->setVar('to', (int) $previousRound->id);
                    echo HTMLHelper::link($previousUri->toString(), '&larr; ' . Text::_('COM_SPORTSMANAGEMENT_GLOBAL_PREV'), ['class' => 'btn btn-outline-secondary']);
                    ?>
                <?php endif; ?>
            </span>
            <span>
                <?php if ($currentRoundIndex < count($this->rounds) - 1) : ?>
                    <?php
                    $nextRound = $this->rounds[$currentRoundIndex + 1];
                    $nextUri = clone $this->uri;
                    $nextUri->setVar('r', (int) $nextRound->id);
                    $nextUri->setVar('to', (int) $nextRound->id);
                    echo HTMLHelper::link($nextUri->toString(), Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NEXT') . ' &rarr;', ['class' => 'btn btn-outline-secondary']);
                    ?>
                <?php endif; ?>
            </span>
        </nav>
    <?php endif; ?>
