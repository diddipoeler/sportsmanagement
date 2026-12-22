<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       html.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;
use Joomla\CMS\Application\CMSApplicationInterface;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPresentationReader;
use Joomla\CMS\Component\ComponentHelper;

/**
 * sportsmanagementHelperHtml
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class HtmlPresentationHelper
{
    /**
     * Resolve the active Joomla application for frontend presentation helpers.
     * @return CMSApplicationInterface Current Joomla application.
     */
    private static function siteApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    /**
     * Resolve the project from the raw route, or a provided legacy context when absent.
     * @param CMSApplicationInterface $app Active site request.
     * @param object|null $context Explicit project context from a legacy caller.
     * @return int Valid project ID, or zero for invalid input.
     */
    private static function presentationProjectId(CMSApplicationInterface $app, ?object $context = null): int
    {
        if ($context !== null && ($context->id ?? $context->slug ?? null) !== null) {
            return MatchPresentationReader::id($context->id ?? $context->slug, true);
        }
        $raw = $app->getInput()->get('p', null, 'raw');
        if ($raw === null && is_object(self::$project)) {
            $raw = self::$project->id ?? null;
        }

        return MatchPresentationReader::id($raw, true);
    }

    /**
     * Preserve a valid matching project route alias, otherwise use the numeric ID.
     * @param int $projectId Active project ID.
     * @param mixed $preferred Optional known project route.
     * @return string Valid project route reference.
     */
    private static function presentationProjectSlug(int $projectId, mixed $preferred = null): string
    {
        $slug = $preferred ?? (is_object(self::$project) ? self::$project->slug ?? null : null);
        return $projectId > 0 && MatchPresentationReader::id($slug, true) === $projectId
            ? (string) $slug : MatchPresentationReader::slug($projectId, null);
    }

    /**
     * Escape optional database presentation fields for HTML output.
     * @param mixed $value Stored text or optional scalar value.
     * @return string HTML-safe text.
     */
    private static function presentationText(mixed $value): string
    {
        return is_string($value) || is_int($value)
            ? htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
    }

    /**
     * Preserve the route strategy of native and historical presentation callers.
     * @param string $view Target component view.
     * @param array $parameters Validated route parameters.
     * @param bool $native True for callers already using the native route helper.
     * @return string Routed component URL.
     */
    private static function presentationRoute(string $view, array $parameters, bool $native): string
    {
        return $native ? SiteRouteHelper::view($view, $parameters)
            : RouteHelper::getSportsmanagementRoute($view, $parameters);
    }

	static $roundid = 0;
	static $project = array();
	static $teams = array();


	/**
	 * sportsmanagementHelperHtml::showEventsContainerInResults()
	 * 
	 * @param mixed $matchInfo
	 * @param mixed $projectevents
	 * @param mixed $matchevents
	 * @param mixed $substitutions
	 * @param mixed $config
	 * @param mixed $project
	 * @return
	 */
	public static function showEventsContainerInResults($matchInfo = array(), $projectevents = array(), $matchevents = array(), $substitutions = null, $config = array(), $project = array())
	{
		$output = '';
		$result = '';

		if ($config['use_tabs_events']) {
			$iPanel = 1;
			$selector = 'teamplan' . $matchInfo->id;
			$output .= HTMLHelper::_('bootstrap.startTabSet', $selector, array('active' => 'panel-' . $matchInfo->id . '-' . $iPanel));

			/** Size of the event icons in the tabs (when used) */
			$width = 20;
			$height = 20;
			$type = 4;

			/** Never show event text or icon for each event list item (info already available in tab) */
			$showEventInfo = 0;

			$cnt = 0;

			foreach ($projectevents as $event) {
				/** Display only tabs with events */
				foreach ($matchevents as $me) {
					$cnt = 0;

					if ($me->event_type_id == $event->id) {
						$cnt++;
						break;
					}
				}

				if ($cnt == 0) {
					continue;
				}

				if ($config['show_events_with_icons'] == 1) {
					/** Event icon as thumbnail on the tab (a placeholder icon is used when the icon does not exist) */
					$imgTitle = Text::_($event->name);
					$tab_content = SportsManagementHelper::getPictureThumb($event->icon, $imgTitle, $width, $height, $type);
				} else {
					$tab_content = Text::_($event->name);
				}

				$output .= HTMLHelper::_('bootstrap.addTab', $selector, 'panel-' . $matchInfo->id . '-' . $iPanel++, $tab_content);
				$output .= '<table class="matchreport" border="0">';
				$output .= '<tr>';

				/** Home team events */
				$output .= '<td class="list">';
				$output .= '<ul class="list-inline">';

				foreach ($matchevents as $me) {
					$output .= self::_formatEventContainerInResults($me, $event, $matchInfo->projectteam1_id, $showEventInfo, $config);
				}

				$output .= '</ul>';
				$output .= '</td>';

				/** Away team events */
				$output .= '<td class="list">';
				$output .= '<ul class="list-inline">';

				foreach ($matchevents as $me) {
					$output .= self::_formatEventContainerInResults($me, $event, $matchInfo->projectteam2_id, $showEventInfo, $config);
				}

				$output .= '</ul>';
				$output .= '</td>';
				$output .= '</tr>';
				$output .= '</table>';
				$output .= HTMLHelper::_('bootstrap.endTab');
			}

			if (!empty($substitutions)) {
				if ($config['show_events_with_icons']) {
					/** Event icon as thumbnail on the tab (a placeholder icon is used when the icon does not exist) */
					$imgTitle = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION');
					$pic_tab = 'images/com_sportsmanagement/database/events/' . $project->fs_sport_type_name . '/change.png';
					$tab_content = SportsManagementHelper::getPictureThumb($pic_tab, $imgTitle, $width, $height, $type);
				} else {
					$tab_content = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION');
				}

				$pic_time = Uri::root() . 'images/com_sportsmanagement/database/events/' . $project->fs_sport_type_name . '/playtime.gif';
				$pic_out = Uri::root() . 'images/com_sportsmanagement/database/events/' . $project->fs_sport_type_name . '/out.png';
				$pic_in = Uri::root() . 'images/com_sportsmanagement/database/events/' . $project->fs_sport_type_name . '/in.png';
				$imgTime = HTMLHelper::image($pic_time, Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_MINUTE'), array(' title' => Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_MINUTE')));
				$imgOut = HTMLHelper::image($pic_out, Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_WENT_OUT'), array(' title' => Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_WENT_OUT')));
				$imgIn = HTMLHelper::image($pic_in, Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_CAME_IN'), array(' title' => Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_CAME_IN')));

				$output .= HTMLHelper::_('bootstrap.addTab', $selector, 'panel-' . $matchInfo->id . '-' . $iPanel++, $tab_content);
				$output .= '<table class="matchreport" border="0">';
				$output .= '<tr>';
				$output .= '<td class="list">';
				$output .= '<ul class="list-inline">';

				foreach ($substitutions as $subs) {
					$output .= self::_formatSubstitutionContainerInResults($subs, $matchInfo->projectteam1_id, $imgTime, $imgOut, $imgIn, $config);
				}

				$output .= '</ul>';
				$output .= '</td>';
				$output .= '<td class="list">';
				$output .= '<ul class="list-inline">';

				foreach ($substitutions as $subs) {
					$output .= self::_formatSubstitutionContainerInResults($subs, $matchInfo->projectteam2_id, $imgTime, $imgOut, $imgIn, $config);
				}

				$output .= '</ul>';
				$output .= '</td>';
				$output .= '</tr>';
				$output .= '</table>';
				$output .= HTMLHelper::_('bootstrap.endTab');
			}

			$output .= HTMLHelper::_('bootstrap.endTabSet');
		} else {
			$showEventInfo = ($config['show_events_with_icons'] == 1) ? 1 : 2;
			$output .= '<table class="matchreport" border="0">';
			$output .= '<tr>';

			/** Home team events */
			$output .= '<td class="list-left">';
			$output .= '<ul class="list-inline">';

			foreach ((array) $matchevents as $me) {
				if ($me->ptid == $matchInfo->projectteam1_id) {
					$output .= self::_formatEventContainerInResults($me, $projectevents[$me->event_type_id], $matchInfo->projectteam1_id, $showEventInfo, $config);
				}
			}

			$output .= '</ul>';
			$output .= '</td>';

			/** Away team events */
			$output .= '<td class="list-right">';
			$output .= '<ul class="list-inline">';

			foreach ($matchevents as $me) {
				if ($me->ptid == $matchInfo->projectteam2_id) {
					$output .= self::_formatEventContainerInResults($me, $projectevents[$me->event_type_id], $matchInfo->projectteam2_id, $showEventInfo, $config);
				}
			}

			$output .= '</ul>';
			$output .= '</td>';
			$output .= '</tr>';
			$output .= '</table>';
		}

		return $output;
	}



	/**
	 * sportsmanagementHelperHtml::_formatEventContainerInResults()
	 * 
	 * @param mixed $matchevent
	 * @param mixed $event
	 * @param mixed $projectteamId
	 * @param mixed $showEventInfo
	 * @return
	 */
	public static function _formatEventContainerInResults($matchevent, $event, $projectteamId, $showEventInfo, $config)
	{
		/**
		 *      Meaning of $showEventInfo:
		 * 		0 : do not show event as text or as icon in a list item
		 * 		1 : show event as icon in a list item (before the time)
		 * 		2 : show event as text in a list item (after the time)
		 */
		$output = '';

		if ($matchevent->event_type_id == $event->id && $matchevent->ptid == $projectteamId) {
			$output .= '<li class="list-inline-item">';

			if ($showEventInfo == 1) {
				/** Size of the event icons in the tabs */
				$width = 20;
				$height = 20;
				$type = 4;
				$imgTitle = Text::_($event->name);
				$icon = SportsManagementHelper::getPictureThumb($event->icon, $imgTitle, $width, $height, $type);

				$output .= $icon;
			}

			$event_minute = str_pad($matchevent->event_time, 2, '0', STR_PAD_LEFT);

			if ($config['show_event_minute'] && $matchevent->event_time > 0) {
				$output .= '<b>' . $event_minute . '\'</b> ';
			}

			if ($showEventInfo == 2) {
				$output .= Text::_($event->name) . ' ';
			}

			if (strlen($matchevent->firstname1 . $matchevent->lastname1) > 0) {
				$output .= SportsManagementHelper::formatName(null, $matchevent->firstname1, $matchevent->nickname1, $matchevent->lastname1, $config["name_format"]);
			} else {
				$output .= Text::_('COM_SPORTSMANAGEMENT_UNKNOWN_PERSON');
			}

			/** Only show event sum and match notice when set to on in template cofig */
			if ($config['show_event_sum'] || $config['show_event_notice'] == 1) {
				if (($config['show_event_sum'] && $matchevent->event_sum > 0) || ($config['show_event_notice'] && strlen($matchevent->notice) > 0)) {
					$output .= ' (';

					if ($config['show_event_sum'] && $matchevent->event_sum > 0) {
						$output .= $matchevent->event_sum;
					}

					if (($config['show_event_sum'] && $matchevent->event_sum > 0) && ($config['show_event_notice'] && strlen($matchevent->notice) > 0)) {
						$output .= ' | ';
					}

					if ($config['show_event_notice'] && strlen($matchevent->notice) > 0) {
						$output .= $matchevent->notice;
					}

					$output .= ')';
				}
			}

			$output .= '</li>';
		}

		return $output;
	}


	/**
	 * sportsmanagementHelperHtml::_formatSubstitutionContainerInResults()
	 * 
	 * @param mixed $subs
	 * @param mixed $projectteamId
	 * @param mixed $imgTime
	 * @param mixed $imgOut
	 * @param mixed $imgIn
	 * @return
	 */
	public static function _formatSubstitutionContainerInResults($subs, $projectteamId, $imgTime, $imgOut, $imgIn, $config)
	{
		$output = '';

		if ($subs->ptid == $projectteamId) {
			$output .= '<li class="list-inline-item">';
			$output .= '&nbsp;' . $subs->in_out_time . '. ' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_MINUTE');
			$output .= '<br />';
			$output .= $imgOut;
			$output .= '&nbsp;' . SportsManagementHelper::formatName(null, $subs->out_firstname, $subs->out_nickname, $subs->out_lastname, $config["name_format"]);
			$output .= '&nbsp;(' . Text::_($subs->out_position) . ')';
			$output .= '<br />';
			$output .= $imgIn;
			$output .= '&nbsp;' . SportsManagementHelper::formatName(null, $subs->firstname, $subs->nickname, $subs->lastname, $config["name_format"]);
			$output .= '&nbsp;(' . Text::_($subs->in_position) . ')';
			$output .= '<br /><br />';
			$output .= '</li>';
		}

		return $output;
	}

	/**
	 * sportsmanagementHelperHtml::getBootstrapModalImage()
	 *
	 * @param   string  $target
	 * @param   string  $picture
	 * @param   string  $text
	 * @param   string  $pictureheight
	 * @param   string  $url
	 * @param   string  $width
	 * @param   string  $height
	 * @param   int $use_jquery_modal
	 * @return
	 */
	public static function getBootstrapModalImage($target = '', $picture = '', $text = '', $pictureheight = '20', $url = '', $width = '100', $height = '200', $use_jquery_modal = 0, $schemaorg = "itemprop", $schemaorgvalue = "logo")
	{
		$app = self::siteApplication();
		$jinput = $app->getInput();

		switch ($use_jquery_modal) {
			case 2:
				if ($url) {
					$modaltext = '<a class="jcepopup" title="' . $text . '" href="' . $url . '" data-mediabox-width="" data-mediabox-height="" target="" data-mediabox-title="' . $text . '"><img ' . $schemaorg . '="' . $schemaorgvalue . '" src="' . $picture . '" alt="' . $text . '" style="width: auto;height: ' . $pictureheight . 'px" />';
				}

				if (!$url) {
					$modaltext = '<a class="jcepopup jcemediabox-image" title="' . $text . '" href="' . $picture . '" data-mediabox="1" data-mediabox-title="' . $text . '"><img ' . $schemaorg . '="' . $schemaorgvalue . '" src="' . $picture . '" alt="' . $text . '" style="width: auto;height: ' . $pictureheight . 'px" />';
				}

				$modaltext .= '</a>';
				break;
			case 1:
				if ($url) {
					$modaltext = '<a id="' . $target . '" href="' . $url . '" class=""';
					$modaltext .= ' target="SingleSecondaryWindowName"';
					$modaltext .= ' onclick="openRequestedSinglePopup(this.href,' . $width . ',' . $height . '); return false;"';
					$modaltext .= ' title="' . $text . '"';
					$modaltext .= '>';
					$modaltext .= '<img ' . $schemaorg . '="' . $schemaorgvalue . '" src="' . $picture . '" alt="' . $text . '" style="width: auto;height: ' . $pictureheight . 'px" />';
					$modaltext .= '</a>';
				}

				if (!$url) {
					$modaltext = '<a id="' . $target . '" href="' . $picture . '" class=""';
					$modaltext .= ' target="SingleSecondaryWindowName"';
					$modaltext .= ' onclick="openRequestedSinglePopup(this.href,' . $width . ',' . $height . '); return false;"';
					$modaltext .= ' title="' . $text . '"';
					$modaltext .= '>';
					$modaltext .= '<img ' . $schemaorg . '="' . $schemaorgvalue . '" src="' . $picture . '" alt="' . $text . '" style="width: auto;height: ' . $pictureheight . 'px" />';
					$modaltext .= '</a>';
				}
				break;
			case 0:
					$modaltext = '<a href="#' . $target . '" title="' . $text . '" data-bs-toggle="modal" >';
				//$modaltext .= '<img src="' . $picture . '" alt="' . $text . '" width="' . $pictureheight . '" />';
				$modaltext .= '<img ' . $schemaorg . '="' . $schemaorgvalue . '" src="' . $picture . '" alt="' . $text . '" style="width: auto;height: ' . $pictureheight . 'px" />';
				$modaltext .= '</a>';

				if (!$url) {
					$url = $picture;
				}

					$modaltext .= HTMLHelper::_(
					'bootstrap.renderModal',
					$target,
					array(
						'title' => $text,
						'url' => $url,
						'height' => $height,
						'width' => $width,
						'footer' => '<button type="button" class="btn btn-default" data-bs-dismiss="modal">' . Text::_('JCANCEL') . '</button>'
					)
				);
				break;
		}

		return $modaltext;
	}

	/**
	 * Return formated match time
	 *
	 * @param   object  $game
	 * @param   array   $config
	 * @param   array   $overallconfig
	 * @param   object  $project
	 *
	 * @return string html
	 */
	public static function showMatchTime(&$game, &$config, &$overallconfig, &$project)
	{
		/** Overallconfig could be deleted here and replaced below by config as both array were merged in view.html.php */
		$output = '';

		if (!isset($overallconfig['time_format'])) {
			$overallconfig['time_format'] = 'H:i';
		}

		$timeSuffix = Text::_('COM_SPORTSMANAGEMENT_GLOBAL_CLOCK');

		if ($timeSuffix == 'COM_SPORTSMANAGEMENT_GLOBAL_CLOCK') {
			$timeSuffix = '%1$s&nbsp;h';
		}

		if (strtotime($game->match_date)) {
			$matchTime = HTMLHelper::date($game->match_date, $overallconfig['time_format'], 'UTC');

			if ($config['show_time_suffix'] == 1) {
				$output .= sprintf($timeSuffix, $matchTime);
			} else {
				$output .= $matchTime;
			}

			$config['mark_now_playing'] = (isset($config['mark_now_playing'])) ? $config['mark_now_playing'] : 0;

			if ($config['mark_now_playing']) {
				$thistime = time();
				$time_to_ellapse = ($project->halftime * ($project->game_parts - 1)) + $project->game_regular_time;

				if ($project->allow_add_time == 1 && ($game->team1_result == $game->team2_result)) {
					$time_to_ellapse += $project->add_time;
				}

				$time_to_ellapse = $time_to_ellapse * 60;
				$mydate = preg_split("/-| |:/", $game->match_date);
				$match_stamp = mktime($mydate[3], $mydate[4], $mydate[5], $mydate[1], $mydate[2], $mydate[0]);

				if ($thistime >= $match_stamp && $match_stamp + $time_to_ellapse >= $thistime) {
					$match_begin = $output . ' ';
					$title = str_replace('%STARTTIME%', $match_begin, trim(htmlspecialchars($config['mark_now_playing_alt_text'])));
					$title = str_replace('%ACTUALTIME%', self::mark_now_playing($thistime, $match_stamp, $config, $project), $title);
					$styletext = '';

					if (isset($config['mark_now_playing_blink']) && $config['mark_now_playing_blink']) {
						$styletext = ' style="text-decoration:blink"';
					}

					$output = '<b><i><acronym title="' . $title . '"' . $styletext . '>';
					$output .= Text::_($config['mark_now_playing_text']);
					$output .= '</acronym></i></b>';
				}
			}
		} else {
			$matchTime = '--&nbsp;:&nbsp;--';

			if ($config['show_time_suffix']) {
				$output .= sprintf($timeSuffix, $matchTime);
			} else {
				$output .= $matchTime;
			}
		}

		return $output;
	}

	/**
	 * mark currently playing game
	 *
	 * @param   int     $thistime
	 * @param   int     $match_stamp
	 * @param   array   $config
	 * @param   object  $project
	 *
	 * @return string
	 */
	public static function mark_now_playing($thistime , $match_stamp, &$config, &$project)
	{
		$whichpart = 1;
		$gone_since_begin = intval(($thistime - $match_stamp) / 60);
		$parts_time = intval($project->game_regular_time / $project->game_parts);

		if ($project->allow_add_time) {
			$overtime = 1;
		} else {
			$overtime = 0;
		}

		$temptext = Text::_('COM_SPORTSMANAGEMENT_RESULTS_LIVE_WRONG');

		for ($temp_count = 1; $temp_count <= $project->game_parts + $overtime; $temp_count++) {
			$this_part_start = (($temp_count - 1) * ($project->halftime + $parts_time));
			$this_part_end = $this_part_start + $parts_time;
			$next_part_start = $this_part_end + $project->halftime;

			if ($gone_since_begin >= $this_part_start && $gone_since_begin <= $this_part_end) {
				$temptext = str_replace('%PART%', $temp_count, trim(htmlspecialchars($config['mark_now_playing_alt_actual_time'])));
				$temptext = str_replace('%MINUTE%', ($gone_since_begin + 1 - ($temp_count - 1) * $project->halftime), $temptext);
				break;
			} elseif ($gone_since_begin > $this_part_end && $gone_since_begin < $next_part_start) {
				$temptext = str_replace('%PART%', $temp_count, trim(htmlspecialchars($config['mark_now_playing_alt_actual_break'])));
				break;
			}
		}

		return $temptext;
	}

	/**
	 * sportsmanagementHelperHtml::showDivisonRemark()
	 *
	 * @param   mixed    $hometeam
	 * @param   mixed    $guestteam
	 * @param   mixed    $config
	 * @param   mixed    $division_id Division ID or route slug.
     * @param   object|null $projectContext Explicit match project context.
     * @param   bool $nativeRouting Use the native route helper.
	 * @return string
	 */
	public static function showDivisonRemark(&$hometeam, &$guestteam, &$config, $division_id = 0, ?object $projectContext = null, bool $nativeRouting = false)
	{
        $app = self::siteApplication();
        $projectId = self::presentationProjectId($app, $projectContext);
        $divisionId = MatchPresentationReader::id($division_id, true);
        $division = $projectId > 0 && $divisionId > 0
            ? MatchPresentationReader::forApplication($app)->division($projectId, $divisionId) : null;

        // Both teams represent the same match division. Never swap references
        // or assign a foreign/missing division to the existing team records.
        foreach ([$hometeam, $guestteam] as $team) {
            $team->division_id = $division ? $divisionId : 0;
            $team->division_slug = $division ? MatchPresentationReader::slug($divisionId, $division->alias ?? null) : '0:';
            $team->division_name = $division->name ?? '';
            $team->division_shortname = $division->shortname ?? '';
        }
        if (!$division) {
            return '&nbsp;';
        }

        $config['spacer'] = $config['spacer'] ?? '/';
        $label = self::presentationText(
            ($config['show_division_name'] ?? 'name') === 'shortname'
                ? $hometeam->division_shortname : $hometeam->division_name
        );

        if (empty($config['show_division_link'])) {
            return $label;
        }

        $projectSlug = self::presentationProjectSlug($projectId, $projectContext->slug ?? null);
        $context = $projectContext ?? self::$project;
        $roundSlug = is_object($context) && MatchPresentationReader::id($context->id ?? $context->slug ?? null, true) === $projectId
            ? $context->round_slug ?? 0 : 0;
        $link = self::presentationRoute('ranking', [
            'cfg_which_database' => SiteModelFactory::requestDatabaseMode($app),
            's' => $app->getInput()->getInt('s', 0),
            'p' => $projectSlug,
            'type' => 0,
            'r' => MatchPresentationReader::id($roundSlug, true) > 0 ? $roundSlug : 0,
            'from' => 0,
            'to' => 0,
            'division' => $hometeam->division_slug,
        ], $nativeRouting);

        return HTMLHelper::link($link, $label);
	}

	/**
	 * Shows matchday title
	 *
	 * @param   string  $title
	 * @param   int     $current_round
	 * @param   array   $config
	 * @param   int     $mode
	 *
	 * @return string html
	 */
	public static function showMatchdaysTitle($title, $current_round, &$config, $mode = 0)
	{
        $app = self::siteApplication();
        $projectId = self::presentationProjectId($app);
        $roundId = MatchPresentationReader::id($current_round, true);
        echo ($title != '') ? $title . ' - ' : $title;

        if ($roundId > 0) {
            if ($projectId <= 0) {
                return;
            }

            $reader = MatchPresentationReader::forApplication($app);
            $round = $reader->round($projectId, $roundId);
            if (!$round) {
                return;
            }

            $roundName = self::presentationText($round->name ?? '');
            if (($config['type_section_heading'] ?? 0) == 1 && $roundName !== '') {
                if ($mode == 1) {
                    $project = $reader->project($projectId);
                    $link = RouteHelper::getSportsmanagementRoute('ranking', [
                        'cfg_which_database' => SiteModelFactory::requestDatabaseMode($app),
                        's' => $app->getInput()->getInt('s', 0),
                        'p' => MatchPresentationReader::slug($projectId, $project->alias ?? null),
                        'type' => 0,
                        'r' => MatchPresentationReader::slug($roundId, $round->alias ?? null),
                        'from' => 0,
                        'to' => 0,
                        'division' => 0,
                    ]);
                    echo HTMLHelper::link($link, $roundName);
                } else {
                    echo $roundName;
                }
            } else {
                echo ' - ' . $roundId . '. ' . Text::_('COM_SPORTSMANAGEMENT_RESULTS_MATCHDAY') . '&nbsp;';
            }

            if (($config['show_rounds_dates'] ?? 0) == 1) {
                $first = $round->round_date_first ?? '';
                $last = $round->round_date_last ?? '';
                $dates = [];
                if (is_string($first) && $first !== '' && !str_contains($first, '0000-00-00')) {
                    $dates[] = HTMLHelper::date($first, 'COM_SPORTSMANAGEMENT_GLOBAL_CALENDAR_DATE');
                }
                if (is_string($last) && $last !== '' && $last !== $first && !str_contains($last, '0000-00-00')) {
                    $dates[] = HTMLHelper::date($last, 'COM_SPORTSMANAGEMENT_GLOBAL_CALENDAR_DATE');
                }
                echo $dates !== [] ? ' (' . implode(' - ', $dates) . ')' : '';
            }
        }

        $showDebug = \defined('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO')
            ? (bool) \constant('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO')
            : (bool) ComponentHelper::getParams('com_sportsmanagement')->get('show_debug_info', 0);
        if ($showDebug) {
            SportsManagementHelper::setDebugInfoText(
                __METHOD__, __FUNCTION__, __CLASS__, __LINE__,
                'Project ' . $projectId . ', round ' . $roundId
            );
        }
	}

	/**
	 * Render the historical round selector through the native navigation service.
	 * Derives project and season from the active site request when an older
	 * caller has not provided the helper's project context.
	 * @param mixed $form Whether navigation targets the results edit form.
	 * @param mixed $cfg_which_database SportsManagement database selector.
	 * @param mixed $s Selected season identifier.
	 * @return string Routed matchday select list, or empty without a project.
	 */
	public static function getRoundSelectNavigation($form, $cfg_which_database = 0, $s = 0)
	{
		$input = self::siteApplication()->getInput();
		$projectId = $input->getInt('p', 0);
		if ($projectId <= 0 && is_object(self::$project)) {
			$projectId = (int) (self::$project->id ?? 0);
		}
		$project = is_object(self::$project) && (int) (self::$project->id ?? 0) === $projectId
			? self::$project
			: (object) [
				'id' => $projectId,
				'season_id' => $input->getInt('s', 0),
				'current_round' => $input->getInt('r', 0),
			];

		return RoundPaginationHelper::selectNavigation(
			$project,
			(int) $cfg_which_database === 1 ? 1 : 0,
			(int) $s > 0 ? (int) $s : (int) ($project->season_id ?? 0),
			$input->getCmd('layout', $form ? 'form' : '')
		);
	}

	/**
	 * sportsmanagementHelperHtml::showMatchPlayground()
	 *
	 * @param   mixed  $game
	 * @param   mixed  $config
     * @param object|null $projectContext Explicit project context.
     * @param bool $nativeRouting Use the native route helper.
	 * @return mixed
	 */
	public static function showMatchPlayground(&$game, $config = array(), ?object $projectContext = null, bool $nativeRouting = false)
	{
        $show = !empty($config['show_playground']);
        $alert = (int) ($config['show_playground_alert'] ?? 0);
        if ((!$show && !$alert) || !isset($game->playground_id)) {
            return;
        }

        $app = self::siteApplication();
        $rawProject = $game->project_id ?? $game->project_slug ?? null;
        $projectId = $rawProject === null
            ? self::presentationProjectId($app, $projectContext) : MatchPresentationReader::id($rawProject, true);
        $teamId = MatchPresentationReader::id($game->projectteam1_id ?? null);
        $playgroundId = MatchPresentationReader::id($game->playground_id);
        if (!$playgroundId && $game->playground_id !== 0 && $game->playground_id !== ''
            && !(is_string($game->playground_id) && preg_match('/^0{1,64}$/D', $game->playground_id))) {
            return '';
        }
        $reader = MatchPresentationReader::forApplication($app);

        // Query the project-owned assignment only when a fallback or venue
        // change indicator is required, never a cross-database static cache.
        $standard = (!$playgroundId || $alert) ? $reader->standardPlayground($projectId, $teamId) : 0;
        if ($playgroundId <= 0) {
            $playgroundId = $standard;
            $game->playground_id = $playgroundId;
        }

        if (!$show && $standard === $playgroundId) {
            echo '-';
            return '';
        }
        $venue = $reader->playground($playgroundId);
        if (!$venue) {
            return '';
        }

        $changed = $standard > 0 && $standard !== $playgroundId;
        $title = Text::_($changed && $alert === 1
            ? 'COM_SPORTSMANAGEMENT_PLAYGROUND_NEWS' : 'COM_SPORTSMANAGEMENT_PLAYGROUND_MATCH');
        $tip = implode('<br />', [
            self::presentationText($venue->name ?? ''),
            self::presentationText($venue->address ?? ''),
            trim(self::presentationText($venue->zipcode ?? '') . ' ' . self::presentationText($venue->city ?? '')),
        ]);
        $label = self::presentationText(($config['show_playground_name'] ?? 'name') === 'name'
            ? ($venue->name ?? '') : ($venue->short_name ?? ''));
        if ($changed && $alert === 1) {
            $label = '<b style="color:red; ">' . $label . '</b>';
        }
        $prefix = $changed && $alert === 2
            ? '<b style="color:red; ">' . self::presentationText(Text::_('COM_SPORTSMANAGEMENT_PLAYGROUND_NEWS')) . ':</b> ' : '';
        $projectSlug = self::presentationProjectSlug($projectId, $game->project_slug ?? $projectContext->slug ?? null);
        $link = self::presentationRoute('playground', [
            'cfg_which_database' => SiteModelFactory::requestDatabaseMode($app),
            's' => $app->getInput()->getInt('s', 0),
            'p' => $projectSlug,
            'pgid' => MatchPresentationReader::slug($playgroundId, $venue->alias ?? null),
        ], $nativeRouting);

        echo '<span class="hasTip" title="' . self::presentationText($title . ' :: ' . $tip) . '">'
            . $prefix . HTMLHelper::link($link, $label) . '</span>';
	}

	/**
	 * return up/down image for ranking
	 *
	 * @param   object  $team      (rank)
	 * @param   object  $previous  (rank)
	 * @param   int     $ptid
	 *
	 * @return string image html code
	 */
	public static function getLastRankImg($team, $previous, $ptid, $attributes = null)
	{
		if (!isset($previous[$ptid]->rank, $team->rank)) {
			return '';
		}

		$old = $previous[$ptid]->rank;
		$current = $team->rank;
		[$icon, $symbol, $label, $state] = match (true) {
			$old === '' || $current == $old => ['fa-circle', '–', 'COM_SPORTSMANAGEMENT_RANKING_SAME', 'draw'],
			$current < $old => ['fa-angle-double-up', '↑', 'COM_SPORTSMANAGEMENT_RANKING_UP', 'won'],
			default => ['fa-angle-double-down', '↓', 'COM_SPORTSMANAGEMENT_RANKING_DOWN', 'lost'],
		};
		$title = Text::_($label);
		$attributes = is_array($attributes) ? $attributes : [];
		$attributes['title'] = $attributes['title'] ?? $title;
		$attributes['class'] = trim(($attributes['class'] ?? '') . ' ' . $state);
		$params = ComponentHelper::getParams('com_sportsmanagement');
		if ($params->get('use_fontawesome')) {
			// Preserve the historical echo convention used by legacy layouts.
			$attributes['class'] .= ' fa fa-lg ' . $icon;
			$attributes['aria-hidden'] = 'true';
			echo '<i' . self::rankIndicatorAttributes($attributes) . '></i>';
			return;
		}

		$attributes['role'] = 'img';
		$attributes['aria-label'] = $title;
		return '<span' . self::rankIndicatorAttributes($attributes) . '>' . $symbol . '</span>';
	}

	/**
	 * Escape supported presentation attributes for a ranking indicator.
	 * @param array $attributes HTML presentation attributes.
	 * @return string Safe attribute markup.
	 */
	private static function rankIndicatorAttributes(array $attributes): string
	{
		$html = '';
		foreach ($attributes as $name => $value) {
			if (!is_scalar($value) || !preg_match('/^(?:class|title|role|id|aria-[a-z-]+|data-[a-z0-9-]+)$/D', (string) $name)) {
				continue;
			}
			$html .= ' ' . $name . '="' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}
		return $html;
	}

	/**
	 * sportsmanagementHelperHtml::printColumnHeadingSortAllTimeRanking()
	 *
	 * @param   mixed   $columnTitle
	 * @param   mixed   $paramName
	 * @param   mixed   $config
	 * @param   string  $default
	 *
	 * @return void
	 */
	public static function printColumnHeadingSortAllTimeRanking($columnTitle, $paramName, $config = null, $default = "DESC")
	{
		// Reference global application object
		$app = self::siteApplication();
		$jinput = $app->getInput();

		$output = "";
		$img = '';

		if ($config == null || !empty($config['column_sorting'])) {
			$params = array(
				"option" => "com_sportsmanagement",
				"view" => "rankingalltime"
			);
			$params["cfg_which_database"] = $jinput->get('cfg_which_database', 0, 'INT');
			$params["l"] = $jinput->get('l', 0, 'INT');
			$params["points"] = $jinput->get('points', '3,1,0', 'STR');
			$params["type"] = self::siteApplication()->getInput()->getInt("type", 0);

			// $params["order"] = $jinput->get('order', '', 'STR');
			// $params["dir"] = $jinput->get('dir', 'DESC', 'STR');
			if ($jinput->get('order', '', 'STR') == $paramName) {
				$params["order"] = $paramName;
				$params["dir"] = (self::siteApplication()->getInput()->getCmd('dir', '') == 'ASC') ? 'DESC' : 'ASC';
				$ascending = $jinput->getCmd('dir', '') === 'ASC';
				$img = '<span class="ms-1" aria-hidden="true">' . ($ascending ? '↑' : '↓') . '</span>';
			} else {
				$params["order"] = $paramName;
				$params["dir"] = $default;
			}

			$params["s"] = $jinput->get('s');
			$params["p"] = $jinput->get('p');
            $params["Itemid"] = $jinput->get('Itemid');

			$query = Uri::buildQuery($params);
			echo HTMLHelper::link(
				Route::_("index.php?" . $query), Text::_($columnTitle),
				array("class" => "jl_rankingheader")
			) . $img;
		} else {
			echo Text::_($columnTitle);
		}
	}

	/**
	 * sportsmanagementHelperHtml::printColumnHeadingSort()
	 *
	 * @param   mixed   $columnTitle
	 * @param   mixed   $paramName
	 * @param   mixed   $config
	 * @param   string  $default
	 *
	 * @return void
	 */
	public static function printColumnHeadingSort($columnTitle, $paramName, $config = null, $default = "DESC", $paramconfig = null)
	{
		// Reference global application object
		$app = self::siteApplication();
		$jinput = $app->getInput();

		$output = "";
		$img = '';

		if ($config == null || $config['column_sorting']) {
			$params = array(
				"option" => "com_sportsmanagement",
				"view" => "ranking"
			);
			$params["cfg_which_database"] = $jinput->get('cfg_which_database', 0, 'INT');

			$params['s'] = $jinput->get('s', 0, 'INT');

			if (isset($paramconfig['p'])) {
				$params['p'] = $paramconfig['p'];
			} else {
				$params['p'] = $jinput->get('p', '0', 'STR');
			}

			$params['type'] = $jinput->get('type', '0', 'STR');

			if (isset($paramconfig['r'])) {
				$params['r'] = $paramconfig['r'];
			} else {
				$params['r'] = $jinput->get('r', '0', 'STR');
			}

			if (isset($paramconfig['from'])) {
				$params['from'] = $paramconfig['from'];
			} else {
				$params['from'] = $jinput->get('from', '0', 'STR');
			}

			if (isset($paramconfig['to'])) {
				$params['to'] = $paramconfig['to'];
			} else {
				$params['to'] = $jinput->get('to', '0', 'STR');
			}

			$params['division'] = $jinput->get('division', '0', 'STR');

			if ($jinput->get('order', '', 'STR') == $paramName) {
				$params["order"] = $paramName;
				$params["dir"] = (self::siteApplication()->getInput()->getCmd('dir', '') == 'ASC') ? 'DESC' : 'ASC';
				$ascending = $jinput->getCmd('dir', '') === 'ASC';
				$img = '<span class="ms-1" aria-hidden="true">' . ($ascending ? '↑' : '↓') . '</span>';
			} else {
				$params["order"] = $paramName;
				$params["dir"] = $default;
			}

			$query = Uri::buildQuery($params);
			echo HTMLHelper::link(
				Route::_("index.php?" . $query), Text::_($columnTitle),
				array("class" => "jl_rankingheader")
			) . $img;
		} else {
			echo Text::_($columnTitle);
		}
	}

	/**
	 * sportsmanagementHelperHtml::nextLastPages()
	 *
	 * @param   mixed    $url
	 * @param   mixed    $text
	 * @param   mixed    $maxentries
	 * @param   integer  $limitstart
	 * @param   integer  $limit
	 *
	 * @return void
	 */
	public static function nextLastPages($url, $text, $maxentries, $limitstart = 0, $limit = 10)
	{
		$latestlimitstart = 0;

		if (intval($limitstart - $limit) > 0) {
			$latestlimitstart = intval($limitstart - $limit);
		}

		$nextlimitstart = 0;

		if (($limitstart + $limit) < $maxentries) {
			$nextlimitstart = $limitstart + $limit;
		}

		$lastlimitstart = ($maxentries - ($maxentries % $limit));

		if (($maxentries % $limit) == 0) {
			$lastlimitstart = ($maxentries - ($maxentries % $limit) - $limit);
		}

		echo '<center>';
		echo '<table style="width: 50%; align: center;" cellspacing="0" cellpadding="0" border="0">';
		echo '<tr>';
		echo '<td style="width: 10%; text-align: left;" nowrap="nowrap">';

		if ($limitstart > 0) {
			$query = Uri::buildQuery(
				array(
					"limit" => $limit,
					"limitstart" => 0
				)
			);
			echo HTMLHelper::link($url . $query, '&lt;&lt;&lt;');
			echo '&nbsp;&nbsp;&nbsp';
			$query = Uri::buildQuery(
				array(
					"limit" => $limit,
					"limitstart" => $latestlimitstart
				)
			);
			echo HTMLHelper::link($url . $query, '&lt;&lt;');
			echo '&nbsp;&nbsp;&nbsp;';
		}

		echo '</td>';
		echo '<td style="text-align: center;" nowrap="nowrap">';
		$players_to = $maxentries;

		if (($limitstart + $limit) < $maxentries) {
			$players_to = ($limitstart + $limit);
		}

		echo sprintf($text, $maxentries, ($limitstart + 1) . ' - ' . $players_to);
		echo '</td>';
		echo '<td style="width: 10%; text-align: right;" nowrap="nowrap">';

		if ($nextlimitstart > 0) {
			echo '&nbsp;&nbsp;&nbsp;';
			$query = Uri::buildQuery(
				array(
					"limit" => $limit,
					"limitstart" => $nextlimitstart
				)
			);
			echo HTMLHelper::link($url . $query, '&gt;&gt;');
			echo '&nbsp;&nbsp;&nbsp';
			$query = Uri::buildQuery(
				array(
					"limit" => $limit,
					"limitstart" => $lastlimitstart
				)
			);
			echo HTMLHelper::link($url . $query, '&gt;&gt;&gt;');
		}

		echo '</td>';
		echo '</tr>';
		echo '</table>';
		echo '</center>';
	}

	/**
	 * return thumb up/down image as link with score as title
	 *
	 * @param   object  $game
	 * @param   int     $projectteam_id
	 * @param   array attributes
	 *
	 * @return string linked image html code
	 */
	public function getThumbScore($game, $projectteam_id, $attributes = null)
	{
		if (!$img = self::getThumbUpDownImg($game, $projectteam_id, $attributes)) {
			return false;
		}

		$url = SiteRouteHelper::view('matchreport', ['p' => $game->project_slug, 'mid' => $game->slug]);

		return HTMLHelper::link($url, $img);
	}

	/**
	 * return thumb up/down image url if team won/loss
	 *
	 * @param   object  $game
	 * @param   int     $projectteam_id
	 * @param   array attributes
	 *
	 * @return string image html code
	 */
	public static function getThumbUpDownImg($game, $projectteam_id, $attributes = null)
	{
		$params = ComponentHelper::getParams('com_sportsmanagement');
		$usefontawesome = $params->get('use_fontawesome');
		$res = SportsManagementHelper::getTeamMatchResult($game, $projectteam_id);

		if ($res === false) {
			return false;
		}

		$icons = [
			-1 => ['fa-thumbs-down', 'lost', Text::_('COM_SPORTSMANAGEMENT_LOST'), 'red'],
			0 => ['fa-handshake-o', 'draw', Text::_('COM_SPORTSMANAGEMENT_DRAW'), 'yellow'],
			1 => ['fa-thumbs-up', 'won', Text::_('COM_SPORTSMANAGEMENT_WON'), 'green']
		];

		$icon = $icons[$res][0];
		$alt = $icons[$res][2];
		$title = $alt;

		// Joomla 5/6 always renders the vector icon path; the legacy bitmap branch
		// was only needed before Joomla 4.
		$stateClass = $usefontawesome ? $icons[$res][1] : '';
		$style = $usefontawesome ? '' : ' style="color:' . htmlspecialchars($icons[$res][3], ENT_QUOTES, 'UTF-8') . '"';

		// Default title attribute, if not specified in passed attributes
		$def_attribs = array('title' => $title);
		$attributes = ($attributes) ? array_merge($def_attribs, $attributes) : $def_attribs;

		$stackClass = trim('fa-stack fa-xs ' . $stateClass);
		$faSquare = 'fa fa-square fa-stack-2x';
		$faIcon = 'fa ' . $icon . ' fa-stack-1x fa-inverse';
		$titleAttr = htmlspecialchars((string) ($attributes['title'] ?? $title), ENT_QUOTES, 'UTF-8');

		return '<span class="' . $stackClass . '"' . $style . '>'
			. '<i class="' . $faSquare . '"></i>'
			. '<i class="' . $faIcon . '" title="' . $titleAttr . '"></i>'
			. '</span>';
	}

}
