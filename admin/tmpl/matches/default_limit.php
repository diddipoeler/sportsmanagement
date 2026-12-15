<?php
/**
 * Shared native page-size control for administrator match lists.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$limit = (int) $this->state->get('list.limit', 20);
$sizes = array_unique([5, 10, 15, 20, 25, 30, 50, 100, 0, $limit]);
?>
<div class="mb-3">
    <label class="form-label" for="jsm-matches-limit"><?php echo Text::_('JGLOBAL_LIST_LIMIT'); ?></label>
    <select class="form-select w-auto" name="list[limit]" id="jsm-matches-limit"
            onchange="this.form.elements['limitstart'].value = 0; this.form.submit();">
        <?php foreach ($sizes as $size) : ?>
            <option value="<?php echo (int) $size; ?>"<?php echo $size === $limit ? ' selected' : ''; ?>><?php echo $size === 0 ? Text::_('JALL') : (int) $size; ?></option>
        <?php endforeach; ?>
    </select>
    <input type="hidden" name="limitstart" id="limitstart" value="<?php echo (int) $this->pagination->limitstart; ?>">
</div>
