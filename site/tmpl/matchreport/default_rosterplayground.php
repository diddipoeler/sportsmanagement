<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       default_rosterplayground.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;
use Joomla\CMS\Component\ComponentHelper;

$placeholder = (string) ComponentHelper::getParams('com_sportsmanagement')->get('ph_player', '');

$fadeDelay = max(0, min(5000, (int) ($this->config['roster_playground_player_fade'] ?? 0)));
$animatePlayers = !empty($this->config['roster_playground_player_jquery_fade']);
$div_display = ''; // Keep the lineup visible even when JavaScript is unavailable.
if ($animatePlayers) {
    ?>
    <script>
    (() => {
        const reveal = () => {
            const players = document.querySelectorAll('[data-jsm-playground-player]');
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            players.forEach((player, index) => {
                player.style.opacity = '0';
                window.setTimeout(() => {
                    if (player) {
                        player.style.opacity = '1';
                        if (typeof player.animate === 'function' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                            player.animate([{opacity: 0}, {opacity: 1}], {duration: 350});
                        }
                    }
                }, (index + 1) * <?php echo $fadeDelay; ?>);
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', reveal, {once: true});
        } else {
            reveal();
        }
    })();
    </script>
    <?php
}


$favteams1 = explode(",", (string) ($this->project->fav_team ?? ""));
$favteams  = array();

for ($a = 0; $a < sizeof($favteams1); $a++)
{
	$favteams[$favteams1[$a]] = $favteams1[$a];
}


?>

<div class="flash">
    <table align="center" style="width: 100% ;" border="0">
        <tr>
            <td colspan="5" align="center">
				<?php
				/** Diddipoeler schema der mannschaften */
				$schemahome  = '';
				$schemaguest = '';

				if ($this->config['roster_playground_use_fav_teams'])
				{
					foreach ($favteams as $key => $value)
					{
						if ($value == $this->team1->id)
						{
							$schemahome = $this->formation1;
						}
                        elseif ($value == $this->team2->id)
						{
							$schemaguest = $this->formation2;
						}
					}
				}
				else
				{
					$schemahome  = $this->formation1;
					$schemaguest = $this->formation2;
				}

				$backgroundimage = 'images/com_sportsmanagement/database/rosterground/' . basename((string) ($this->config['roster_playground_select'] ?? ''));
                $dimensions = is_file(JPATH_SITE . '/' . $backgroundimage) ? @getimagesize(JPATH_SITE . '/' . $backgroundimage) : false;
                [$width, $height] = $dimensions ?: [600, 800];
                $backgroundimage = htmlspecialchars($backgroundimage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				$spielfeldhaelfte = $height / 2;

				echo "<div id=\"gesamt\" >";

				if ($schemahome && $schemaguest)
				{
					/** heim und gast */
					echo "<div id=\"heimgast\" style=\"background-position:left;position:relative;height:" . $height . "px;width:" . $width . "px;\">";
					echo "<img class=\"bild_s\" style=\"width:" . $width . "px;\" src=\"" . $backgroundimage . "\" alt=\"\" >";
				}
                elseif (!$schemahome && $schemaguest)
				{
					/** nur gast */
					?>
                    <style>
                        #gast {
                            height: <?PHP echo $height; ?>px;
                            width: <?PHP echo $width; ?>px;
                            top: -<?PHP echo $spielfeldhaelfte; ?>px;
                            overflow: hidden;
                            position: relative;
                        }

                        div img.bild_s {
                            clip: rect(<?PHP echo $spielfeldhaelfte; ?>px,<?PHP echo $width; ?>px,<?PHP echo $height; ?>px, 0px);
                            position: absolute;
                            left: 0px;
                        }

                        #gesamt {
                            height: <?PHP echo $spielfeldhaelfte; ?>px;
                            width: <?PHP echo $width; ?>px;
                            overflow: hidden;
                            position: relative;
                        }
                    </style>

					<?PHP
					echo "<div id=\"gast\" >";
					echo "<img class=\"bild_s\" style=\"width:" . $width . "px;\" src=\"" . $backgroundimage . "\" alt=\"\" >";
				}
                elseif ($schemahome && !$schemaguest)
				{
					/** Nur heim */
					?>
                    <style>
                        #heim {
                            clip: rect(0px <?PHP echo $width; ?>px <?PHP echo $spielfeldhaelfte; ?>px 0px);
                            height: <?PHP echo $spielfeldhaelfte; ?>px;
                            width: <?PHP echo $width; ?>px;

                            overflow: hidden;
                            position: relative;
                        }

                        #gesamt {
                            height: <?PHP echo $spielfeldhaelfte; ?>px;
                            width: <?PHP echo $width; ?>px;
                            overflow: hidden;
                            position: relative;
                        }
                    </style>
					<?PHP
					echo "<div id=\"heim\" >";
					echo "<img class=\"bild_s\" style=\"width:" . $width . "px;\" src=\"" . $backgroundimage . "\" alt=\"\" >";
				}
				else
				{
					/** garnichts angegeben */
					echo "<div id=\"nichts\" style=\"background-position:left;position:relative;height:" . $height . "px;width:" . $width . "px;\">";
					echo "<img class=\"bild_s\" style=\"width:" . $width . "px;\" src=\"" . $backgroundimage . "\" alt=\"\" >";
				}

				/** positionen aus der rostertabelle benutzen */
				?>
                <table class="taktischeaufstellung" summary="Taktische Aufstellung">
                    <tr>
                    </tr>
                    <tr>
                        <td>

							<?PHP
							/** die logos */
							if ($schemahome)
							{
								?>
                                <div style="position:absolute; width:103px; left:0px; top:0px; text-align:center;">
									<?PHP
									echo ModalImageHelper::render(
										'rosterplaygroundteamhome',
										(string) ($this->team1_club->logo_big ?? ''),
										(string) ($this->team1_club->name ?? ''),
										'50',
										'',
										$this->modalwidth,
										$this->modalheight,
										(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
									);
									?>
                                </div>
								<?PHP
							}

							if ($schemaguest)
							{
                                echo "<div style=\"position:absolute; width:103px; left:0px; top:" . $height . "px; text-align:center;\">";

								echo ModalImageHelper::render(
									'rosterplaygroundteamaway',
									(string) ($this->team2_club->logo_big ?? ''),
									(string) ($this->team2_club->name ?? ''),
									'50',
									'',
									$this->modalwidth,
									$this->modalheight,
									(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
								);
								?>


                                </div>
								<?PHP
							}

							if ($schemahome)
							{
								/** hometeam */
								$testlauf = 0;

								foreach ($this->matchplayerpositions as $pos)
								{
									$personCount = 0;

									foreach ($this->matchplayers as $player)
									{
										if ($player->pposid == $pos->pposid)
										{
											$personCount++;
										}
									}

									if ($personCount > 0)
									{
										foreach ($this->matchplayers as $player)
										{
											if ($player->pposid == $pos->pposid && $player->ptid == $this->match->projectteam1_id)
											{
												//if ( $player->ppic )
												//{
												//}
												//else
												//{
												//}
												$picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);
												?>

                                                <div data-jsm-playground-player
                                                     style="display:<?php echo $div_display; ?>;position:absolute; width:103px; left:<?PHP echo (int) ($this->schemahome[$schemahome][$testlauf]['heim']['links'] ?? 0); ?>px; top:<?PHP echo (int) ($this->schemahome[$schemahome][$testlauf]['heim']['oben'] ?? 0); ?>px; text-align:center;">

													<?PHP
													echo ModalImageHelper::render(
														'rosterplaygroundperson' . $player->person_id,
														$picture,
														(string) ($player->lastname ?? ''),
														(int) ($this->config['roster_playground_player_picture_width'] ?? 50),
														'',
														$this->modalwidth,
														$this->modalheight,
														(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
													);

													if ($this->config['show_player_profile_link'])
													{
														$routeparameter                       = array();
														$routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
														$routeparameter['s']                  = $this->jinput->getInt('s', 0);
														$routeparameter['p']                  = $this->project->slug;
														$routeparameter['tid']                = $player->team_slug;
														$routeparameter['pid']                = $player->person_slug;
														$player_link                          = SiteRouteHelper::view('player', $routeparameter);
														?>
                                                        <br />
                                                        <a class="link" href="<?php echo htmlspecialchars($player_link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"><font
                                                                    color=""><?PHP echo htmlspecialchars((string) ($player->lastname ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . " "; ?></font></a>
														<?php
													}
													?>
                                                </div>

												<?PHP
												$testlauf++;
											}
										}
									}
								}
							}

							if ($schemaguest)
							{
								/** guestteam */
								$testlauf = 0;

								foreach ($this->matchplayerpositions as $pos)
								{
									$personCount = 0;

									foreach ($this->matchplayers as $player)
									{
										if ($player->pposid == $pos->pposid)
										{
											$personCount++;
										}
									}

									if ($personCount > 0)
									{
										foreach ($this->matchplayers as $player)
										{
											if ($player->pposid == $pos->pposid && $player->ptid == $this->match->projectteam2_id)
											{
                                                $picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);
			
												?>
                                                <div data-jsm-playground-player
                                                     style="display:<?php echo $div_display; ?>;position:absolute; width:103px; left:<?PHP echo (int) ($this->schemaaway[$schemaguest][$testlauf]['gast']['links'] ?? 0); ?>px; top:<?PHP echo (int) ($this->schemaaway[$schemaguest][$testlauf]['gast']['oben'] ?? 0); ?>px; text-align:center;">
													<?PHP
													echo ModalImageHelper::render(
														'rosterplaygroundperson' . $player->person_id,
														$picture,
														(string) ($player->lastname ?? ''),
														(int) ($this->config['roster_playground_player_picture_width'] ?? 50),
														'',
														$this->modalwidth,
														$this->modalheight,
														(int) ($this->overallconfig['use_jquery_modal'] ?? 0)
													);

													if ($this->config['show_player_profile_link'])
													{
														$routeparameter                       = array();
														$routeparameter['cfg_which_database'] = $this->jinput->getInt('cfg_which_database', 0);
														$routeparameter['s']                  = $this->jinput->getInt('s', 0);
														$routeparameter['p']                  = $this->project->slug;
														$routeparameter['tid']                = $player->team_slug;
														$routeparameter['pid']                = $player->person_slug;
														$player_link                          = SiteRouteHelper::view('player', $routeparameter);
														?>
                                                        <br />
                                                        <a class="link" href="<?php echo htmlspecialchars($player_link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>"><font
                                                                    color=""><?PHP echo htmlspecialchars((string) ($player->lastname ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . " "; ?></font></a>
														<?php
													}
													?>
                                                </div>

												<?PHP
												$testlauf++;
											}
										}
									}
								}
							}
							?>

                        </td>
                    </tr>
                </table>

				<?PHP


				echo "</div>";
				echo "</div>";


				?>
            </td>
        </tr>
    </table>
</div>
