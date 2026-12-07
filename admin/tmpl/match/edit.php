<?php
/**
 * Native Joomla 5/6 administrator layout for editing a match.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

HTMLHelper::_('behavior.formvalidator');
HTMLHelper::_('behavior.keepalive');

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$matchId = (int) ($this->item->id ?? $this->match->id ?? 0);
$oldMatchId = (int) ($this->item->old_match_id ?? $this->match->old_match_id ?? 0);
$newMatchId = (int) ($this->item->new_match_id ?? $this->match->new_match_id ?? 0);
$action = 'index.php?option=com_sportsmanagement&view=match&layout=edit&id=' . $matchId;

if ($this->tmpl === 'component') {
    $action .= '&tmpl=component';
}

$renderFields = static function (array $fields): void {
    foreach ($fields as $field) {
        if (strtolower((string) $field->type) === 'hidden') {
            echo $field->input;
            continue;
        }
        ?>
        <div class="control-group mb-3">
            <div class="control-label"><?php echo $field->label; ?></div>
            <div class="controls"><?php echo $field->input; ?></div>
        </div>
        <?php
    }
};

$relationSelect = static function (string $name, array $options, int $selected, string $placeholder) use ($escape): void {
    ?>
    <select class="form-select" name="jform[<?php echo $escape($name); ?>]">
        <option value="0"><?php echo Text::_($placeholder); ?></option>
        <?php foreach ($options as $option) : ?>
            <option value="<?php echo (int) ($option->value ?? 0); ?>"<?php echo (int) ($option->value ?? 0) === $selected ? ' selected' : ''; ?>>
                <?php echo $escape($option->text ?? ''); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
};

$modalTask = $this->tmpl === 'component' ? 'match.cancelmodal' : 'match.cancel';
?>
<form
    action="<?php echo Route::_($action); ?>"
    method="post"
    name="adminForm"
    id="match-form"
    class="form-validate"
    data-match-edit-form
>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="h4 mb-0">
            <?php echo Text::sprintf(
                'COM_SPORTSMANAGEMENT_ADMIN_MATCH_F_TITLE',
                $escape($this->match->hometeam ?? ''),
                $escape($this->match->awayteam ?? '')
            ); ?>
        </h2>
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-success" data-match-submit-task="match.apply">
                <?php echo Text::_('JAPPLY'); ?>
            </button>
            <button type="button" class="btn btn-primary" data-match-submit-task="match.save">
                <?php echo Text::_('JSAVE'); ?>
            </button>
            <button type="button" class="btn btn-secondary" data-match-submit-task="<?php echo $escape($modalTask); ?>">
                <?php echo Text::_('JCANCEL'); ?>
            </button>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="jsm-match-tabs" role="tablist">
        <?php
        $tabs = [
            'preview' => 'COM_SPORTSMANAGEMENT_TABS_MATCHPREVIEW',
            'details' => 'COM_SPORTSMANAGEMENT_TABS_MATCHDETAILS',
            'score' => 'COM_SPORTSMANAGEMENT_TABS_SCOREDETAILS',
            'report' => 'COM_SPORTSMANAGEMENT_TABS_MATCHREPORT',
            'relation' => 'COM_SPORTSMANAGEMENT_TABS_MATCHRELATION',
            'extended' => 'COM_SPORTSMANAGEMENT_TABS_EXTENDED',
        ];
        $first = true;
        foreach ($tabs as $id => $label) :
        ?>
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link<?php echo $first ? ' active' : ''; ?>"
                    id="jsm-match-<?php echo $id; ?>-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#jsm-match-<?php echo $id; ?>"
                    type="button"
                    role="tab"
                    aria-controls="jsm-match-<?php echo $id; ?>"
                    aria-selected="<?php echo $first ? 'true' : 'false'; ?>"
                ><?php echo Text::_($label); ?></button>
            </li>
        <?php
            $first = false;
        endforeach;
        ?>
    </ul>

    <div class="tab-content" id="jsm-match-tab-content">
        <div class="tab-pane fade show active" id="jsm-match-preview" role="tabpanel" aria-labelledby="jsm-match-preview-tab" tabindex="0">
            <?php require __DIR__ . '/edit_matchpreview.php'; ?>
        </div>

        <div class="tab-pane fade" id="jsm-match-details" role="tabpanel" aria-labelledby="jsm-match-details-tab" tabindex="0">
            <?php require __DIR__ . '/edit_matchdetails.php'; ?>
            <?php require __DIR__ . '/edit_altdecision.php'; ?>
        </div>

        <div class="tab-pane fade" id="jsm-match-score" role="tabpanel" aria-labelledby="jsm-match-score-tab" tabindex="0">
            <?php require __DIR__ . '/edit_scoredetails.php'; ?>
        </div>

        <div class="tab-pane fade" id="jsm-match-report" role="tabpanel" aria-labelledby="jsm-match-report-tab" tabindex="0">
            <?php require __DIR__ . '/edit_matchreport.php'; ?>
        </div>

        <div class="tab-pane fade" id="jsm-match-relation" role="tabpanel" aria-labelledby="jsm-match-relation-tab" tabindex="0">
            <?php require __DIR__ . '/edit_matchrelation.php'; ?>
        </div>

        <div class="tab-pane fade" id="jsm-match-extended" role="tabpanel" aria-labelledby="jsm-match-extended-tab" tabindex="0">
            <?php require __DIR__ . '/edit_extended.php'; ?>
        </div>
    </div>

    <?php echo $this->form->getInput('id'); ?>
    <?php echo $this->form->getInput('checked_out'); ?>
    <?php echo $this->form->getInput('checked_out_time'); ?>
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-match-edit-form]').forEach((form) => {
        form.querySelectorAll('[data-match-submit-task]').forEach((button) => {
            button.addEventListener('click', () => {
                const task = button.dataset.matchSubmitTask || '';

                if (task && window.Joomla && typeof window.Joomla.submitform === 'function') {
                    window.Joomla.submitform(task, form);
                }
            });
        });
    });
});
</script>
