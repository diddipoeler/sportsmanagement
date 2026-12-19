<?php
/**
 * Shared native administrator match presence filters.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$options = [
    HTMLHelper::_('select.option', '', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENCE_ALL')),
    HTMLHelper::_('select.option', 'filled', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENCE_FILLED')),
    HTMLHelper::_('select.option', 'empty', Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_PRESENCE_EMPTY')),
];
?>
<div class="d-flex flex-wrap gap-3 align-items-end mb-3">
    <?php foreach ([
        'match_number_presence' => 'COM_SPORTSMANAGEMENT_ADMIN_MATCHES_MATCHNR',
        'match_date_presence' => 'COM_SPORTSMANAGEMENT_ADMIN_MATCHES_DATE_FILTER',
    ] as $field => $label) : ?>
        <div>
            <label class="form-label" for="filter_<?php echo $field; ?>"><?php echo Text::_($label); ?></label>
            <?php echo HTMLHelper::_('select.genericlist', $options, 'filter_' . $field,
                ['class' => 'form-select'], 'value', 'text', $this->state->get('filter.' . $field, ''), 'filter_' . $field); ?>
        </div>
    <?php endforeach; ?>
    <button type="submit" class="btn btn-primary"><?php echo Text::_('JSEARCH_FILTER_SUBMIT'); ?></button>
</div>
<?php
$numberActive = in_array($this->state->get('filter.match_number_presence', ''), ['filled', 'empty'], true);
$dateActive = in_array($this->state->get('filter.match_date_presence', ''), ['filled', 'empty'], true);
$activeLabels = [];
if ($numberActive) {
    $activeLabels[] = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_MATCHNR');
}
if ($dateActive) {
    $activeLabels[] = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_DATE_FILTER');
}
?>
<?php if ($activeLabels) : ?>
    <div id="<?php echo $numberActive ? 'jsm-match-number-all-rounds' : 'jsm-match-date-all-rounds'; ?>" class="alert alert-info py-2" role="status">
        <?php echo implode(' / ', $activeLabels) . ': ' . Text::_('COM_SPORTSMANAGEMENT_XML_ALL_PROJECT_ROUNDS_LAYOUT_TITLE'); ?>
    </div>
<?php endif; ?>
