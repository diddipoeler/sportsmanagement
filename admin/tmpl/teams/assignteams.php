<?php
/**
 * Native season team assignment layout.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$url = 'index.php?option=com_sportsmanagement&view=teams&layout=assignteams&season_id=' . $this->seasonId;
$this->getDocument()->getWebAssetManager()->useScript('multiselect');
?>
<form action="<?php echo Route::_($url); ?>" method="post" name="adminForm" id="adminForm">
    <?php if ($this->filterForm) : ?>
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead><tr>
                <th scope="col"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_TEAMS_TITLE'); ?></th>
                <th scope="col"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_CLUBS_TITLE'); ?></th>
                <th scope="col"><?php echo Text::_('JGLOBAL_HEADING_ID'); ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($this->items as $i => $item) : ?>
                <tr>
                    <td><?php echo HTMLHelper::_('grid.id', $i, (int) $item->id); ?></td>
                    <td><?php echo $this->escape($item->name); ?></td>
                    <td><?php echo $this->escape($item->clubname ?? ''); ?></td>
                    <td><?php echo (int) $item->id; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (!$this->items) : ?>
        <p><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></p>
    <?php endif; ?>
    <?php echo $this->pagination->getListFooter(); ?>
    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <input type="hidden" name="season_id" value="<?php echo $this->seasonId; ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
