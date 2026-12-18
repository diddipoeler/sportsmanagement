<?php
/**
 * Native Joomla 5/6 results section header.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RoundPaginationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$selectedRound = RoundPaginationHelper::findRound($this->rounds, $this->roundid);
$title = $this->roundid > 0
    ? Text::_('COM_SPORTSMANAGEMENT_RESULTS_ROUND_RESULTS')
    : Text::_('COM_SPORTSMANAGEMENT_RESULTS_PLAN');
if ($this->roundid > 0 && isset($this->division->name)) {
    $title = Text::sprintf(
        'COM_SPORTSMANAGEMENT_RESULTS_ROUND_RESULTS2',
        (string) $this->division->name
    );
}
$projectReference = $this->project->slug ?? (int) ($this->project->id ?? 0);
$divisionId = (int) ($this->division->id ?? $this->input->getInt('division', 0));
$mode = $this->input->getInt('mode', 0);
$order = $this->input->getInt('order', 0);
?>
<div class="<?php echo $this->escape($this->divclassrow); ?>" id="sectionheader">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="contentheading">
            <?php echo RoundPaginationHelper::heading($title, $this->roundid, $selectedRound, $this->config); ?>
            <?php if ($selectedRound !== null && $this->showediticon) : ?>
                <?php
                $editLink = SiteRouteHelper::view('results', [
                    'cfg_which_database' => $this->cfg_which_database,
                    's' => $this->season_id,
                    'p' => $projectReference,
                    'r' => $selectedRound->id ?? $selectedRound->slug ?? $this->roundid,
                    'division' => $divisionId,
                    'mode' => $mode,
                    'order' => $order,
                    'layout' => (string) ($this->config['result_style_edit'] ?? 'form'),
                    'Itemid' => $this->input->getInt('Itemid', 0),
                ]);
                $editTitle = Text::_('COM_SPORTSMANAGEMENT_RESULTS_ENTER_EDIT_RESULTS');
                echo ' ' . HTMLHelper::link(
                    $editLink,
                    HTMLHelper::image(
                        'media/com_sportsmanagement/jl_images/edit.png',
                        $editTitle,
                        ['title' => $editTitle, 'width' => 20, 'height' => 20]
                    ),
                    ['title' => $editTitle]
                );
                ?>
            <?php endif; ?>
        </div>

        <?php if (!empty($this->config['show_matchday_dropdown']) && $this->roundsoption) : ?>
            <label for="select-round" class="visually-hidden">
                <?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHDAY_NAME'); ?>
            </label>
            <?php
            echo RoundPaginationHelper::selectNavigation(
                $this->project,
                $this->cfg_which_database,
                $this->season_id,
                '',
                $this->roundsoption,
                $this->roundid,
                true
            );
            ?>
        <?php endif; ?>
    </div>
</div>
