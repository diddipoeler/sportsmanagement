<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Shared Joomla 5/6 extended-data layout.
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$escape = static fn ($value): string => htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

if (!empty($this->config['show_extended_text'])) {
    $this->notes = [Text::_('COM_SPORTSMANAGEMENT_EXT_EXTENDED_PREFERENCES')];
    echo $this->loadTemplate('jsm_notes');
}

if (!empty($this->extended)) {
    foreach ($this->extended as $key => $value) {
        ?>
        <div class="row">
            <div class="col-sm-3">
                <label><?php echo $escape(Text::_((string) $key)); ?></label>
            </div>
            <div class="col-sm-9"><?php echo $escape($value); ?></div>
        </div>
        <?php
    }
}

if (!empty($this->extended2) && method_exists($this->extended2, 'getFieldset')) {
    foreach ($this->extended2->getFieldset('COM_SPORTSMANAGEMENT_EXT_EXTENDED_PREFERENCES') as $field) {
        ?>
        <div class="row">
            <div class="col-sm-3">
                <label for="<?php echo htmlspecialchars((string) $field->name, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo $field->label; ?>
                </label>
            </div>
            <div class="col-sm-9">
                <?php
                $value = is_scalar($field->value ?? null) ? (string) $field->value : '';
                if (strcasecmp((string) $field->type, 'Url') === 0 && preg_match('~^https?://~i', $value) && filter_var($value, FILTER_VALIDATE_URL)) {
                    echo HTMLHelper::link(
                        $value,
                        $escape($value),
                        ['target' => '_blank', 'rel' => 'noopener']
                    );
                } else {
                    echo $escape($value);
                }
                ?>
            </div>
        </div>
        <?php
    }
}
