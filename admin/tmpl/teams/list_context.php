<?php
/**
 * Shared native administrator list presentation context.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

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
