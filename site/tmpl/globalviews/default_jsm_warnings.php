<?php
/**
 * Joomla 5/6 shared frontend warnings layout.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage globalviews
 * @file       default_jsm_warnings.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;

if (!empty($this->warnings)) :
    $warnings = implode('<br>', (array) $this->warnings);
    ?>
    <div class="color-box">
        <div class="shadow">
            <div class="fs-4 float-start me-2 text-warning"><?php echo IconHelper::icon('warning'); ?></div>
            <div class="warning-box">
                <p>
                    <strong><?php echo Text::_('COM_SPORTSMANAGEMENT_GLOBAL_WARNING'); ?></strong>
                    <?php echo $warnings; ?>
                </p>
            </div>
        </div>
    </div>
<?php endif; ?>
