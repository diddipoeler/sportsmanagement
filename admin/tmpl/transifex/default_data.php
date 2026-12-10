<?php
/**
 * SportsManagement Transifex administrator data template.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage transifex
 * @file       default_data.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
?>
<div id="j-main-container">
    <table class="table table-striped" id="contentList">
        <thead>
        <tr>
            <th class="title nowrap">
                <?php echo Text::_('JGLOBAL_TITLE'); ?>
            </th>
            <th width="1%" class="nowrap">
                <?php echo Text::_('JFIELD_LANGUAGE_LABEL'); ?>
            </th>
            <th class="title nowrap hidden-phone hidden-tablet">
                <?php echo Text::_('COM_SPORTSMANAGEMENT_STAT_PERCENTAGE_SHOW_PERCENTAGE_SYMBOL'); ?>
            </th>
            <th width="8%" class="nowrap hidden-phone">
                <?php echo Text::_('JLIB_FORM_MEDIA_PREVIEW_ALT'); ?>
            </th>
        </tr>
        </thead>

        <?php foreach ($this->language as $i => $item) : ?>
            <tr class="row<?php echo $i % 2; ?>">
                <td class="hidden-phone hidden-tablet">
                    <?php echo htmlspecialchars((string) ($item->file ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                </td>
                <td class="hidden-phone hidden-tablet">
                    <?php echo htmlspecialchars((string) ($item->languagetag ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                </td>
                <td class="hidden-phone hidden-tablet">
                    <?php echo htmlspecialchars((string) ($item->completed ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                </td>
                <td class="hidden-phone hidden-tablet">
                    <?php if (in_array($item->images ?? '', ['ok.png', 'error.png'], true)) : ?>
                        <?php echo HTMLHelper::_('image', 'administrator/components/com_sportsmanagement/assets/images/' . $item->images, ''); ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
