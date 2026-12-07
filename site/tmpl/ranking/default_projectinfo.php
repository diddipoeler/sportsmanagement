<?php
/**
 * Native ranking projectinfo partial.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
?>
    <?php if (!empty($this->config['show_projectinfo']) && trim((string) ($this->project->projectinfo ?? '')) !== '') : ?>
        <section class="ranking-projectinfo card card-body my-3">
            <?php echo HTMLHelper::_('content.prepare', (string) $this->project->projectinfo); ?>
        </section>
    <?php endif; ?>
