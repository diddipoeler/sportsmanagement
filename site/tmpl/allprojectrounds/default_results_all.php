<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/** SportsManagement all project rounds result layout for Joomla 5/6. */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
?>
<div class="<?php echo $this->escape($this->divclassrow); ?>" id="allprojectrounds-results">
    <?php if (!empty($this->config['show_button_download_pdf'])) : ?>
        <button type="button" class="btn btn-outline-secondary" onclick="downpdf('allprojectrounds');" title="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_PDF')); ?>">
            <?php echo IconHelper::label('report', 'PDF'); ?>
        </button>
    <?php endif; ?>

    <?php if (!empty($this->config['show_button_download_excel'])) : ?>
        <button type="button" class="btn btn-outline-secondary" onclick="downexcel('allprojectrounds');" title="<?php echo $this->escape(Text::_('COM_SPORTSMANAGEMENT_FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_EXCEL')); ?>">
            <?php echo IconHelper::label('excel', 'EXCEL'); ?>
        </button>
    <?php endif; ?>

    <table class="<?php echo $this->escape($this->tableclass); ?>" id="allprojectrounds">
        <tr>
            <td><?php echo $this->content; ?></td>
        </tr>
    </table>
</div>
