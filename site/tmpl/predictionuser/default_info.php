<?php
/**
 * Privacy-checked public prediction profile fields.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

if (!$this->canViewProfile) {
    return;
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<dl class="row">
    <dt class="col-sm-4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_PRED_USERS_INFO_NAME')) ?></dt>
    <dd class="col-sm-8"><?= $escape($this->displayName()) ?></dd>
    <?php if (!empty($this->config['show_register_date']) && $this->registerDate() !== '') : ?>
        <dt class="col-sm-4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_PRED_USERS_INFO_MEMBERSHIP')) ?></dt>
        <dd class="col-sm-8"><?= $escape($this->registerDate()) ?></dd>
    <?php endif; ?>
    <?php if (!empty($this->config['show_slogan'])) : ?>
        <dt class="col-sm-4"><?= $escape(Text::_('COM_SPORTSMANAGEMENT_PRED_USERS_INFO_SLOGAN')) ?></dt>
        <dd class="col-sm-8"><?= $escape((string) ($this->predictionMember->slogan ?? '')) ?></dd>
    <?php endif; ?>
</dl>
