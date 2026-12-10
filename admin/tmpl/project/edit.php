<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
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

$renderForm = static function ($form, ?string $only = null): void {
    foreach ($form->getFieldsets() as $fieldset) {
        if ($only !== null && $fieldset->name !== $only) {
            continue;
        }
        $fields = $form->getFieldset($fieldset->name);
        if (!$fields) {
            continue;
        }

        $legend = $fieldset->label ? Text::_((string) $fieldset->label) : ucfirst((string) $fieldset->name);
        ?>
        <fieldset class="options-form mb-4">
            <legend><?php echo $legend; ?></legend>
            <?php foreach ($fields as $field) : ?>
                <?php if (strtolower((string) $field->type) === 'hidden') : ?>
                    <?php echo $field->input; ?>
                    <?php continue; ?>
                <?php endif; ?>
                <div class="control-group mb-3">
                    <div class="control-label"><?php echo $field->label; ?></div>
                    <div class="controls"><?php echo $field->input; ?></div>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <?php
    }
};

$projectId = (int) ($this->item->id ?? 0);
$tmpl = $this->tmpl !== '' ? '&tmpl=' . rawurlencode($this->tmpl) : '';
?>
<form
    action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=project&layout=edit&id=' . $projectId . $tmpl); ?>"
    method="post"
    name="adminForm"
    id="project-form"
    class="form-validate"
>
    <?php echo HTMLHelper::_('uitab.startTabSet', 'projectEditTabs', [
        'active' => 'project-details',
        'recall' => true,
        'breakpoint' => 768,
    ]); ?>

    <?php foreach ($this->form->getFieldsets() as $fieldset) :
        if (!$this->form->getFieldset($fieldset->name)) {
            continue;
        }
        $tabId = 'project-' . (preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $fieldset->name) ?: 'fieldset');
        $label = Text::_((string) ($fieldset->label ?: $fieldset->name));
        echo HTMLHelper::_('uitab.addTab', 'projectEditTabs', $tabId, $label);
        ?>
        <?php $renderForm($this->form, (string) $fieldset->name); ?>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endforeach; ?>

    <?php if ($this->checkextrafields && !empty($this->lists['ext_fields'])) : ?>
        <?php echo HTMLHelper::_('uitab.addTab', 'projectEditTabs', 'project-custom-fields', Text::_('COM_SPORTSMANAGEMENT_TABS_EXTRA_FIELDS')); ?>
        <fieldset class="options-form mb-4">
            <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_EXTRAFIELDS'); ?></legend>
                    <?php foreach ((array) $this->lists['ext_fields'] as $extraField) : ?>
                        <div class="mb-3">
                            <label class="form-label" for="project-extra-<?php echo (int) ($extraField->id ?? 0); ?>"><?php echo htmlspecialchars((string) ($extraField->name ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></label>
                            <textarea class="form-control" name="extraf[]" id="project-extra-<?php echo (int) ($extraField->id ?? 0); ?>" rows="3"><?php echo htmlspecialchars((string) ($extraField->fvalue ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                            <input type="hidden" name="extra_id[]" value="<?php echo (int) ($extraField->id ?? 0); ?>">
                            <input type="hidden" name="extra_value_id[]" value="<?php echo (int) ($extraField->value_id ?? 0); ?>">
                        </div>
                    <?php endforeach; ?>
        </fieldset>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endif; ?>

    <?php foreach ([
        ['project-extended-options', 'COM_SPORTSMANAGEMENT_TABS_EXTENDED', $this->extended],
        ['project-user-options', 'COM_SPORTSMANAGEMENT_TABS_EXTENDED_USER', $this->extendeduser],
    ] as [$tabId, $label, $form]) : ?>
        <?php if (!is_object($form) || !method_exists($form, 'getFieldsets') || !$form->getFieldsets()) : ?>
            <?php continue; ?>
        <?php endif; ?>
        <?php echo HTMLHelper::_('uitab.addTab', 'projectEditTabs', $tabId, Text::_($label)); ?>
        <?php $renderForm($form); ?>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endforeach; ?>

    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
