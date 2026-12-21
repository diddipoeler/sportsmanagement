<?php
/**
 * Native Joomla 5/6 team information layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Helper\LayoutPanelHelper;

if (!is_object($this->project ?? null) || !is_object($this->team ?? null)) {
    echo '<div class="alert alert-warning" role="alert">' . htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_TEAMINFO_ERROR'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</div>';
    return;
}

?>
<div class="<?php echo htmlspecialchars((string) ($this->divclasscontainer ?? 'container-fluid'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" id="teaminfo">
	<?php
	if (defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO') && COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO)
	{
		echo $this->loadTemplate('debug');
	}


	if (!empty($this->config['show_projectheader']))
	{
		echo $this->loadTemplate('projectheading');
	}

	if (!empty($this->config['show_sectionheader']))
	{
		echo $this->loadTemplate('sectionheader');
	}

	/**
	 * diddipoeler
	 * aufbau der templates
	 */
	$this->output = array();

	if (!empty($this->config['show_teaminfo']))
	{
		echo $this->loadTemplate('teaminfo');
	}

	if (!empty($this->config['show_description']))
	{
		$this->output['COM_SPORTSMANAGEMENT_TEAMINFO_TEAMINFORMATION'] = 'description';
	}

	if (!empty($this->config['show_extra_fields']))
	{
		$this->output['COM_SPORTSMANAGEMENT_TABS_EXTRA_FIELDS'] = 'extrafields';
	}

	if (!empty($this->config['show_extended']))
	{
		$this->output['COM_SPORTSMANAGEMENT_TABS_EXTENDED'] = 'extended';
	}

	if (!empty($this->config['show_history']))
	{
		//$this->output['COM_SPORTSMANAGEMENT_TEAMINFO_HISTORY'] = 'history';
        $this->output['COM_SPORTSMANAGEMENT_TEAMINFO_SIMPLE_LEAGUE'] = 'simple_league';
        $this->output['COM_SPORTSMANAGEMENT_TEAMINFO_TOURNAMENT'] = 'tournament';
        $this->output['COM_SPORTSMANAGEMENT_TEAMINFO_FRIENDLY_MATCHES'] = 'friendly_matches';
        $this->output['COM_SPORTSMANAGEMENT_TEAMINFO_DIVISIONS_LEAGUE'] = 'divisions_league';
	}

	if (!empty($this->config['show_history_leagues']))
	{
		$this->output['COM_SPORTSMANAGEMENT_TEAMINFO_HISTORY_PER_LEAGUE_SUMMARY'] = 'history_leagues';
	}

	if (!empty($this->config['show_training']))
	{
		$this->output['COM_SPORTSMANAGEMENT_TEAMINFO_TRAINING'] = 'training';
	}

	$template = LayoutPanelHelper::layout($this->config['show_teaminfo_tabs'] ?? null);
	echo $this->loadTemplate($template);
	echo $this->loadTemplate('jsminfo');
	?>

</div>
