<?php
/**
 * Native Joomla 5/6 smquotes list table partial.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
?><div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th class="text-center"><?php echo HTMLHelper::_('grid.checkall'); ?></th>
                            <th><?php echo Text::_('JAUTHOR'); ?></th>
                            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_SMQUOTE_DESCRIPTION'); ?></th>
                            <th><?php echo Text::_('JCATEGORY'); ?></th>
                            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_TABS_PICTURE'); ?></th>
                            <th><?php echo Text::_('JSTATUS'); ?></th>
                            <th><?php echo Text::_('JGLOBAL_FIELD_ID_LABEL'); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!$this->items) : ?>
                            <tr><td colspan="7" class="text-center py-4"><?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?></td></tr>
                        <?php else : ?>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <tr>
                                    <td class="text-center"><?php echo HTMLHelper::_('grid.id', $i, (int) $item->id); ?></td>
                                    <td>
                                        <a href="<?php echo Route::_('index.php?option=com_sportsmanagement&task=smquote.edit&id=' . (int) $item->id); ?>">
                                            <?php echo htmlspecialchars((string) $item->author, ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars(trim(strip_tags((string) $item->quote)), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($item->category_title ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <?php if (!empty($item->picture)) : ?>
                                            <img src="<?php echo htmlspecialchars(Uri::root() . ltrim((string) $item->picture, '/'), ENT_QUOTES, 'UTF-8'); ?>"
                                                 alt="" style="max-height:32px;max-width:64px">
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo (int) $item->published === 1 ? 'bg-success' : 'bg-secondary'; ?>">
                                            <?php echo Text::_((int) $item->published === 1 ? 'JPUBLISHED' : 'JUNPUBLISHED'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo (int) $item->id; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>