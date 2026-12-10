<?php
/**
 * Native project team training form.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$days = ['COM_SPORTSMANAGEMENT_GLOBAL_SELECT', 'MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
$time = static function ($seconds): string {
    $seconds = max(0, min(86399, (int) $seconds));
    return sprintf('%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
};
$rows = array_filter((array) ($this->trainingData ?? []), static fn ($row): bool => is_object($row) && (int) ($row->id ?? 0) > 0);
?>
<div class="form-check mb-3">
    <input class="form-check-input" type="checkbox" name="add_trainingData" id="add-training" value="1">
    <label class="form-check-label" for="add-training"><?php echo Text::_('JACTION_CREATE'); ?></label>
    <div class="mt-2"><button type="button" class="btn btn-secondary" onclick="Joomla.submitbutton('projectteam.apply')"><?php echo Text::_('JAPPLY'); ?></button></div>
</div>
<input type="hidden" name="tdCount" value="<?php echo count($rows); ?>">
<div class="table-responsive">
<table class="table table-striped">
<thead><tr>
<?php foreach (['JACTION_DELETE', 'COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_DAY', 'COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_STARTTIME', 'COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_ENDTIME', 'COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_PLACE', 'COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_NOTES'] as $label) : ?>
<th scope="col"><?php echo Text::_($label); ?></th>
<?php endforeach; ?>
</tr></thead>
<tbody>
<?php foreach ($rows as $row) : $id = (int) $row->id; ?>
<tr>
<td><input type="checkbox" name="delete[]" value="<?php echo $id; ?>" aria-label="<?php echo $esc(Text::_('JACTION_DELETE')); ?>"></td>
<td><select class="form-select" name="dayofweek[<?php echo $id; ?>]" aria-label="<?php echo $esc(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_DAY')); ?>">
<?php foreach ($days as $day => $label) : ?>
<option value="<?php echo $day; ?>"<?php echo $day === (int) ($row->dayofweek ?? 0) ? ' selected' : ''; ?>><?php echo $esc(Text::_($label)); ?></option>
<?php endforeach; ?>
</select></td>
<td><input class="form-control" type="time" name="time_start[<?php echo $id; ?>]" value="<?php echo $time($row->time_start ?? 0); ?>" aria-label="<?php echo $esc(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_STARTTIME')); ?>"></td>
<td><input class="form-control" type="time" name="time_end[<?php echo $id; ?>]" value="<?php echo $time($row->time_end ?? 0); ?>" aria-label="<?php echo $esc(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_ENDTIME')); ?>"></td>
<td><input class="form-control" name="place[<?php echo $id; ?>]" maxlength="255" value="<?php echo $esc($row->place ?? ''); ?>" aria-label="<?php echo $esc(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_PLACE')); ?>"></td>
<td><textarea class="form-control" name="notes[<?php echo $id; ?>]" aria-label="<?php echo $esc(Text::_('COM_SPORTSMANAGEMENT_ADMIN_P_TEAM_NOTES')); ?>"><?php echo $esc($row->notes ?? ''); ?></textarea><input type="hidden" name="tdids[]" value="<?php echo $id; ?>"></td>
</tr>
<?php endforeach; ?>
</tbody></table>
</div>
