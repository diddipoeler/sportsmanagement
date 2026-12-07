<?php
/**
 * Native Joomla 5/6 administrator playgrounds list layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 *
 * @package     SportsManagement
 * @subpackage  Administrator
 * @since       5.6.0
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

HTMLHelper::_('behavior.multiselect');

$user = $this->getCurrentUser();
$listOrder = (string) $this->state->get('list.ordering', 'v.name');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$canEdit = $user->authorise('core.edit', 'com_sportsmanagement');
$canChange = $user->authorise('core.edit.state', 'com_sportsmanagement');
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=playgrounds'); ?>" method="post" name="adminForm" id="adminForm">
    <?php if ($this->filterForm) : ?>
        <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
    <?php endif; ?>

    <?php require __DIR__ . '/default_data.php'; ?>

    <?php echo $this->pagination->getListFooter(); ?>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <input type="hidden" name="filter_order" value="<?php echo $this->escape($listOrder); ?>">
    <input type="hidden" name="filter_order_Dir" value="<?php echo $this->escape($listDirn); ?>">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
