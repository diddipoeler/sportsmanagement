<?php
/**
 * Native project position assignment editor.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement'); ?>" method="post" id="adminForm" name="adminForm">
    <h2><?php echo Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_EDIT_LEGEND', $escape($this->project->name)); ?></h2>
    <div class="row g-3">
        <?php foreach ([
            ['positionslist', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_EDIT_AVAILABLE', $this->available],
            ['project_positionslist', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_EDIT_ASSIGNED', $this->assigned],
        ] as [$id, $label, $rows]) : ?>
            <div class="col-md-6">
                <label for="<?php echo $id; ?>"><?php echo Text::_($label); ?></label>
                <select class="form-select" id="<?php echo $id; ?>" <?php echo $id === 'project_positionslist' ? 'name="project_positionslist[]"' : ''; ?> multiple size="15">
                    <?php foreach ($rows as $row) : ?>
                        <option value="<?php echo (int) $row->value; ?>"><?php echo $escape(Text::_((string) ($row->text ?? $row->value))); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="d-flex flex-wrap gap-2 my-3">
        <?php foreach ([
            ['positionslist', 'project_positionslist', '0', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_ASSIGN'],
            ['positionslist', 'project_positionslist', '1', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_ASSIGNALL'],
            ['project_positionslist', 'positionslist', '0', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_NOT_ASSIGN'],
            ['project_positionslist', 'positionslist', '1', 'COM_SPORTSMANAGEMENT_ADMIN_P_POSITION_NOT_ASSIGNALL'],
        ] as [$from, $to, $all, $label]) : ?>
            <button type="button" class="btn btn-secondary" data-from="<?php echo $from; ?>" data-to="<?php echo $to; ?>" data-all="<?php echo $all; ?>"><?php echo Text::_($label); ?></button>
        <?php endforeach; ?>
    </div>
    <button type="submit" class="btn btn-primary" disabled><?php echo Text::_('JSAVE'); ?></button>
    <a class="btn btn-secondary" href="<?php echo Route::_('index.php?option=com_sportsmanagement&view=close&tmpl=component'); ?>"><?php echo Text::_('JCANCEL'); ?></a>
    <input type="hidden" name="project_id" value="<?php echo (int) $this->project_id; ?>">
    <input type="hidden" name="pid" value="<?php echo (int) $this->project_id; ?>">
    <input type="hidden" name="task" value="projectpositions.store">
    <input type="hidden" name="assignment_editor" value="0">
    <input type="hidden" name="assignment_count" value="-1">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('adminForm');
    const assigned = document.getElementById('project_positionslist');
    form.querySelectorAll('button[data-from]').forEach(function (button) {
        button.addEventListener('click', function () {
            const from = document.getElementById(button.dataset.from);
            const to = document.getElementById(button.dataset.to);
            Array.from(button.dataset.all === '1' ? from.options : from.selectedOptions).forEach(function (option) {
                to.appendChild(option);
            });
        });
    });
    form.addEventListener('submit', function () {
        form.elements.assignment_editor.value = '1';
        form.elements.assignment_count.value = String(assigned.options.length);
        Array.from(assigned.options).forEach(function (option) { option.selected = true; });
    });
    form.querySelector('button[type="submit"]').disabled = false;
});
</script>
