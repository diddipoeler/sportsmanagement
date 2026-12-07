<?php
/**
 * Native results matchday navigation.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RoundPaginationHelper;
use Joomla\CMS\Language\Text;

if (empty($this->rounds) || !$this->project) {
    return;
}
$navigation = RoundPaginationHelper::pagenav($this->project, $this->cfg_which_database, $this->season_id);
if ($navigation === '') {
    return;
}
?>
<nav class="my-3" aria-label="<?= $this->escape(Text::_('COM_SPORTSMANAGEMENT_MATCHDAY_NAME')) ?>">
    <?= $navigation ?>
</nav>
