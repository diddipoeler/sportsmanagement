<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       view.html.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * sportsmanagementViewMatchReport
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class sportsmanagementViewMatchReport extends sportsmanagementView
{
    /**
     * sportsmanagementViewMatchReport::init()
     *
     * @return void
     */
    public function init()
    {
        $this->playgroundheight = 0;

        $matchId = $this->jinput->getInt('mid', 0);
        $project = $this->model->getProject();

        if ($project) {
            $this->project = $project;
        }

        $this->match = $this->model->getMatchData($matchId);
        $this->matchsingle = $this->model->getMatchSingleData($matchId);

        if (!$this->match) {
            $this->document->setTitle(Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PAGE_TITLE'));
            return;
        }

        $newMatchId = (int) ($this->match->new_match_id ?? 0);
        if ($newMatchId > 0 && ($ret = $this->model->getMatchText($newMatchId))) {
            $this->newmatchtext = $ret->text ?? '';
        }

        $oldMatchId = (int) ($this->match->old_match_id ?? 0);
        if ($oldMatchId > 0 && ($ret = $this->model->getMatchText($oldMatchId))) {
            $this->oldmatchtext = $ret->text ?? '';
        }

        /** hole den artikel zum spiel */
        $this->match_article = $this->model->getMatchArticle(
            (int) ($this->match->content_id ?? 0),
            $matchId,
            (int) ($project->category_id ?? 0)
        );
        $this->round = $this->model->getRound();
        $this->team1 = $this->model->getProjectTeamById((int) ($this->match->projectteam1_id ?? 0));
        $this->team2 = $this->model->getProjectTeamById((int) ($this->match->projectteam2_id ?? 0));
        $this->team1_club = $this->team1 ? $this->model->getClubinfo((int) ($this->team1->club_id ?? 0)) : null;
        $this->team2_club = $this->team2 ? $this->model->getClubinfo((int) ($this->team2->club_id ?? 0)) : null;
        $this->matchplayerpositions = $this->model->getMatchPositions('player');
        $this->matchplayers = $this->model->getMatchPersons('player');
        $this->matchstaffpositions = $this->model->getMatchPositions('staff');
        $this->matchstaffs = $this->model->getMatchPersons('staff');
        $this->matchrefereepositions = $this->model->getMatchPositions('referee');
        $this->matchreferees = $this->model->getMatchReferees($matchId);
        $this->matchcommentary = $this->model->getMatchCommentary($matchId);
        $this->substitutes = $this->model->getMatchSubstitutions($matchId);
        $this->eventtypes = $this->model->getEventTypes();
        $sortEventsDesc = !empty($this->config['sort_events_desc']);
        $this->matchevents = $this->model->getMatchEvents($matchId, true, $sortEventsDesc);
        $this->playground = $this->model->getPlayground((int) ($this->match->playground_id ?? 0));
        $this->stats = $this->model->getProjectStats();
        $this->playerstats = $this->model->getMatchStats();
        $this->staffstats = $this->model->getMatchStaffStats();

        $this->extended = sportsmanagementHelper::getExtended($this->match->extended, 'match', 'ini', true);
        $this->extended2 = sportsmanagementHelper::getExtended($this->match->extended, 'match');
        $this->formation1 = $this->extended2 ? $this->extended2->getValue('formation1') : null;
        $this->formation2 = $this->extended2 ? $this->extended2->getValue('formation2') : null;
        $this->youtube = $this->extended2 ? $this->extended2->getValue('youtube') : null;

        if (!$this->formation1) {
            $this->formation1 = '4231';
        }

        if (!$this->formation2) {
            $this->formation2 = '4231';
        }

        $this->schemahome = $this->model->getPlaygroundSchema($this->formation1, 'heim');
        $this->schemaaway = $this->model->getPlaygroundSchema($this->formation2, 'gast');

        if (!empty($this->config['show_pictures'])) {
            $folder = 'matchreport/' . $this->match->id;
            $images = $this->model->getMatchPictures($folder);

            if ($images) {
                $this->matchimages = $images;
            }
        }

        /** Set page title */
        $pageTitle = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_PAGE_TITLE');

        if ($this->team1 && $this->team2) {
            $pageTitle .= ': ' . $this->team1->name . ' ' . Text::_('COM_SPORTSMANAGEMENT_NEXTMATCH_VS') . ' ' . $this->team2->name;
        }

        $this->document->setTitle($pageTitle);
        $view = $this->jinput->getCmd('view', 'matchreport');
        if ($this->document instanceof HtmlDocument) {
            $this->document->getWebAssetManager()->registerAndUseStyle(
                'com_sportsmanagement.' . $view,
                'components/' . $this->option . '/assets/css/' . $view . '.css',
                ['version' => 'auto']
            );
        }
    }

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

        $result  = '<b>' . $sub->in_out_time . '. ' . Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_MINUTE') . '</b>';
        $result  .= '<br />';
        $outName = sportsmanagementHelper::formatName(null, $sub->out_firstname, $sub->out_nickname, $sub->out_lastname, $this->config["name_format"]);

        if ($outName != '')
        {
            $imgTitle  = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_WENT_OUT');
            $imgTitle2 = array(' title' => $imgTitle);
            $result    .= HTMLHelper::image($pic_out, $imgTitle, $imgTitle2) . '&nbsp;';

            $isFavTeam = in_array($sub->team_id, explode(",", $this->project->fav_team));

            if (($this->config['show_player_profile_link'] == 1) || (($this->config['show_player_profile_link'] == 2) && ($isFavTeam)))
            {
                $routeparameter                       = array();
                $routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
                $routeparameter['s']                  = $this->jinput->getInt('s', 0);
                $routeparameter['p']                  = $this->project->id;
                $routeparameter['tid']                = $sub->team_id;
                $routeparameter['pid']                = $sub->out_person_id;
                $link                                 = sportsmanagementHelperRoute::getSportsmanagementRoute('player', $routeparameter);
                $result                               .= HTMLHelper::link($link, $outName);
            }
            else
            {
                $result .= $outName;
            }

            if ($sub->out_position != '')
            {
                $result .= '&nbsp;(' . Text::_($sub->out_position) . ')';
            }

            $result .= '<br />';
        }

        $inName = sportsmanagementHelper::formatName(null, $sub->firstname, $sub->nickname, $sub->lastname, $this->config["name_format"]);

        if ($inName != '')
        {
            $imgTitle  = Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_SUBSTITUTION_CAME_IN');
            $imgTitle2 = array(' title' => $imgTitle);
            $result    .= HTMLHelper::image($pic_in, $imgTitle, $imgTitle2) . '&nbsp;';

            $isFavTeam = in_array($sub->team_id, explode(",", $this->project->fav_team));

            if (($this->config['show_player_profile_link'] == 1) || (($this->config['show_player_profile_link'] == 2) && ($isFavTeam)))
            {
                $routeparameter                       = array();
                $routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
                $routeparameter['s']                  = $this->jinput->getInt('s', 0);
                $routeparameter['p']                  = $this->project->id;
                $routeparameter['tid']                = $sub->team_id;
                $routeparameter['pid']                = $sub->person_id;
                $link                                 = sportsmanagementHelperRoute::getSportsmanagementRoute('player', $routeparameter);
                $result                               .= HTMLHelper::link($link, $inName);
            }
            else
            {
                $result .= $inName;
            }

            if ($sub->in_position != '')
            {
                $result .= '&nbsp;(' . Text::_($sub->in_position) . ')';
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

                if ($this->config['show_event_minute'] == 1 && $me->event_time > 0)
                {
                    $prefix = str_pad((string) ($me->event_time ?? ''), 2, '0', STR_PAD_LEFT) . "' ";
                }
                else
                {
                    $prefix = null;
                }

                $match_player = sportsmanagementHelper::formatName($prefix, $me->firstname1, $me->nickname1, $me->lastname1, $this->config["name_format"]);

                if ($this->config['event_link_player'] == 1 && $me->playerid != 0)
                {
                    $routeparameter                       = array();
                    $routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
                    $routeparameter['s']                  = $this->jinput->getInt('s', 0);
                    $routeparameter['p']                  = $this->project->slug;
                    $routeparameter['tid']                = $me->team_id;
                    $routeparameter['pid']                = $me->playerid;
                    $player_link                          = sportsmanagementHelperRoute::getSportsmanagementRoute('player', $routeparameter);
                    $match_player                         = HTMLHelper::link($player_link, $match_player);
                }

                $result .= $match_player;

                // Only show event sum and match notice when set to on in template cofig
                if ($this->config['show_event_sum'] == 1 || $this->config['show_event_notice'] == 1)
                {
                    if (($this->config['show_event_sum'] == 1 && $me->event_sum > 0) || ($this->config['show_event_notice'] == 1 && strlen((string) ($me->notice ?? '')) > 0))
                    {
                        $result .= ' (';

                        if ($this->config['show_event_sum'] == 1 && $me->event_sum > 0)
                        {
                            $result .= $me->event_sum;
                        }

                        if (($this->config['show_event_sum'] == 1 && $me->event_sum > 0) && ($this->config['show_event_notice'] == 1 && strlen((string) ($me->notice ?? '')) > 0))
                        {
                            $result .= ' | ';
                        }

                        if ($this->config['show_event_notice'] == 1 && strlen((string) ($me->notice ?? '')) > 0)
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
        $tiptext   .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) sportsmanagementHelper::formatName(null, $firstname, $nickname, $lastname, $this->config["name_format"]));
        $tiptext   .= ' <br> ';
        $tiptext   .= self::getHtmlImageForTips($pic_out,'auto',13);
        $tiptext   .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) sportsmanagementHelper::formatName(null, $out_firstname, $out_nickname, $out_lastname, $this->config["name_format"]));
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

        if (is_string($picture) && $picture !== '' && file_exists($picture))
        {
            $tiptext .= self::getHtmlImageForTips(
                $picture,
                'auto',
                $this->config['player_picture_height']
            );
        }

        $tiptext .= '<br />' . \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) sportsmanagementHelper::formatName(null, $firstname, $nickname, $lastname, $this->config["name_format"]));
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
                    $tiptext   .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) sportsmanagementHelper::formatName(null, $sub->firstname, $sub->nickname, $sub->lastname, $this->config["name_format"]));
                    $tiptext   .= ' <br> ';
                    $tiptext   .= self::getHtmlImageForTips($pic_out,'auto',13);
                    $tiptext   .= \Diddipoeler\Component\SportsManagement\Site\Service\MatchTooltipFormatter::text((string) sportsmanagementHelper::formatName(null, $sub->out_firstname, $sub->out_nickname, $sub->out_lastname, $this->config["name_format"]));
                    $substitutioncounter[$sub->in_out_time][] = $tiptext;
                }
                else
                {
                    $result .= self::_formatTimelineSubstitution($sub, $sub->firstname, $sub->nickname, $sub->lastname, $sub->out_firstname, $sub->out_nickname, $sub->out_lastname, $substitutioncounter2[$sub->in_out_time]);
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

        if ($this->config["show_row_timeline"])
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

        foreach ($this->eventtypes AS $event)
        {
            foreach (($this->matchevents ?? []) AS $me)
            {
                if ($me->event_type_id == $event->id && $me->ptid == $this->match->$projectteam_id)
                {
                    $placeholder = sportsmanagementHelper::getDefaultPlaceholder("player");
                    if (($me->tppicture1 != $placeholder) && (!empty($me->tppicture1)))
                    {
                        $picture = $me->tppicture1;

                        if (!is_file(JPATH_SITE . DIRECTORY_SEPARATOR . $picture))
                        {
                            $picture = $placeholder;
                        }
                    }
                    elseif ((($me->tppicture1 == $placeholder) || (empty($me->tppicture1)))
                        && (($me->picture1 != $placeholder) && (!empty($me->picture1)))
                    )
                    {
                        $picture = $me->picture1;

                        if (!is_file(JPATH_SITE . DIRECTORY_SEPARATOR . $picture))
                        {
                            $picture = $placeholder;
                        }
                    }
                    else
                    {
                        $picture = $placeholder;
                    }

                    if (in_array($me->event_time, $eventcounter))
                    {
                        $result .= self::_formatTimelineEvent($me, $event, $me->firstname1, $me->nickname1, $me->lastname1, $picture, 2);
                    }
                    else
                    {
                        $result .= self::_formatTimelineEvent($me, $event, $me->firstname1, $me->nickname1, $me->lastname1, $picture, 0);
                    }

                    $eventcounter[] = $me->event_time;
                }
            }
        }

        return $result;
    }
}
