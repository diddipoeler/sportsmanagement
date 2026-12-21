<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Shared Joomla 5/6 layout for extended output without tabs.
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\LayoutPanelHelper;

$rawColumns = $this->config['extended_cols'] ?? 12;
$columns = is_numeric($rawColumns) ? max(1, min(12, (int) $rawColumns)) : 12;
$panels = LayoutPanelHelper::panels($this->output ?? []);
?>
<div class="<?= LayoutPanelHelper::escape($this->divclassrow ?? null, 'row') ?>" id="no_tabs">
    <div class="col-<?= $columns ?>">
        <?php foreach ($panels as $panel) : ?>
            <?= $this->loadTemplate($panel['template']) ?>
        <?php endforeach; ?>
    </div>
</div>
