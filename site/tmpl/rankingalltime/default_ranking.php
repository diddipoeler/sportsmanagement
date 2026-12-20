<?php
/**
 * Native all-time ranking project links and responsive standings.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\Language\Text;
?>
<?php if ($this->projectnames !== []) : ?>
    <details class="mb-3" id="projectnames">
        <summary class="text-primary" style="cursor:pointer;"><?= $this->escape(Text::_('COM_SPORTSMANAGEMENT_ALLPROJECTS_PAGE_TITLE')) ?></summary>
        <ul class="list-unstyled mt-2">
            <?php foreach ($this->projectnames as $value) : ?>
                <?php
                $link = SiteRouteHelper::view('ranking', [
                    'cfg_which_database' => $this->databaseSelector,
                    's' => (int) ($value->season_id ?? 0),
                    'p' => (string) ($value->project_slug ?? $value->id ?? ''),
                    'type' => 0, 'r' => 0, 'from' => 0, 'to' => 0, 'division' => 0,
                ]);
                ?>
                <li class="mb-1"><a href="<?= $this->escape($link) ?>"><?= $this->escape(Text::_((string) $value->name)) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </details>
<?php endif; ?>
<?php foreach ($this->currentRanking as $division => $cu_rk) : ?>
    <?php if ($cu_rk === []) { continue; } ?>
    <?php
    $this->division = (int) $division;
    $this->current = $cu_rk;
    ?>
    <?php if ($division) : ?>
        <h3 class="h5"><?= $this->escape((string) ($this->divisions[$division]->name ?? '')) ?></h3>
    <?php endif; ?>
    <div class="table-responsive mb-3">
        <table class="<?= $this->escape(trim((string) ($this->tableconfig['table_class'] ?? 'table table-striped')) ?: 'table table-striped') ?>" id="rankingalltime-<?= (int) $division ?>">
            <?= $this->loadTemplate('rankingheading') ?>
            <tbody><?= $this->loadTemplate('rankingrows') ?></tbody>
        </table>
    </div>
<?php endforeach; ?>
<?= $this->loadTemplate('colorlegend') ?>
