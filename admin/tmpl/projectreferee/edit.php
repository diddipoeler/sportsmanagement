<?php
/**
 * Joomla 5/6 projectreferee editor with native form tabs.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

HTMLHelper::_('behavior.formvalidator');
HTMLHelper::_('behavior.keepalive');

$id = (int) ($this->item->id ?? 0);
$pid = (int) ($this->project_id ?? $this->item->project_id ?? 0);
$action = 'index.php?option=com_sportsmanagement&view=projectreferee&layout=edit&id=' . $id . '&pid=' . $pid;
if (($this->tmpl ?? '') === 'component') {
    $action .= '&tmpl=component';
}
?>
<form action="<?php echo Route::_($action); ?>" method="post" name="adminForm" id="adminForm" class="form-validate">
    <?php echo HTMLHelper::_('uitab.startTabSet', 'projectrefereeTabs', ['active' => 'projectreferee-details', 'recall' => true, 'breakpoint' => 768]); ?>
    <?php foreach ($this->form->getFieldsets() as $fieldset) :
        $name = (string) $fieldset->name;
        $fields = $this->form->getFieldset($name);
        if (!$fields) {
            continue;
        }
        echo HTMLHelper::_('uitab.addTab', 'projectrefereeTabs', 'projectreferee-' . $name, Text::_((string) ($fieldset->label ?: $name)));
        ?>
        <div class="options-form mb-4">
            <?php foreach ($fields as $field) : ?>
                <?php echo strtolower((string) $field->type) === 'hidden' ? $field->input : $field->renderField(); ?>
            <?php endforeach; ?>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endforeach; ?>
    <?php if (is_object($this->extended ?? null) && method_exists($this->extended, 'getFieldsets') && $this->extended->getFieldsets()) : ?>
        <?php echo HTMLHelper::_('uitab.addTab', 'projectrefereeTabs', 'projectreferee-extended-options', Text::_('COM_SPORTSMANAGEMENT_TABS_EXTENDED')); ?>
        <?php foreach ($this->extended->getFieldsets() as $fieldset) : ?>
            <fieldset class="options-form mb-3">
                <legend><?php echo Text::_((string) ($fieldset->label ?: $fieldset->name)); ?></legend>
                <?php foreach ($this->extended->getFieldset($fieldset->name) as $field) : ?>
                    <?php echo strtolower((string) $field->type) === 'hidden' ? $field->input : $field->renderField(); ?>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>
    <?php endif; ?>
    <?php echo HTMLHelper::_('uitab.endTabSet'); ?>
    <input type="hidden" name="pid" value="<?php echo $pid; ?>">
    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
