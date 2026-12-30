<?php
/**
 * Native Joomla 5/6 roster layout.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\IconHelper;
use Joomla\CMS\Language\Text;

foreach ($this->rows as $position_id => $players): ?>
    <div style="margin:auto; width:100%;">
        <!-- position header -->
		<?php
		$row      = current($players);
		$position = $row->position;
		$k        = 0;
		$colspan  = (($this->config['show_birthday'] > 0) ? '6' : '5'); ?>
        <h2><?php echo IconHelper::label('team', Text::_($row->position)); ?></h2>
		<?php

		foreach ($players as $row): ?>
            <tr class="">
                <div class="mini-player_links">
                    <table class="table">
                        <tbody>
                        <tr>
                            <td>
                                <div class="player-trikot">
									<?php
									if (!empty($row->position_number))
									{
										echo $row->position_number;
									}
                                    else
                                    {
                                        echo '0';
                                    }
									?>
                                </div>
                            </td>
                            <td style="width: 55px;padding:0px;">
								<?php
								$playerName = SportsManagementHelper::formatName(null, $row->firstname, $row->nickname, $row->lastname, $this->config["name_format"]);
								$imgTitle   = Text::sprintf($playerName);
								$picture    = $row->picture;
								if ((empty($picture)) || ($picture == SportsManagementHelper::getDefaultPlaceholder("player")))
								{
									$picture = $row->ppic;
								}
								if (!curl_init($picture))
								{
									$picture = SportsManagementHelper::getDefaultPlaceholder("player");
								}

								echo HtmlPresentationHelper::getBootstrapModalImage(
									'rosterplayer' . $row->person_id,
									$picture,
									$playerName,
									$this->config['player_picture_height'],
									'',
									$this->modalwidth,
									$this->modalheight,
									$this->overallconfig['use_jquery_modal']
								);

								?>
                            </td>
                            <td style="padding-left: 9px;">
                                <div class="player-position"><?php echo Text::_($row->position); ?></div>
                                <div class="player-name">
									<?php
									if ($this->config['link_player'] == 1)
									{
										$routeparameter                       = array();
										$routeparameter['cfg_which_database'] = $this->databaseSelector;
										$routeparameter['s']                  = $this->input->getInt('s', 0);
										$routeparameter['p']                  = $this->project->slug;
										$routeparameter['tid']                = $this->team->slug;
										$routeparameter['pid']                = $row->person_slug;
										$link                                 = SiteRouteHelper::view('player', $routeparameter);

										echo HTMLHelper::link($link, '<i>' . $playerName . '</i>');
									}
									else
									{
										echo '<i>' . $playerName . '</i>';
									}
									?></b></a></div>

                            </td>
                        </tr>
                        </tbody>
                    </table>
                </div>
            </tr>

			<?php $k = 1 - $k; ?>
		<?php endforeach; ?>
        <div class="clear">
        </div>
    </div>
<?php endforeach; ?>
