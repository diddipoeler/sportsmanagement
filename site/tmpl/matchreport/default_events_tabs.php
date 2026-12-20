<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_events_tabs.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchNameFormatter;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$eventTypes = array_values((array) ($this->eventtypes ?? []));
?>
<h2><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_EVENTS'); ?></h2>
<?php
if (!empty($this->config['show_timeline']) && empty($this->config['show_timeline_under_results']))
{
    echo $this->loadTemplate('timeline');
}

if (!$eventTypes)
{
    return;
}

// Joomla's own Bootstrap 5 tab asset (no Joomla 3 branch or jQuery).
HTMLHelper::_('bootstrap.tab');
?>
<ul class="nav nav-tabs" id="matchreport-event-tabs" role="tablist">
    <?php foreach ($eventTypes as $index => $event) :
        $id = (int) $event->id;
        $label = Text::_($event->name);
        $icon = (string) ($event->icon ?? '');
        ?>
        <li class="nav-item" role="presentation">
            <button type="button" class="nav-link<?php echo $index === 0 ? ' active' : ''; ?>"
                    id="event-tab-<?php echo $id; ?>" data-bs-toggle="tab" data-bs-target="#event<?php echo $id; ?>"
                    role="tab" aria-controls="event<?php echo $id; ?>" aria-selected="<?php echo $index === 0 ? 'true' : 'false'; ?>">
                <?php
                if ($icon !== '' && $icon !== '/events/event.gif') {
                    echo HTMLHelper::image(Uri::root() . $icon, '', ['style' => 'max-height:40px;']);
                }
                echo $escape($label);
                ?>
            </button>
        </li>
    <?php endforeach; ?>
</ul>
<div class="tab-content">
    <?php foreach ($eventTypes as $index => $event) : $id = (int) $event->id; ?>
        <div class="tab-pane fade<?php echo $index === 0 ? ' show active' : ''; ?>"
             id="event<?php echo $id; ?>" role="tabpanel" aria-labelledby="event-tab-<?php echo $id; ?>" tabindex="0">
            <?php
        foreach ((array) ($this->matchevents ?? []) as $me)
        {
            if ($me->event_type_id == $event->id
                && ($me->ptid == $this->match->projectteam1_id || $me->ptid == $this->match->projectteam2_id)
            )
            {
                if ((int) ($this->config['show_event_minute'] ?? 0) === 1 && ($me->event_time ?? 0) > 0)
                {
                    $prefix = str_pad($me->event_time, 2, '0', STR_PAD_LEFT) . "' ";
                }
                else
                {
                    $prefix = null;
                }

                $match_player = MatchNameFormatter::html($prefix, $me->firstname1 ?? '', $me->nickname1 ?? '', $me->lastname1 ?? '', $this->config["name_format"] ?? 0);

                if ((int) ($this->config['event_link_player'] ?? 0) === 1 && (int) ($me->playerid ?? 0) > 0)
                {
                    $routeparameter                       = array();
                    $routeparameter['cfg_which_database'] = $this->input->getInt('cfg_which_database', 0);
                    $routeparameter['s']                  = $this->input->getInt('s', 0);
                    $routeparameter['p']                  = $this->project->slug;
                    $routeparameter['tid']                = $me->team_id;
                    $routeparameter['pid']                = $me->playerid;
                    $player_link                          = SiteRouteHelper::view('player', $routeparameter);
                    $match_player                         = HTMLHelper::link($player_link, $match_player);
                }

                echo $match_player;

                // Only show event sum and match notice when set to on in template cofig
                $sum_notice = "";

                if ((int) ($this->config['show_event_sum'] ?? 0) === 1 || (int) ($this->config['show_event_notice'] ?? 0) === 1)
                {
                    if (((int) ($this->config['show_event_sum'] ?? 0) === 1 && ($me->event_sum ?? 0) > 0) || ((int) ($this->config['show_event_notice'] ?? 0) === 1 && strlen((string) ($me->notice ?? '')) > 0))
                    {
                        $sum_notice .= ' (';

                        if ((int) ($this->config['show_event_sum'] ?? 0) === 1 && ($me->event_sum ?? 0) > 0)
                        {
                            $sum_notice .= $escape($me->event_sum ?? '');
                        }


                        if (((int) ($this->config['show_event_sum'] ?? 0) === 1 && ($me->event_sum ?? 0) > 0) && ((int) ($this->config['show_event_notice'] ?? 0) === 1 && strlen((string) ($me->notice ?? '')) > 0))
                        {
                            $sum_notice .= ' | ';
                        }


                        if ((int) ($this->config['show_event_notice'] ?? 0) === 1 && strlen((string) ($me->notice ?? '')) > 0)
                        {
                            $sum_notice .= $escape($me->notice ?? '');
                        }

                        $sum_notice .= ')';
                    }
                }

                echo $sum_notice;

                echo '<br>';
            }
        }
            ?>
        </div>
    <?php endforeach; ?>
</div>
