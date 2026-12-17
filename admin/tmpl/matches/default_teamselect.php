<?php
/**
 * Native Joomla 5/6 administrator team selector layout for project matches.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Router\Route;

if (empty($this->lists['projectteams'])) {
    return;
}
?>
<form
    action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=matches&pid=' . (int) $this->project_id); ?>"
    method="post"
    name="projectteamForm"
    id="projectteamForm"
    class="mb-3"
>
    <?php echo HTMLHelper::_(
        'select.genericlist',
        $this->lists['projectteams'],
        'projectteam',
        'class="form-select" data-jsm-project-team-select',
        'value',
        'text',
        $this->projectteamsel
    ); ?>
    <input type="hidden" name="pid" value="<?php echo (int) $this->project_id; ?>">
    <input type="hidden" name="list[ordering]" value="<?php echo htmlspecialchars($this->sortColumn, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="list[direction]" value="<?php echo htmlspecialchars($this->sortDirection, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="limitstart" value="0">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
