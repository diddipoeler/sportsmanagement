<?php
/**
 * Native Joomla 5/6 all leagues layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;

use Joomla\CMS\Language\Text;

Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
$this->getDocument()->getWebAssetManager()
    ->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select');

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive');
$wa->registerAndUseScript(
    'com_sportsmanagement.allleagues',
    'components/com_sportsmanagement/assets/js/allleagues.js',
    [],
    ['defer' => true]
);

$startRange = (int) $this->params->get('character_filter_start_hex', 0);
$endRange   = (int) $this->params->get('character_filter_end_hex', 0);
?>

<div class="<?php echo $this->escape($this->divclasscontainer); ?>" id="allleagues">
    <form name="adminForm" id="adminForm"
          action="<?php echo htmlspecialchars($this->uri->toString(), ENT_QUOTES, 'UTF-8'); ?>"
          method="post"
          data-jsm-leagues-filter-form>
        <fieldset class="filters">
            <legend class="visually-hidden"><?php echo Text::_('JGLOBAL_FILTER_LABEL'); ?></legend>
            <div class="filter-search">
                <input type="text" name="filter_search" id="filter_search"
                       value="<?php echo $this->escape($this->filter); ?>" class="inputbox"
                       data-jsm-auto-submit>
                <button type="submit" class="btn btn-primary" title="<?php echo $this->escape(Text::_('JGLOBAL_FILTER_BUTTON')); ?>">
                    <?php echo IconHelper::label('search', Text::_('JGLOBAL_FILTER_BUTTON')); ?>
                </button>
                <button type="button" class="btn btn-outline-secondary" data-clear-league-search>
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
