<?php
/**
 * Native Joomla 5/6 administrator SportsManagement Agegroups list layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * @package    SportsManagement
 * @subpackage com_sportsmanagement
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$this->getDocument()->getWebAssetManager()->useScript('multiselect');
$listOrder = (string) $this->state->get('list.ordering', 'obj.name');
$listDirn = (string) $this->state->get('list.direction', 'ASC');
$canEdit = $this->getCurrentUser()->authorise('core.edit', 'com_sportsmanagement');
?>
<form action="<?php echo Route::_('index.php?option=com_sportsmanagement&view=agegroups'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="container-fluid">
        <?php if ($this->filterForm) : ?>
            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
        <?php endif; ?>

        <div class="card">
            <div class="card-body p-0">
                <?php require __DIR__ . '/default_data.php'; ?>
            </div>
        </div>

        <?php if ($this->pagination) : ?>
            <div class="mt-3"><?php echo $this->pagination->getListFooter(); ?></div>
        <?php endif; ?>
    </div>

    <input type="hidden" name="task" value="">
    <input type="hidden" name="boxchecked" value="0">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
