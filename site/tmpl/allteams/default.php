<?php
/**
 * SportsManagement all teams template for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;

use Joomla\CMS\Language\Text;

Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
$this->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

$assets = $this->getDocument()->getWebAssetManager();
$assets->useScript('keepalive');

$startRange = (int) $this->params->get('character_filter_start_hex', 0);
$endRange   = (int) $this->params->get('character_filter_end_hex', 0);
?>
<script>
function tableOrdering(order, dir) {
    const form = document.getElementById('adminForm');

    if (!form) {
        return;
    }

    form.filter_order.value = order;
    form.filter_order_Dir.value = dir;
    form.submit();
}

document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('adminForm');
    const search = document.getElementById('filter_search');

    if (!form || !search) {
        return;
    }

    form.querySelectorAll('[data-character-filter]').forEach(function (button) {
        button.addEventListener('click', function () {
            search.value = button.dataset.characterFilter || '';
            form.submit();
        });
    });

    const clearButton = form.querySelector('[data-clear-team-search]');

    if (clearButton) {
        clearButton.addEventListener('click', function () {
            search.value = '';
            form.submit();
        });
    }
});
</script>
<div class="<?php echo $this->escape($this->divclasscontainer); ?>" id="allteams">
    <form name="adminForm" id="adminForm"
          action="<?php echo htmlspecialchars($this->uri->toString(), ENT_QUOTES, 'UTF-8'); ?>"
          method="post">
        <fieldset class="filters">
            <legend class="visually-hidden"><?php echo Text::_('JGLOBAL_FILTER_LABEL'); ?></legend>
            <div class="filter-search">
                <input type="text" name="filter_search" id="filter_search"
                       value="<?php echo $this->escape($this->filter); ?>" class="inputbox"
                       onchange="this.form.submit();">
                <button type="submit" class="btn btn-primary" title="<?php echo $this->escape(Text::_('JGLOBAL_FILTER_BUTTON')); ?>">
                    <?php echo IconHelper::label('search', Text::_('JGLOBAL_FILTER_BUTTON')); ?>
                </button>
                <button type="button" class="btn btn-outline-secondary" data-clear-team-search>
                    <?php echo IconHelper::label('clear', Text::_('JSEARCH_FILTER_CLEAR')); ?>
                </button>

                <joomla-field-fancy-select search-placeholder="<?php echo $this->escape(Text::_('JGLOBAL_TYPE_OR_SELECT_SOME_OPTIONS')); ?>">
                    <?php echo $this->lists['nation2']; ?>
                </joomla-field-fancy-select>
                <?php for ($i = $startRange; $i <= $endRange; $i++) : ?>
                    <?php $character = html_entity_decode('&#' . $i . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8'); ?>
                    <button
                        type="button"
                        class="btn btn-sm btn-link p-0 me-2"
                        data-character-filter="<?php echo $this->escape($character); ?>"
                    ><?php echo $this->escape($character); ?></button>
                <?php endfor; ?>
            </div>

            <input type="hidden" name="filter_order" value="<?php echo $this->escape($this->sortColumn); ?>">
            <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($this->sortDirection); ?>">
            <input type="hidden" name="limitstart" value="">

            <div class="display-limit">
                <?php echo Text::_('JGLOBAL_DISPLAY_NUM'); ?>&#160;
                <?php echo $this->pagination->getLimitBox(); ?>
            </div>
        </fieldset>

        <?php echo $this->loadTemplate('items'); ?>
        <?php echo $this->loadTemplate('jsminfo'); ?>
    </form>
</div>
