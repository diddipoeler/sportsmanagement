<?php
/**
 * Native Joomla 5/6 completed prediction-entry layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;
?>
<div class="alert alert-success"><?php echo IconHelper::label('published', Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_CONTROLLER_MSG_1')); ?></div>
