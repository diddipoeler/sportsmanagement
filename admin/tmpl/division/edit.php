<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Division edit layout.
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

$divisionId = (int) ($this->item->id ?? 0);
$projectId = (int) ($this->item->project_id ?? 0);
if ($projectId <= 0) {
    $projectId = (int) ($this->project->id ?? 0);
}
?>
<form
    action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=division&layout=edit&id=' . $divisionId . '&pid=' . $projectId); ?>"
    method="post"
    name="adminForm"
    id="division-form"
    class="form-validate"
>
    <?php echo HTMLHelper::_('uitab.startTabSet', 'divisionTabs', [
        'active' => 'division-details',
        'recall' => true,
        'breakpoint' => 768,
    ]); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'divisionTabs', 'division-details', Text::_('COM_SPORTSMANAGEMENT_TABS_DETAILS')); ?>
    <fieldset class="options-form mb-4">
        <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_TABS_DETAILS'); ?></legend>
        <?php $renderFields($this->form->getFieldset('details')); ?>
    </fieldset>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'divisionTabs', 'division-picture', Text::_('COM_SPORTSMANAGEMENT_TABS_PICTURE')); ?>
    <fieldset class="options-form mb-4">
        <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_TABS_PICTURE'); ?></legend>
        <?php $renderFields($this->form->getFieldset('picture')); ?>
    </fieldset>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>

    <?php echo HTMLHelper::_('uitab.addTab', 'divisionTabs', 'division-ranking', Text::_('COM_SPORTSMANAGEMENT_TABS_DIVISION_RANKING')); ?>
    <fieldset class="options-form mb-4">
        <legend><?php echo Text::_('COM_SPORTSMANAGEMENT_TABS_DIVISION_RANKING'); ?></legend>
        <?php if ($this->extended) : ?>
            <?php
            $rendered = false;
            foreach ($this->extended->getFieldsets() as $fieldset) {
                $fields = $this->extended->getFieldset($fieldset->name);

                if (!$fields) {
                    continue;
                }

                $rendered = true;
                $renderFields($fields);
            }
            ?>
            <?php if (!$rendered) : ?>
                <p class="text-muted mb-0"><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NO_PARAMS'); ?></p>
            <?php endif; ?>
        <?php else : ?>
            <p class="text-muted mb-0"><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_NO_PARAMS'); ?></p>
        <?php endif; ?>
    </fieldset>
    <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="pid" value="<?php echo $projectId; ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
