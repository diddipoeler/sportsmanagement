<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_roster.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchNameFormatter;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;

$placeholder = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_player', '');

?>
<!-- START: game roster -->
<div class="<?php echo $this->divclassrow; ?> " id="matchreport-roster">
	<!-- Show Match players -->
	<?php
	if (!empty($this->matchplayerpositions))
	{
		?>

		<h2><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_STARTING_LINE-UP'); ?></h2>
		<div class="row ">
			<?php
			foreach ($this->matchplayerpositions as $pos)
			{
				$personCount = 0;
				foreach ($this->matchplayers as $player)
				{
					//if ($player->pposid == $pos->pposid)
					if ($player->position_id == $pos->position_id)
					{
						$personCount++;
					}
				}

				if ($personCount > 0)
				{
					?>
          <div class="col-lg-5 col-md-5 col-sm-5 col-xs-5 d-flex justify-content-end" style="">
            </div>
					<div class="col-lg-2 col-md-2 col-sm-2 col-xs-2 d-flex justify-content-center" style="">
						<?php echo Text::_($pos->name); ?>
					</div>
          <div class="col-lg-5 col-md-5 col-sm-5 col-xs-5 d-flex justify-content-end" style="">
          </div>
					
						<!-- list of home-team -->
						
							<div class="col-lg-5 col-md-5 col-sm-5 col-xs-5 d-flex justify-content-end" style="">
								<ul style="list-style-type: none;text-align: right;">
									<?php
									foreach ($this->matchplayers as $player)
									{
										if ($player->trikot_number != 0)
										{
											$player->jerseynumber = $player->trikot_number;
										}

										if ($player->position_id == $pos->position_id && $player->ptid == $this->match->projectteam1_id)
										{
											?>
											<li <?php echo($this->config['show_player_picture'] == 2 ? 'class="list_pictureonly_left"' : 'class="list"') ?>>
												<?php
												/**
												 * ist der spieler ein spielführer ?
												 */
												if ($player->captain != 0)
												{
													echo ' ' . '&copy;';
												}

												$routeparameter					   = array();
												$routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
												$routeparameter['s']				  = $this->jinput->getInt('s', 0);
												$routeparameter['p']				  = $this->project->slug;
												$routeparameter['tid']				= $player->team_slug;
												$routeparameter['pid']				= $player->person_slug;
												$player_link						  = SiteRouteHelper::view('player', $routeparameter);
												if ($this->config['show_player_profile_name_trikotnumber'])
												{
													$prefix = $player->jerseynumber ? $player->jerseynumber . "." : null;
												}
												else
												{
													$prefix = null;
												}
												$match_player = MatchNameFormatter::html($prefix, $player->firstname, $player->nickname, $player->lastname, $this->config["name_format"] ?? 0);
												$isFavTeam	= in_array($player->team_id, explode(",", $this->project->fav_team));

												if (($this->config['show_player_profile_link'] == 1) || (($this->config['show_player_profile_link'] == 2) && ($isFavTeam)))
												{
													if ($this->config['show_player_picture'] == 2)
													{
														echo '';
													}
													else
													{

														if ($this->config['show_player_profile_link_alignment'] == 0)
														{
															echo HTMLHelper::link($player_link, $match_player . HTMLHelper::image(Uri::root() . 'images/com_sportsmanagement/database/teamplayers/shirt.php?text=' . $player->jerseynumber . '#', $player->jerseynumber, array('title' => $player->jerseynumber)));
														}
													}
												}
												else
												{
													if ($this->config['show_player_picture'] == 2)
													{
														echo '';
													}
													else
													{
														echo $match_player;
													}
												}

												if (($this->config['show_player_picture'] == 1) || ($this->config['show_player_picture'] == 2))
												{
													$imgTitle = ($this->config['show_player_profile_link'] == 1) ? Text::sprintf('COM_SPORTSMANAGEMENT_MATCHREPORT_PIC', $match_player) : $match_player;
													$picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);
													if (($this->config['show_player_picture'] == 2) && ($this->config['show_player_profile_link'] == 1))
													{
														echo ModalImageHelper::render('matchplayer' . $player->person_id, $picture, html_entity_decode(strip_tags($imgTitle), ENT_QUOTES, 'UTF-8'), (int) ($this->config['player_picture_height'] ?? 50),
														'',
														$this->modalwidth,
														$this->modalheight,
														(int) ($this->overallconfig['use_jquery_modal'] ?? 0));
														?>

														<?PHP
													}
													else
													{
														echo ModalImageHelper::render('matchplayer' . $player->person_id, $picture, html_entity_decode(strip_tags($imgTitle), ENT_QUOTES, 'UTF-8'), (int) ($this->config['player_picture_height'] ?? 50),
														'',
														$this->modalwidth,
														$this->modalheight,
														(int) ($this->overallconfig['use_jquery_modal'] ?? 0));

														if ($this->config['show_player_profile_link_alignment'] == 1)
														{
															echo '<br>';
															echo HTMLHelper::link($player_link, $match_player . HTMLHelper::image(Uri::root() . 'images/com_sportsmanagement/database/teamplayers/shirt.php?text=' . $player->jerseynumber . '#', $player->jerseynumber, array('title' => $player->jerseynumber)));
														}
														echo '&nbsp;';
													}

												}
												?>
											</li>
											<?php
										}
									}
									?>
								</ul>
							</div>
						
                      
                      <div class="col-lg-2 col-md-2 col-sm-2 col-xs-2" style="">
                  </div>
						<!-- list of guest-team -->
						
							<div class="col-lg-5 col-md-5 col-sm-5 col-xs-5 d-flex justify-content-start" style="">
								<ul style="list-style-type: none;">
									<?php
									foreach ($this->matchplayers as $player)
									{

										if ($player->trikot_number != 0)
										{
											$player->jerseynumber = $player->trikot_number;
										}

										if ($player->position_id == $pos->position_id && $player->ptid == $this->match->projectteam2_id)
										{
											?>
											<li <?php echo($this->config['show_player_picture'] == 2 ? 'class="list_pictureonly_right"' : 'class="list"') ?>>
												<?php

												$routeparameter					   = array();
												$routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
												$routeparameter['s']				  = $this->jinput->getInt('s', 0);
												$routeparameter['p']				  = $this->project->slug;
												$routeparameter['tid']				= $player->team_slug;
												$routeparameter['pid']				= $player->person_slug;
												$player_link						  = SiteRouteHelper::view('player', $routeparameter);
												if ($this->config['show_player_profile_name_trikotnumber'])
												{
													$prefix = $player->jerseynumber ? $player->jerseynumber . "." : null;
												}
												else
												{
													$prefix = null;
												}
												$match_player = MatchNameFormatter::html($prefix, $player->firstname, $player->nickname, $player->lastname, $this->config["name_format"] ?? 0);
												$isFavTeam	= in_array($player->team_id, explode(",", $this->project->fav_team));

												if (($this->config['show_player_picture'] == 1) || ($this->config['show_player_picture'] == 2))
												{
													$imgTitle = ($this->config['show_player_profile_link'] == 1) ? Text::sprintf('COM_SPORTSMANAGEMENT_MATCHREPORT_PIC', $match_player) : $match_player;
													$picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);
													if (($this->config['show_player_picture'] == 2) && ($this->config['show_player_profile_link'] == 1))
													{
														echo HTMLHelper::link($player_link, HTMLHelper::image($picture, html_entity_decode(strip_tags($imgTitle), ENT_QUOTES, 'UTF-8'), array('title' => $imgTitle, 'width' => $this->config['player_picture_height'])));
														if ($this->config['show_player_profile_link_alignment'] == 1)
														{
															echo '<br>';
															echo HTMLHelper::link($player_link, HTMLHelper::image(Uri::root() . 'images/com_sportsmanagement/database/teamplayers/shirt.php?text=' . $player->jerseynumber . '#', $player->jerseynumber, array('title' => $player->jerseynumber)) . $match_player);
														}
													}
													else
													{
														echo ModalImageHelper::render('matchplayer' . $player->person_id, $picture, html_entity_decode(strip_tags($imgTitle), ENT_QUOTES, 'UTF-8'), (int) ($this->config['player_picture_height'] ?? 50),
														'',
														$this->modalwidth,
														$this->modalheight,
														(int) ($this->overallconfig['use_jquery_modal'] ?? 0));
														?>
														<?PHP

														?>

														<?PHP
														if ($this->config['show_player_profile_link_alignment'] == 1)
														{
															echo '<br>';
															echo HTMLHelper::link($player_link, HTMLHelper::image(Uri::root() . 'images/com_sportsmanagement/database/teamplayers/shirt.php?text=' . $player->jerseynumber . '#', $player->jerseynumber, array('title' => $player->jerseynumber)) . $match_player);
														}
														echo '&nbsp;';
													}
												}

												if (($this->config['show_player_profile_link'] == 1) || (($this->config['show_player_profile_link'] == 2) && ($isFavTeam)))
												{
													if ($this->config['show_player_picture'] == 2)
													{
														echo '';
													}
													else
													{

														if ($this->config['show_player_profile_link_alignment'] == 0)
														{
															echo HTMLHelper::link($player_link, HTMLHelper::image(Uri::root() . 'images/com_sportsmanagement/database/teamplayers/shirt.php?text=' . $player->jerseynumber . '#', $player->jerseynumber, array('title' => $player->jerseynumber)) . $match_player);
														}

													}
												}
												else
												{
													if ($this->config['show_player_picture'] == 2)
													{
														echo '';
													}
													else
													{

														echo $match_player;
													}
												}
												/**
												 * ist der spieler ein spielführer ?
												 */
												if ($player->captain != 0)
												{
													echo ' ' . '&copy;';
												}
												?>
											</li>
											<?php
										}
									}
									?>
								</ul>
							</div>
						
					
					<?php
				}
			}
			?>
		</div>
		<?php
	}
	?>
	<!-- END of Match players -->
	<br/>
</div>
<!-- END: game roster -->
