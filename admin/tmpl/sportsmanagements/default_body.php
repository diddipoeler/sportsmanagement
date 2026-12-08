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
<?php foreach ($this->items as $i => $item) : ?>
                    <?php $editUrl = Route::_('index.php?option=com_sportsmanagement&task=sportsmanagement.edit&id=' . (int) $item->id); ?>
                    <tr>
                        <td class="text-center"><?php echo (int) $item->id; ?></td>
                        <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, (int) $item->id); ?></td>
                        <td>
                            <?php if ($this->canEdit) : ?>
                                <a href="<?php echo $editUrl; ?>"><?php echo $this->escape((string) $item->greeting); ?></a>
                            <?php else : ?>
                                <?php echo $this->escape((string) $item->greeting); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
