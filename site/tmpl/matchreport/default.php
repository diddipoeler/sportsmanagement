<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// A missing fixture or project must never reach the report partials.
if (empty($this->match) || empty($this->project) || empty($this->team1) || empty($this->team2)) {
    echo '<div class="alert alert-warning" role="alert">'
        . htmlspecialchars(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</div>';
    return;
}

HTMLHelper::_('behavior.keepalive');

// Preserve shared layout overrides and optional view extensions without the legacy helper.
$this->addTemplatePath(JPATH_SITE . '/components/com_sportsmanagement/tmpl/globalviews');
$app = \Joomla\CMS\Factory::getApplication();
$template = $app->getTemplate();
if (is_string($template) && preg_match('/^[a-zA-Z0-9_-]+$/D', $template)) {
    $override = JPATH_SITE . '/templates/' . $template . '/html/com_sportsmanagement/globalviews';
    if (is_dir($override)) {
        $this->addTemplatePath($override);
    }
}
$extension = JPATH_SITE . '/components/com_sportsmanagement/extensions/matchreport/views/globalviews/tmpl';
if (is_dir($extension)) {
    $this->addTemplatePath($extension);
}

// Every sport uses the same outer container, including individual sports.
$output = [];
echo '<div class="' . htmlspecialchars((string) ($this->divclasscontainer ?? 'container-fluid'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" id="matchreport">';
switch ($this->project->sport_type_name ?? '')
{
case 'COM_SPORTSMANAGEMENT_ST_TENNIS':
echo $this->loadTemplate('projectheading');
echo $this->loadTemplate('sectionheader');
echo $this->loadTemplate('result');
echo $this->loadTemplate('details');
echo $this->loadTemplate('sporttype_tennis');
break;
case 'COM_SPORTSMANAGEMENT_ST_TABLETENNIS':
echo $this->loadTemplate('projectheading');
echo $this->loadTemplate('sectionheader');
echo $this->loadTemplate('result');
echo $this->loadTemplate('details');
echo $this->loadTemplate('sporttype_tabletennis');
break;
case 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD':
echo $this->loadTemplate('projectheading');
echo $this->loadTemplate('sectionheader');
echo $this->loadTemplate('result');
echo $this->loadTemplate('details');
echo $this->loadTemplate('sporttype_golf_billard');
break;

default:
$hasMatchPlayerStats = false;
$hasMatchStaffStats  = false;

if (!empty($this->matchplayerpositions) || !empty($this->matchstaffpositions))
{
	$hasMatchPlayerStats = false;
	$hasMatchStaffStats  = false;

	foreach ($this->matchplayerpositions as $pos)
	{
		if (isset($this->stats[$pos->position_id]) && count($this->stats[$pos->position_id]) > 0)
		{
			foreach ($this->stats[$pos->position_id] as $stat)
			{
				if ($stat->showInSingleMatchReports() && $stat->showInMatchReport())
				{
					$hasMatchPlayerStats = true;
					break;
				}
			}
		}
	}


	foreach ($this->matchstaffpositions as $pos)
	{
		if (isset($this->stats[$pos->position_id]) && count($this->stats[$pos->position_id]) > 0)
		{
			foreach ($this->stats[$pos->position_id] as $stat)
			{
				if ($stat->showInSingleMatchReports() && $stat->showInMatchReport())
				{
					$hasMatchStaffStats = true;
				}
			}
		}
	}
}


?>


	<?php

	if (defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO') && COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO)
	{
		echo $this->loadTemplate('debug');
	}

	echo $this->loadTemplate('projectheading');

	if (!empty($this->config['show_sectionheader']))
	{
		echo $this->loadTemplate('sectionheader');
	}

	if (!empty($this->config['show_result']))
	{
		echo $this->loadTemplate('result');
	}


	// ################################################################
	// diddipoeler
	// aufbau der templates
	$output = array();

	if (!empty($this->config['show_details']))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_DETAILS'] = 'details';
	}

	if (!empty($this->config['show_youtube']) && !empty($this->youtube))
	{
		$output['COM_SPORTSMANAGEMENT_TABS_YOUTUBE'] = 'youtube';
	}

	if (!empty($this->config['show_extended']) && (!empty($this->extended) || !empty($this->extended2)))
	{
		$output['COM_SPORTSMANAGEMENT_TABS_EXTENDED'] = 'extended';
	}

	if (!empty($this->config['show_roster']))
	{
		if ($this->matchplayerpositions)
		{
			$output['COM_SPORTSMANAGEMENT_MATCHREPORT_STARTING_LINE_UP_PLAYER'] = in_array($this->config['show_roster_card'] ?? '', ['roster', 'roster_card', 'roster_diddi'], true) ? $this->config['show_roster_card'] : 'roster';
		}


		if ($this->matchstaffpositions)
		{
			$output['COM_SPORTSMANAGEMENT_MATCHREPORT_STARTING_LINE_UP_STAFF'] = in_array($this->config['show_staff_card'] ?? '', ['staff', 'staff_card'], true) ? $this->config['show_staff_card'] : 'staff';
		}


		if ($this->matchplayerpositions)
		{
			$output['COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTES'] = 'subst';
		}
	}

	if (!empty($this->config['show_roster_playground']))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_STARTING_PLAYGROUND'] = 'rosterplayground';
	}

	if (!empty($this->matchevents))
	{
		if (!empty($this->config['show_events']))
		{
			switch ($this->config['use_tabs_events'] ?? 0)
			{
				case 0:
					// No tabs
					if (!empty($this->eventtypes))
					{
						$output['COM_SPORTSMANAGEMENT_MATCHREPORT_EVENTS'] = 'events';
					}
					break;
				case 1:
					// Tabs
					if (!empty($this->eventtypes))
					{
						// Echo $this->loadTemplate('events_tabs');
						$output['COM_SPORTSMANAGEMENT_MATCHREPORT_EVENTS'] = 'events_tabs';
					}
					break;
				case 2:
					// Table/Ticker layout
					$output['COM_SPORTSMANAGEMENT_MATCHREPORT_EVENTS'] = 'events_ticker';
					break;
			}
		}
	}

	if (!empty($this->config['show_stats']) && ($hasMatchPlayerStats || $hasMatchStaffStats))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_STATISTICS'] = 'stats';
	}

	if (!empty($this->config['show_summary']) && !empty($this->match->summary))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_SUMMARY'] = 'summary';
	}

	if (!empty($this->config['show_comments']))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_COMMENTS'] = 'comments';
	}

	if (!empty($this->config['show_article']) && !empty($this->match_article))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_ARTICLE'] = 'article';
	}

	if (!empty($this->config['show_commentary']) && !empty($this->matchcommentary))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_COMMENTARY'] = 'commentary';
	}

	if (!empty($this->config['show_pictures']) && !empty($this->matchimages))
	{
		$output['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_PICTURES'] = 'pictures';
	}
	break;
	}

	$this->output = $output;

	if ($output && ($this->config['show_result_tabs'] ?? 'no_tabs') == "show_slider")
	{
		echo $this->loadTemplate($this->config['show_result_tabs']);
	}

	if ($output && ($this->config['show_result_tabs'] ?? 'no_tabs') == "show_tabs")
	{
		echo $this->loadTemplate($this->config['show_result_tabs']);
	}

	if (!in_array($this->config['show_result_tabs'] ?? 'no_tabs', ['show_slider', 'show_tabs'], true))
	{
		foreach ($output as $key => $value)
		{
			echo $this->loadTemplate($value);
		}
	}

	echo $this->loadTemplate('jsminfo');
	?>

</div>
