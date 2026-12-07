<?php
/**
 * SportsManagement administrator Teams template for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$user = $this->getCurrentUser();
$listOrder = (string) $this->state->get('list.ordering', 't.name');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$renderOptions = static function (array $options, $selected): string {
    $html = '';

    foreach ($options as $option) {
        $value = (string) $option->value;
        $html .= '<option value="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"'
            . ((string) $selected === $value ? ' selected' : '') . '>'
            . htmlspecialchars((string) $option->text, ENT_QUOTES, 'UTF-8') . '</option>';
    }

    return $html;
};

$assets = $this->getDocument()->getWebAssetManager();
Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
$assets->usePreset('choicesjs')->useScript('webcomponent.field-fancy-select');
$assets->registerAndUseScript(
    'com_sportsmanagement.admin.teams',
    'administrator/components/com_sportsmanagement/assets/js/teams.js',
    ['version' => 'auto'],
    ['defer' => true],
    ['core', 'multiselect']
);
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=teams' . ($this->clubId > 0 ? '&club_id=' . $this->clubId : '')); ?>" method="post" name="adminForm" id="adminForm">
    <?php if ($this->filterForm) : ?>
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
    <?php endif; ?>

    <?php require __DIR__ . '/default_data.php'; ?>

    <?php echo $this->pagination->getListFooter(); ?>
    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <input type="hidden" name="club_id" value="<?php echo (int) $this->clubId; ?>">
    <input type="hidden" name="filter_order" value="<?php echo $this->escape($listOrder); ?>">
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($listDirn); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
