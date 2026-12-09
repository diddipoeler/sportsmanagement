<?php
/**
 * Shared match report presentation for legacy and native Joomla 5/6 views.
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy; SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\View\Matchreport;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\PersonImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchNameFormatter;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

trait MatchReportPresentationTrait
{
    /**
     * sportsmanagementViewMatchReport::showLegresult()
     *
     * @param   integer  $team
     *
     * @return
     */
    function showLegresult($team = 0)
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchResultFormatter::periods($this->match ?? null, (int) ($this->project->game_parts ?? 0), (int) $team);
    }

    /**
     * sportsmanagementViewMatchReport::showShotoutResult()
     *
     * @return
     */
    function showShotoutResult()
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchResultFormatter::extra($this->match ?? null, 'so');
    }

    /**
     * sportsmanagementViewMatchReport::showMatchresult()
     *
     * @param   mixed  $decision
     * @param   mixed  $team
     *
     * @return
     */
    function showMatchresult($decision, $team)
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchResultFormatter::score($this->match ?? null, $decision == 1, (int) $team);
    }

    /**
     * sportsmanagementViewMatchReport::showSubstitution()
     *
     * @param   mixed  $sub
     *
     * @return
     */
    function showSubstitution($sub)
    {
        $pic_time = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/playtime.gif';
        $pic_out  = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/out.png';
        $pic_in   = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/in.png';

        $result  = '<b>' . htmlspecialchars((string) ($sub->in_out_time ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '. ' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MINUTE') . '</b>';
        $result  .= '<br />';
        $outName = MatchNameFormatter::html(null, ($sub->out_firstname ?? ''), ($sub->out_nickname ?? ''), ($sub->out_lastname ?? ''), ($this->config["name_format"] ?? 0));

        if ($outName != '')
        {
            $imgTitle  = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_WENT_OUT');
            $imgTitle2 = array(' title' => $imgTitle);
            $result    .= HTMLHelper::image($pic_out, $imgTitle, $imgTitle2) . '&nbsp;';

            $isFavTeam = in_array(($sub->team_id ?? 0), explode(",", (string) ($this->project->fav_team ?? '')));

            if ((($this->config['show_player_profile_link'] ?? 0) == 1) || ((($this->config['show_player_profile_link'] ?? 0) == 2) && ($isFavTeam)))
            {
                $result .= $this->matchPlayerLink($outName, $sub->team_id ?? null, $sub->out_person_id ?? null, $this->project->id ?? null);
            }
            else
            {
                $result .= $outName;
            }

            if (!empty($sub->out_position))
            {
                $result .= '&nbsp;(' . htmlspecialchars(Text::_((string) $sub->out_position), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ')';
            }

            $result .= '<br />';
        }

        $inName = MatchNameFormatter::html(null, ($sub->firstname ?? ''), ($sub->nickname ?? ''), ($sub->lastname ?? ''), ($this->config["name_format"] ?? 0));

        if ($inName != '')
        {
            $imgTitle  = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_CAME_IN');
            $imgTitle2 = array(' title' => $imgTitle);
            $result    .= HTMLHelper::image($pic_in, $imgTitle, $imgTitle2) . '&nbsp;';

            $isFavTeam = in_array(($sub->team_id ?? 0), explode(",", (string) ($this->project->fav_team ?? '')));

            if ((($this->config['show_player_profile_link'] ?? 0) == 1) || ((($this->config['show_player_profile_link'] ?? 0) == 2) && ($isFavTeam)))
            {
                $result .= $this->matchPlayerLink($inName, $sub->team_id ?? null, $sub->person_id ?? null, $this->project->id ?? null);
            }
            else
            {
                $result .= $inName;
            }

            if (!empty($sub->in_position))
            {
                $result .= '&nbsp;(' . htmlspecialchars(Text::_((string) $sub->in_position), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ')';
            }

            $result .= '<br /><br />';
        }

        return $result;
    }

    /**
     * sportsmanagementViewMatchReport::showEvents()
     *
     * @param   integer  $eventid
     * @param   integer  $projectteamid
     *
     * @return
     */
    function showEvents($eventid = 0, $projectteamid = 0)
    {
        $result  = '';
        $txt_tab = '';

        // Make event table
        foreach (($this->matchevents ?? []) AS $me)
        {
            if ($me->event_type_id == $eventid && $me->ptid == $projectteamid)
            {
                $result .= '<dt class="list">';

                if (($this->config['show_event_minute'] ?? 0) == 1 && (is_numeric($me->event_time ?? null) && $me->event_time > 0))
                {
                    $prefix = str_pad((string) ($me->event_time ?? ''), 2, '0', STR_PAD_LEFT) . "' ";
                }
                else
                {
                    $prefix = null;
                }

                $match_player = MatchNameFormatter::html($prefix, ($me->firstname1 ?? ''), ($me->nickname1 ?? ''), ($me->lastname1 ?? ''), ($this->config["name_format"] ?? 0));

                if (($this->config['event_link_player'] ?? 0) == 1 && !empty($me->playerid))
                {
                    $match_player = $this->matchPlayerLink(
                        $match_player, $me->team_id ?? null, $me->playerid ?? null,
                        $this->project->slug ?? $this->project->id ?? null
                    );
                }

                $result .= $match_player;

                // Only show event sum and match notice when set to on in template cofig
                if (($this->config['show_event_sum'] ?? 0) == 1 || ($this->config['show_event_notice'] ?? 0) == 1)
                {
                    if ((($this->config['show_event_sum'] ?? 0) == 1 && (is_numeric($me->event_sum ?? null) && $me->event_sum > 0)) || (($this->config['show_event_notice'] ?? 0) == 1 && strlen((string) ($me->notice ?? '')) > 0))
                    {
                        $result .= ' (';

                        if (($this->config['show_event_sum'] ?? 0) == 1 && (is_numeric($me->event_sum ?? null) && $me->event_sum > 0))
                        {
                            $result .= htmlspecialchars((string) $me->event_sum, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        }

                        if ((($this->config['show_event_sum'] ?? 0) == 1 && (is_numeric($me->event_sum ?? null) && $me->event_sum > 0)) && (($this->config['show_event_notice'] ?? 0) == 1 && strlen((string) ($me->notice ?? '')) > 0))
                        {
                            $result .= ' | ';
                        }

                        if (($this->config['show_event_notice'] ?? 0) == 1 && strlen((string) ($me->notice ?? '')) > 0)
                        {
                            $result .= htmlspecialchars((string) ($me->notice ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        }

                        $result .= ')';
                    }
                }

                $result .= '</dt>';
            }
        }

        return $result;
    }

    /**
     * sportsmanagementViewMatchReport::getEventsTimes()
     *
     * @return
     */
    function getEventsTimes()
    {
        $eventstimecounter = array();

        foreach (($this->matchevents ?? []) AS $me)
        {
            $eventstimecounter[] = $me->event_time;
        }

        return $eventstimecounter;
    }

    /**
     * sportsmanagementViewMatchReport::_formatTimelineSubstitution()
     *
     * @param   mixed    $sub
     * @param   mixed    $firstname
     * @param   mixed    $nickname
     * @param   mixed    $lastname
     * @param   mixed    $out_firstname
     * @param   mixed    $out_nickname
     * @param   mixed    $out_lastname
     * @param   integer  $two_substitutions_per_minute
     *
     * @return
     */
    function _formatTimelineSubstitution($sub, $firstname, $nickname, $lastname, $out_firstname, $out_nickname, $out_lastname, $two_substitutions_per_minute = 0)
    {
        $two_substitutions_per_minute -= 1;
        $pixeltop = $two_substitutions_per_minute * 25;

        $pic_out  = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/out.png';
        $pic_in   = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/in.png';
        $pic_time = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/change.png';

        $time      = $sub->in_out_time;
        $matchtime = $this->getTimelineMatchTime();
        $time2     = \Diddipoeler\Component\SportsManagement\Site\Service\MatchTimelineFormatter::percentage($time, $matchtime);
        $tiptext   = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TIMELINE_SUBSTITUTION_MIN') . ' ';
        $tiptext   .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) $time);
        $tiptext   .= ' ::';
        $tiptext   .= self::getHtmlImageForTips($pic_in,'auto',13);
        $tiptext   .= MatchNameFormatter::html(null, $firstname, $nickname, $lastname, ($this->config["name_format"] ?? 0));
        $tiptext   .= ' <br> ';
        $tiptext   .= self::getHtmlImageForTips($pic_out,'auto',13);
        $tiptext   .= MatchNameFormatter::html(null, $out_firstname, $out_nickname, $out_lastname, ($this->config["name_format"] ?? 0));
        $result    = '';

        $result .= "\n" . '<img class="hasTip" style="position: absolute; left: ' . $time2 . '%; top: ' . $pixeltop . 'px;"';
        $result .= ' src="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($pic_time) . '" alt="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext) . '" title="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext);
        $result .= '" />';

        return $result;
    }

    /**
     * sportsmanagementViewMatchReport::getTimelineMatchTime()
     *
     * @return
     */
    function getTimelineMatchTime()
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchTimelineFormatter::duration($this->project ?? null, $this->match ?? null);
    }

    /**
     * sportsmanagementViewMatchReport::showOvertimeResult()
     *
     * @return
     */
    function showOvertimeResult()
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchResultFormatter::extra($this->match ?? null, 'ot');
    }

    /**
     * sportsmanagementViewMatchReport::getHtmlImageForTips()
     *
     * @param   mixed    $picture
     * @param   integer  $width
     * @param   integer  $height
     *
     * @return
     */
    function getHtmlImageForTips($picture, $width = 'auto', $height = 0)
    {
        return \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::image(Uri::root() . (string) $picture, (string) $width, (int) $height);
    }

    /**
     * sportsmanagementViewMatchReport::_formatTimelineEvent()
     *
     * @param   mixed    $matchEvent
     * @param   mixed    $event
     * @param   mixed    $firstname
     * @param   mixed    $nickname
     * @param   mixed    $lastname
     * @param   mixed    $picture
     * @param   integer  $two_events_per_minute
     *
     * @return
     */
    function _formatTimelineEvent($matchEvent, $event, $firstname, $nickname, $lastname, $picture, $two_events_per_minute = 0)
    {
        $result = '';

        if (empty($event->icon))
        {
            $event->icon = Uri::Base() . "media/com_sportsmanagement/jl_images/same.png";
        }

        $tiptext = \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text(Text::_((string) ($event->name ?? '')) . ' ' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MINUTE_SHORT') . ' ' . (string) ($matchEvent->event_time ?? ''));
        $tiptext .= ' ::';

        if (MatchPictureResolver::exists(JPATH_SITE, $picture))
        {
            $tiptext .= self::getHtmlImageForTips(
                $picture,
                'auto',
                (int) ($this->config['player_picture_height'] ?? 0)
            );
        }

        $tiptext .= '<br />' . MatchNameFormatter::html(null, $firstname, $nickname, $lastname, ($this->config["name_format"] ?? 0));
        $time    = \Diddipoeler\Component\SportsManagement\Site\Service\MatchTimelineFormatter::percentage($matchEvent->event_time ?? null, $this->getTimelineMatchTime());

        if ($two_events_per_minute == 1)
        {
            $result .= "\n" . '<img class="hasTip" style="position: absolute;left: ' . $time . '%; top: -25px;" src="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute((string) $event->icon) . '" alt="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext) . '" title="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext);
        }
        elseif ($two_events_per_minute == 2)
        {
            $result .= "\n" . '<img class="hasTip" style="position: absolute;left: ' . $time . '%; top: 25px;" src="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute((string) $event->icon) . '" alt="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext) . '" title="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext);
        }
        else
        {
            $result .= "\n" . '<img class="hasTip" style="position: absolute;left: ' . $time . '%;" src="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute((string) $event->icon) . '" alt="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext) . '" title="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext);
        }

        if (($this->config['use_tabs_events'] ?? 0) == 2)
        {
            $result .= '" onclick="gotoevent(' . (int) ($matchEvent->event_id ?? 0) . ')';
        }

        $result .= '" />';

        return $result;
    }

    /**
     * sportsmanagementViewMatchReport::showSubstitution_Timelines()
     *
     * @param integer $sub
     * @param string $projectteam_id
     * @return
     */
    function showSubstitution_Timelines($sub = 0,$projectteam_id = 'projectteam1_id')
    {
        $result               = '';
        $tiptext              = '';
        $substitutioncounter  = array();
        $substitutioncounter2 = array();
        $eventstimecounter    = $this->getEventsTimes();
        $first                = 0;

        $pic_out  = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/out.png';
        $pic_in   = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/in.png';
        $pic_time = 'images/com_sportsmanagement/database/events/' . $this->project->fs_sport_type_name . '/change.png';

        foreach (($this->substitutes ?? []) as $sub)
        {
            if ($sub->ptid == ($this->match->{$projectteam_id} ?? null))
            {
                if (!isset($substitutioncounter2[$sub->in_out_time]))
                {
                    $substitutioncounter2[$sub->in_out_time] = 0;
                }

                $substitutioncounter2[$sub->in_out_time] += 1;

                if (($this->config["show_row_timeline"] ?? false))
                {
                    $tiptext   = self::getHtmlImageForTips($pic_in,'auto',13);
                    $tiptext   .= MatchNameFormatter::html(null, ($sub->firstname ?? ''), ($sub->nickname ?? ''), ($sub->lastname ?? ''), ($this->config["name_format"] ?? 0));
                    $tiptext   .= ' <br> ';
                    $tiptext   .= self::getHtmlImageForTips($pic_out,'auto',13);
                    $tiptext   .= MatchNameFormatter::html(null, ($sub->out_firstname ?? ''), ($sub->out_nickname ?? ''), ($sub->out_lastname ?? ''), ($this->config["name_format"] ?? 0));
                    $substitutioncounter[$sub->in_out_time][] = $tiptext;
                }
                else
                {
                    $result .= self::_formatTimelineSubstitution($sub, ($sub->firstname ?? ''), ($sub->nickname ?? ''), ($sub->lastname ?? ''), ($sub->out_firstname ?? ''), ($sub->out_nickname ?? ''), ($sub->out_lastname ?? ''), $substitutioncounter2[$sub->in_out_time]);
                }
            }
        }

        if ($substitutioncounter2)
        {
            arsort($substitutioncounter2);
            $first = array_shift($substitutioncounter2);
            if ($first > $this->playgroundheight)
            {
                $this->playgroundheight = $first;
            }
        }

        if (($this->config["show_row_timeline"] ?? false))
        {
            $result2 = '';
            foreach ($substitutioncounter as $key => $value)
            {
                $time = $key;
                $matchtime = $this->getTimelineMatchTime();
                $time2 = \Diddipoeler\Component\SportsManagement\Site\Service\MatchTimelineFormatter::percentage($time, $matchtime);
                $tiptext = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TIMELINE_SUBSTITUTION_MIN') . ' ';
                $tiptext .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) $key);
                $tiptext .= ' <br>';
                $tiptext .= implode("<br>", $value);

                $result2 .= "\n" . '<img class="hasTooltip" style="position: absolute; left: ' . $time2 . '%; top: 10px;"';
                $result2 .= ' src="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($pic_time) . '" alt="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext) . '" title="' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::attribute($tiptext);
                $result2 .= '" />';
            }
            $this->playgroundheight = 2;

            return $result2;
        }

        return $result;
    }

    /**
     * sportsmanagementViewMatchReport::showEvents_Timelines()
     *
     * @param integer $eventid
     * @param integer $projectteamid
     * @param string $projectteam_id
     * @return
     */
    function showEvents_Timelines($eventid = 0, $projectteamid = 0,$projectteam_id = 'projectteam1_id')
    {
        $result       = '';
        $eventcounter = array();

        foreach (($this->eventtypes ?? []) AS $event)
        {
            foreach (($this->matchevents ?? []) AS $me)
            {
                if ($me->event_type_id == $event->id && $me->ptid == ($this->match->{$projectteam_id} ?? null))
                {
                    $placeholder = PersonImageHelper::placeholder();
                    $picture = MatchPictureResolver::choose(
                        JPATH_SITE, $me->tppicture1 ?? null, $me->picture1 ?? null, $placeholder
                    );

                    if (in_array($me->event_time, $eventcounter))
                    {
                        $result .= self::_formatTimelineEvent($me, $event, ($me->firstname1 ?? ''), ($me->nickname1 ?? ''), ($me->lastname1 ?? ''), $picture, 2);
                    }
                    else
                    {
                        $result .= self::_formatTimelineEvent($me, $event, ($me->firstname1 ?? ''), ($me->nickname1 ?? ''), ($me->lastname1 ?? ''), $picture, 0);
                    }

                    $eventcounter[] = $me->event_time;
                }
            }
        }

        return $result;
    }

    /**
     * Render a player link with validated record IDs and the active database context.
     * Keep the escaped name without a link if the record context is incomplete.
     */
    private function matchPlayerLink(string $name, mixed $team, mixed $person, mixed $project): string
    {
        foreach ([$team, $person, $project] as $id) {
            if ((!is_int($id) && !is_string($id)) || (int) $id <= 0
                || preg_match('/^[0-9]+(?::[a-zA-Z0-9_-]+)?$/D', (string) $id) !== 1) {
                return $name;
            }
        }
        $input = $this->input ?? $this->jinput;
        $database = $input->getInt('cfg_which_database', 0) === 1 ? 1 : 0;
        $link = SiteRouteHelper::view('player', [
            'cfg_which_database' => $database,
            's' => max(0, $input->getInt('s', 0)),
            'p' => $project,
            'tid' => $team,
            'pid' => $person,
        ]);
        return HTMLHelper::link($link, $name);
    }

    private array $matchAssignmentCache = [];
    private ?\Diddipoeler\Component\SportsManagement\Site\Model\PlayerModel $matchAssignmentModel = null;

    /** Read exact player assignments for individual and doubles results, cached per report. */
    public function getMatchTeamPlayer(int $teamPlayerId): array
    {
        $projectId = (int) ($this->project->id ?? 0);
        if ($projectId <= 0 || $teamPlayerId <= 0) {
            return [];
        }
        $input = $this->input ?? $this->jinput;
        $raw = $input->get('cfg_which_database', 0, 'raw');
        $database = $raw === 1 || (is_string($raw) && strlen($raw) <= 64
            && preg_match('/^0*1$/D', $raw) === 1) ? 1 : 0;
        $key = $database . ':' . $projectId . ':' . $teamPlayerId;
        if (!array_key_exists($key, $this->matchAssignmentCache)) {
            $this->matchAssignmentModel ??= new \Diddipoeler\Component\SportsManagement\Site\Model\PlayerModel();
            $this->matchAssignmentModel->setDatabaseSelector($database);
            $this->matchAssignmentCache[$key] = $this->matchAssignmentModel->getExactTeamPlayer($projectId, $teamPlayerId);
        }
        return $this->matchAssignmentCache[$key];
    }
}
