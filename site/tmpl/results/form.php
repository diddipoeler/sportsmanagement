<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/** Native Joomla 5/6 compact frontend results editor. */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\NamePresentationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

if (!$this->project) {
    return;
}

$layout = $this->getLayout();
$divisionId = (int) ($this->division->id ?? $this->input->getInt('division', 0));
$mode = $this->input->getInt('mode', 0);
$order = $this->input->getInt('order', 0);
$gameParts = max(0, (int) ($this->project->game_parts ?? 0));
$useLegs = !empty($this->project->use_legs);
$allowAddTime = !empty($this->project->allow_add_time);
$nameFormat = (int) ($this->config['team_name_format'] ?? $this->config['team_names'] ?? 2);
$showMatchNumber = !empty($this->config['show_edit_match_number']);
$showMatchDate = !empty($this->config['show_edit_match_date']);
$showMatchTime = !empty($this->config['show_edit_match_time']);
$cancelUrl = Route::_('index.php?option=com_sportsmanagement&view=results'
    . '&cfg_which_database=' . $this->cfg_which_database
    . '&s=' . $this->season_id
    . '&p=' . (int) $this->project->id
    . '&r=' . $this->roundid
    . ($divisionId > 0 ? '&division=' . $divisionId : ''));
?>
<div class="<?php echo $this->escape($this->divclasscontainer); ?>" id="results-editor">
    <?php echo $this->loadTemplate('projectheading'); ?>

    <div class="<?php echo $this->escape($this->divclassrow); ?>">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h2 class="h4 mb-0">
                <?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_ENTER_EDIT_RESULTS'); ?>
                <?php if ($this->roundcode !== '') : ?>
                    - <?php echo Text::sprintf('COM_SPORTSMANAGEMENT_RESULTS_GAMEDAY_NB', $this->roundcode); ?>
                <?php endif; ?>
            </h2>
            <a class="btn btn-outline-secondary" href="<?php echo $this->escape($cancelUrl); ?>">
                <?php echo Text::_('JCANCEL'); ?>
            </a>
        </div>

        <?php if ($this->matches === []) : ?>
            <div class="alert alert-info"><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_NO_MATCHES'); ?></div>
        <?php else : ?>
            <form
                action="<?php echo Route::_('index.php?option=com_sportsmanagement&task=results.saveshort'); ?>"
                method="post"
                id="results-edit-form"
            >
                <input type="hidden" name="option" value="com_sportsmanagement">
                <input type="hidden" name="task" value="results.saveshort">
                <input type="hidden" name="view" value="results">
                <input type="hidden" name="layout" value="<?php echo $this->escape($layout); ?>">
                <input type="hidden" name="cfg_which_database" value="<?php echo $this->cfg_which_database; ?>">
                <input type="hidden" name="s" value="<?php echo $this->season_id; ?>">
                <input type="hidden" name="p" value="<?php echo (int) $this->project->id; ?>">
                <input type="hidden" name="r" value="<?php echo $this->roundid; ?>">
                <input type="hidden" name="division" value="<?php echo $divisionId; ?>">
                <input type="hidden" name="mode" value="<?php echo $mode; ?>">
                <input type="hidden" name="order" value="<?php echo $order; ?>">

                <div class="table-responsive">
                    <table class="table table-striped align-middle" id="results-edit-table">
                        <thead>
                        <tr>
                            <th class="text-center" style="width:3rem">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="results-select-all"
                                    aria-label="<?php echo $this->escape(Text::_('JGLOBAL_CHECK_ALL')); ?>"
                                >
                            </th>
                            <?php if ($showMatchNumber) : ?>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_MATCH_NUMBER'); ?></th>
                            <?php endif; ?>
                            <?php if ($showMatchDate) : ?>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_DATE'); ?></th>
                            <?php endif; ?>
                            <?php if ($showMatchTime) : ?>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_TIME'); ?></th>
                            <?php endif; ?>
                            <th class="text-end"><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_HOME_TEAM'); ?></th>
                            <th class="text-center"><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_RESULT'); ?></th>
                            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_AWAY_TEAM'); ?></th>
                            <?php if ($gameParts > 0 || $useLegs) : ?>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_EDIT_MATRIX_ROUNDS_PART_RESULT'); ?></th>
                            <?php endif; ?>
                            <?php if ($allowAddTime) : ?>
                                <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_RESULT_TYPE'); ?></th>
                            <?php endif; ?>
                            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_ATTENDANCE'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php require __DIR__ . ($layout === 'form_dfcday' ? '/form_dfcday_row.php' : '/form_row.php'); ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                    <?php if ($this->pagination) : ?>
                        <div><?php echo $this->pagination->getPagesLinks(); ?></div>
                    <?php endif; ?>
                    <div class="d-flex gap-2 ms-auto">
                        <a class="btn btn-outline-secondary" href="<?php echo $this->escape($cancelUrl); ?>">
                            <?php echo Text::_('JCANCEL'); ?>
                        </a>
                        <button class="btn btn-primary" type="submit">
                            <?php echo Text::_('JSAVE'); ?>
                        </button>
                    </div>
                </div>

                <?php echo HTMLHelper::_('form.token'); ?>
            </form>
        <?php endif; ?>
    </div>

    <?php echo $this->loadTemplate('jsminfo'); ?>
</div>

<script>
(() => {
    const form = document.getElementById('results-edit-form');
    if (!form) return;

    const selectAll = document.getElementById('results-select-all');
    if (selectAll) {
        selectAll.addEventListener('change', () => {
            form.querySelectorAll('.result-row-selector:not(:disabled)').forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
        });
    }

    form.addEventListener('input', (event) => {
        const field = event.target.closest('.result-edit-field');
        if (!field) return;
        const row = field.closest('tr[data-match-id]');
        const selector = row ? row.querySelector('.result-row-selector:not(:disabled)') : null;
        if (selector) selector.checked = true;
    });

    form.addEventListener('change', (event) => {
        const field = event.target.closest('.result-edit-field');
        if (!field) return;
        const row = field.closest('tr[data-match-id]');
        const selector = row ? row.querySelector('.result-row-selector:not(:disabled)') : null;
        if (selector) selector.checked = true;
    });
})();
</script>
