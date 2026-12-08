<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
?>
<tr>
                    <th scope="col" class="w-1 text-center"><?php echo Text::_('JGRID_HEADING_ID'); ?></th>
                    <th scope="col" class="w-1 text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                    <th scope="col"><?php echo Text::_('COM_HELLOWORLD_HELLOWORLD_HEADING_GREETING'); ?></th>
                </tr>
