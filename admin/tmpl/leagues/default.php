<?php
/**
 * Native Joomla 5/6 administrator leagues list layout.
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
$listOrder = (string) $this->state->get('list.ordering', 'obj.name');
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

/**
 * Render the saved country even when its catalogue entry is missing.
 * Match historical case and whitespace variants without changing the saved
 * value on a quick save. Translate catalogue labels and escape all markup.
 *
 * @param array $options Country catalogue options.
 * @param mixed $selected Stored league country code.
 * @return string Country option markup.
 */
$renderCountryOptions = static function (array $options, $selected): string {
    $stored = is_string($selected) ? $selected : '';
    $normalised = strtoupper(trim($stored));
    $seen = [];
    $html = '';
    $matched = false;

    foreach ($options as $option) {
        if (!is_object($option) || !is_string($option->value ?? null)) {
            continue;
        }

        $code = strtoupper(trim($option->value));
        if (preg_match('/^[A-Z]{3}$/D', $code) !== 1 || isset($seen[$code])) {
            continue;
        }

        $seen[$code] = true;
        $isSelected = $normalised === $code;
        $matched = $matched || $isSelected;
        $value = $isSelected ? $stored : $option->value;
        $label = is_string($option->text ?? null) && trim($option->text) !== ''
            ? Text::_($option->text) : $code;
        $html .= '<option value="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"'
            . ($isSelected ? ' selected' : '') . '>'
            . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</option>';
    }

    if (!$matched && $stored !== '') {
        $escaped = htmlspecialchars($stored, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<option value="' . $escaped . '" selected>' . $escaped . '</option>' . $html;
    }

    return $html;
};
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=leagues'); ?>" method="post" name="adminForm" id="adminForm">
  <?php if ($this->filterForm) echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
  <?php require __DIR__ . '/default_data.php'; ?>
  <?php echo $this->pagination->getListFooter(); ?>
  <input type="hidden" name="task" value="">
  <input type="hidden" name="boxchecked" value="0">
  <input type="hidden" name="filter_order" value="<?php echo $this->escape($listOrder); ?>">
  <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($listDirn); ?>">
  <?php echo HTMLHelper::_('form.token'); ?>
</form>
