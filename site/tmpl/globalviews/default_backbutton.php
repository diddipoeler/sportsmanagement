<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/**
 * Shared Joomla 5/6 back-button layout.
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;

$showBackButton = (string) ($this->overallconfig['show_back_button'] ?? '0');

if ($showBackButton === '' || $showBackButton === '0') {
    return;
}

$alignClass = $showBackButton === '1' ? 'text-start' : 'text-end';
$this->getDocument()->getWebAssetManager()->registerAndUseScript(
    'com_sportsmanagement.site.backbutton',
    'components/com_sportsmanagement/assets/js/backbutton.js',
    ['version' => 'auto'],
    ['defer' => true]
);
?>
<div class="<?php echo htmlspecialchars((string) $this->divclassrow, ENT_QUOTES, 'UTF-8'); ?> <?php echo $alignClass; ?> mt-3">
    <button type="button" class="btn btn-outline-secondary back_button" data-jsm-back-button>
        <?php echo IconHelper::label('previous', Text::_('COM_SPORTSMANAGEMENT_BACKBUTTON_BACK')); ?>
    </button>
</div>
