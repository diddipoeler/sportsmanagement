<?php
/**
 * Native Joomla 5/6 rosterpositions list table partial.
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
$listOrder ??= (string) $this->state->get('list.ordering', 'obj.name');
$listDirn ??= (string) $this->state->get('list.direction', 'ASC');
?><div class="table-responsive"><table class="table table-striped" id="rosterpositionsList"><thead><tr><th class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></th><th><?php echo HTMLHelper::_('searchtools.sort','COM_SPORTSMANAGEMENT_ADMIN_ROSTERPOSITIONS_NAME','obj.name',$listDirn,$listOrder); ?></th><th><?php echo HTMLHelper::_('searchtools.sort','COM_SPORTSMANAGEMENT_ADMIN_ROSTERPOSITIONS_SHORT_NAME','obj.short_name',$listDirn,$listOrder); ?></th><th><?php echo HTMLHelper::_('searchtools.sort','COM_SPORTSMANAGEMENT_ADMIN_ROSTERPOSITIONS_PLAYERS','obj.players',$listDirn,$listOrder); ?></th><th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_ROSTERPOSITIONS_COUNTRY'); ?></th><th class="w-10 text-center"><?php echo HTMLHelper::_('searchtools.sort','JSTATUS','obj.published',$listDirn,$listOrder); ?></th><th class="w-5 text-center"><?php echo HTMLHelper::_('searchtools.sort','JGRID_HEADING_ID','obj.id',$listDirn,$listOrder); ?></th></tr></thead><tbody><?php foreach($this->items as $i=>$item): $canEdit=$user->authorise('core.edit','com_sportsmanagement'); $canChange=$user->authorise('core.edit.state','com_sportsmanagement'); ?><tr><td class="text-center"><?php echo HTMLHelper::_('grid.id',$i,$item->id); ?></td><td><?php if($canEdit): ?><a href="<?php echo Route::_('index.php?option=com_sportsmanagement&task=rosterposition.edit&id='.(int)$item->id); ?>"><?php echo $this->escape($item->name); ?></a><?php else: echo $this->escape($item->name); endif; ?></td><td><?php echo $this->escape($item->short_name); ?></td><td><?php echo (int)$item->players; ?></td><td><?php echo $this->escape($item->country?:''); ?></td><td class="text-center"><?php echo HTMLHelper::_('jgrid.published',$item->published,$i,'rosterpositions.',$canChange,'cb'); ?></td><td class="text-center"><?php echo (int)$item->id; ?></td></tr><?php endforeach; ?></tbody></table></div>