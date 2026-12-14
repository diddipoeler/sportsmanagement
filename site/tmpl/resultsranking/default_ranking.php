<?php
/**
 * Native Joomla 5/6 combined league ranking table.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;

// Native combined models provide the same data used by the standalone table.
if (isset($this->rankingPresentation)) {
    $rankingContext = $this->rankingPresentation;
    $rankingContext['columns'] = RankingPresentationHelper::columns($rankingContext['config']);
    $rankingContext['activeTableId'] = 'combined-ranking';
    $rankingContext['sortOrder'] = $this->input->getCmd('order', '');
    $rankingContext['sortDirection'] = strtoupper($this->input->getCmd('dir', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
    $tables = [];
    $variants = [
        1 => ['activeRanking', 'current', 'COM_SPORTSMANAGEMENT_XML_RANKING_LAYOUT_TITLE'],
        2 => ['homeRank', 'home', 'COM_SPORTSMANAGEMENT_RANKING_HOME_RANKING'],
        3 => ['awayRank', 'away', 'COM_SPORTSMANAGEMENT_RANKING_AWAY_RANKING'],
        4 => ['firstRank', 'first', 'COM_SPORTSMANAGEMENT_RANKING_FIRST_HALF'],
        5 => ['secondRank', 'second', 'COM_SPORTSMANAGEMENT_RANKING_SECOND_HALF'],
    ];
    $configured = false;
    foreach ($variants as $number => $variant) {
        $configured = $configured || !empty($rankingContext['config']['show_table_' . $number]);
    }
    foreach ($variants as $number => [$property, $suffix, $label]) {
        $groups = $rankingContext[$property] ?? [];
        $showFinalTable = $number === 1 && ($rankingContext['hasRounds'] ?? true) === false;
        if ($groups === [] || (!$showFinalTable && empty($rankingContext['config']['show_table_' . $number]) && !(!$configured && $number === 1))) {
            continue;
        }
        if (!empty($rankingContext['config']['column_sorting']) && $rankingContext['sortOrder'] !== '') {
            foreach ($groups as $divisionId => $ranking) {
                $groups[$divisionId] = RankingPresentationHelper::sort(
                    (array) $ranking, $rankingContext['sortOrder'], $rankingContext['sortDirection'], $rankingContext['teams']
                );
            }
        }
        $tables[] = ['id' => 'combined-ranking-' . $suffix,
            'title' => Text::_((string) ($rankingContext['config']['table_text_' . $number] ?? $label)),
            'data' => $groups];
    }
    if ($tables !== []) {
        $useTabs = count($tables) > 1;
        if ($useTabs) {
            echo HTMLHelper::_('bootstrap.startTabSet', 'combined-ranking-tabs', ['active' => $tables[0]['id']]);
        }
        foreach ($tables as $variantTable) {
            if ($useTabs) {
                echo HTMLHelper::_('bootstrap.addTab', 'combined-ranking-tabs', $variantTable['id'], $variantTable['title']);
            }
            $rankingContext['activeRanking'] = $variantTable['data'];
            $rankingContext['activeTableId'] = $variantTable['id'];
            require dirname(__DIR__) . '/ranking/default_table.php';
            if ($useTabs) {
                echo HTMLHelper::_('bootstrap.endTab');
            }
        }
        if ($useTabs) {
            echo HTMLHelper::_('bootstrap.endTabSet');
        }
        if (!empty($rankingContext['config']['show_colorlegend'])) {
            require dirname(__DIR__) . '/ranking/default_legend.php';
        }
        require dirname(__DIR__) . '/ranking/default_explanation.php';
        return;
    }
}


$escapeRanking = static fn (string $value): string =>
    htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php if ($this->standings === []) : ?>
    <p class="text-muted"><?= $escapeRanking(Text::_('JGLOBAL_NO_MATCHING_RESULTS')) ?></p>
<?php else : ?>
    <?php foreach ($this->standings as $group) : ?>
        <?php if ($group['division'] > 0) : ?>
            <h3 class="h5">
                <?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_RANKING_DIVISION')) ?>
                <?= (int) $group['division'] ?>
            </h3>
        <?php endif; ?>
        <div class="table-responsive mb-3">
            <table class="table table-striped table-sm ranking-exportable">
                <thead><tr>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_RANKING_POSITION')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_RANKING_TEAM')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_PLAYED')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_WINS')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_TIES')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_LOSSES')) ?></th>
                    <th scope="col"><?= $escapeRanking(Text::_('COM_SPORTSMANAGEMENT_POINTS')) ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($group['rows'] as $row) : ?>
                    <tr>
                        <td><?= (int) $row['rank'] ?></td>
                        <th scope="row"><?= $escapeRanking($row['name']) ?></th>
                        <td><?= $escapeRanking($row['played']) ?></td>
                        <td><?= $escapeRanking($row['wins']) ?></td>
                        <td><?= $escapeRanking($row['draws']) ?></td>
                        <td><?= $escapeRanking($row['losses']) ?></td>
                        <td><?= $escapeRanking($row['points']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
<?php endif; ?>
