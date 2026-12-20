<?php
/**
 * Native Joomla 5/6 playgrounds list table partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

$user ??= $this->getCurrentUser();
$listOrder ??= (string) $this->state->get('list.ordering', 'v.name');
$listDirn ??= (string) $this->state->get('list.direction', 'ASC');
$canEdit ??= $user->authorise('core.edit', 'com_sportsmanagement');
$canChange ??= $user->authorise('core.edit.state', 'com_sportsmanagement');
?><div class="table-responsive">
        <table class="table table-striped align-middle" id="playgroundsList">
            <caption class="visually-hidden"><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUNDS_TITLE'); ?></caption>
            <thead>
                <tr>
                    <th class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                    <th><?php echo HTMLHelper::_('searchtools.sort', 'COM_SPORTSMANAGEMENT_GLOBAL_NAME', 'v.name', $listDirn, $listOrder); ?></th>
                    <th><?php echo HTMLHelper::_('searchtools.sort', 'COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUND_S_NAME', 'v.short_name', $listDirn, $listOrder); ?></th>
                    <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUND_CLUB'); ?></th>
                    <th><?php echo HTMLHelper::_('searchtools.sort', 'COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUND_COUNTRY', 'v.country', $listDirn, $listOrder); ?></th>
                    <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUND_CITY'); ?></th>
                    <th class="text-end"><?php echo HTMLHelper::_('searchtools.sort', 'COM_SPORTSMANAGEMENT_ADMIN_PLAYGROUND_CAPACITY', 'v.max_visitors', $listDirn, $listOrder); ?></th>
                    <th class="w-10 text-center"><?php echo HTMLHelper::_('searchtools.sort', 'JSTATUS', 'v.published', $listDirn, $listOrder); ?></th>
                    <th class="w-5 text-center"><?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'v.id', $listDirn, $listOrder); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->items as $i => $item) : ?>
                    <tr>
                        <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, $item->id); ?></td>
                        <td>
                            <?php if ($canEdit) : ?>
                                <a href="<?php echo Route::_('index.php?option=com_sportsmanagement&task=playground.edit&id=' . (int) $item->id); ?>">
                                    <?php echo $this->escape($item->name); ?>
                                </a>
                            <?php else : ?>
                                <?php echo $this->escape($item->name); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo $this->escape($item->short_name); ?></td>
                        <td><?php echo $this->escape($item->club ?: ''); ?></td>
                        <td><?php echo $this->escape($item->country ?: ''); ?></td>
                        <td><?php echo $this->escape($item->city ?: ''); ?></td>
                        <td class="text-end"><?php echo (int) $item->max_visitors; ?></td>
                        <td class="text-center"><?php echo HTMLHelper::_('jgrid.published', $item->published, $i, 'playgrounds.', $canChange, 'cb'); ?></td>
                        <td class="text-center"><?php echo (int) $item->id; ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>