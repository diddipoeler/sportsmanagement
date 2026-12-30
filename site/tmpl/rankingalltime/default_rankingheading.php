<?php
/**
 * Native all-time ranking table headings and context-preserving sort links.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$config = $this->tableconfig;
$columns = RankingPresentationHelper::columns($config);
$sortOrder = $this->input->getCmd('order', '');
$sortDirection = strtoupper($this->input->getCmd('dir', 'DESC'));
$heading = function (string $label, string $key = '', string $defaultDirection = 'DESC') use ($config, $sortOrder, $sortDirection): string {
    $escaped = $this->escape($label);
    if ($key === '' || empty($config['column_sorting'])) {
        return $escaped;
    }
    $uri = clone $this->uri;
    $uri->setVar('order', $key);
    $uri->setVar('dir', $sortOrder === $key ? ($sortDirection === 'ASC' ? 'DESC' : 'ASC') : $defaultDirection);
    $arrow = $sortOrder === $key ? '<span aria-hidden="true" class="ms-1">' . ($sortDirection === 'ASC' ? '↑' : '↓') . '</span>' : '';
    return HTMLHelper::link($uri->toString(), $escaped, ['class' => 'jl_rankingheader']) . $arrow;
};
$sortKeys = [
    'PLAYED' => 'played', 'WINS' => 'won', 'TIES' => 'draw', 'LOSSES' => 'loss',
    'WOT' => 'wot', 'WSO' => 'wso', 'LOT' => 'lot', 'LSO' => 'lso', 'WINPCT' => 'winpct',
    'LEGS_DIFF' => 'legsdiff', 'BALLS_DIFF' => 'ballsdiff', 'LEGS_RATIO' => 'legsratio',
    'SCOREFOR' => 'goalsfor', 'SCOREAGAINST' => 'goalsagainst', 'RESULTS' => 'goalsp',
    'DIFF' => 'diff', 'POINTS' => 'points', 'NEGPOINTS' => 'negpoints', 'OLDNEGPOINTS' => 'negpoints',
    'POINTS_RATIO' => 'pointsratio', 'BONUS' => 'bonus', 'START' => 'start', 'QUOT' => 'quot',
];
?>
<thead>
    <tr>
        <th scope="col" class="rankheader text-end"><?= IconHelper::icon('ranking') . ' ' . $heading(Text::_('COM_SPORTSMANAGEMENT_RANKING_POSITION'), 'rank', 'ASC') ?></th>
        <?php if (!empty($config['last_ranking'])) : ?>
            <th scope="col" class="rankheader"></th>
            <th scope="col" class="rankheader"></th>
        <?php endif; ?>
        <?php if (($config['show_logo_small_table'] ?? 'no_logo') !== 'no_logo') : ?>
            <th scope="col" class="rankheader"></th>
        <?php endif; ?>
        <th scope="col" class="teamheader"><?= IconHelper::icon('team') . ' ' . $heading(Text::_('COM_SPORTSMANAGEMENT_RANKING_TEAM'), 'name', 'ASC') ?></th>
        <?php foreach ($columns as $column) : ?>
            <th scope="col" class="headers text-end text-nowrap" title="<?= $this->escape(Text::_('COM_SPORTSMANAGEMENT_' . $column['code'])) ?>">
                <?= $heading($column['label'], $sortKeys[$column['code']] ?? '') ?>
            </th>
        <?php endforeach; ?>
    </tr>
</thead>
