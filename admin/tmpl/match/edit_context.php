<?php
/**
 * Native Joomla 5/6 match editor presentation context.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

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

