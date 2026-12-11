<?php
/**
 * Native Joomla 5/6 administrator list presentation context.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$listOrder = (string) $this->state->get('list.ordering', 'ppl.lastname');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$queryContext = http_build_query(array_filter(
    $this->contextParams,
    static fn ($value): bool => (int) $value !== 0
));
$isPlayer = $this->personType === 1;
$user = $this->getCurrentUser();

$renderOptions = static function (array $options, int $selected): string {
    $html = '<option value="0">'
        . htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_GLOBAL_SELECT_PLAYER_FUNCTION'), ENT_QUOTES, 'UTF-8')
        . '</option>';

    foreach ($options as $option) {
        $value = (int) $option->value;
        $html .= '<option value="' . $value . '"'
            . ($selected === $value ? ' selected' : '') . '>'
            . htmlspecialchars((string) $option->text, ENT_QUOTES, 'UTF-8')
            . '</option>';
    }

    return $html;
};
