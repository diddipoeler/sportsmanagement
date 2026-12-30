<?php
/**
 * Native Joomla 5/6 Curve section header.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;

$title = Text::_('COM_SPORTSMANAGEMENT_CURVE_TITLE');
if ($this->division && trim((string) ($this->division->name ?? '')) !== '') {
    $title .= ' ' . (string) $this->division->name;
}
?>
<div class="<?php echo $this->escape($this->divclassrow); ?> mb-3" id="curve-sectionheader">
    <h2 class="h4 mb-0"><?php echo IconHelper::label('curve', $title); ?></h2>
</div>
