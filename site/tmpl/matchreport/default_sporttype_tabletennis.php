<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    1.0.05
 * @package    Sportsmanagement
 * @subpackage matchreport
 * @file       defaul_sporttype_tennis.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;
use Diddipoeler\Component\SportsManagement\Site\Helper\PersonImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;

$placeholder = PersonImageHelper::placeholder();
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

//echo '<pre>'.print_r($this->matchsingle,true).'</pre>';

HTMLHelper::_('behavior.keepalive');

$complete_results                                           = array();
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['SETS1']   = 0;
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['SETS2']   = 0;
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES1']  = 0;
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES2']  = 0;
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['POINTS1'] = 0;
$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['POINTS2'] = 0;

$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['SETS1']   = 0;
$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['SETS2']   = 0;
$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES1']  = 0;
$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES2']  = 0;
$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['POINTS1'] = 0;
$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['POINTS2'] = 0;

$tie_break_set = 0;

if ($this->project->use_tie_break)
{
	$tie_break_set = $this->project->game_parts - 1;
}

?>

<div id="verein_display">
    <h3><?php echo Text::_('COM_SPORTSMANAGEMENT_SINGLE'); ?></h3>
    <table class="table table-striped ">
        <tr style="">
            <th>Nr</th>
            <th>Pos</th>
            <th>Heim</th>
            <th>Pos</th>
            <th>Gast</th>
			<?PHP
			for ($gp = 1; $gp <= $this->project->game_parts; $gp++)
			{
				?>
                <th><?php echo $gp; ?></th>
				<?PHP
			}
			?>


           <!-- <th>gsp.</th> -->
           <th>Start Player 1</th>
           <th>Start Player 2</th>
           <th>Normal Player 1 won</th>
           <th>Normal Player 1 lost</th>
           <th>Normal Player 2 won</th>
           <th>Normal Player 2 lost</th>
           
           <th>Anormal Player 1 won</th>
           <th>Anormal Player 1 lost</th>
           <th>Anormal Player 2 won</th>
           <th>Anormal Player 2 lost</th>
           
        </tr>

		<?PHP
		foreach ($this->matchsingle as $single)
		{
			if ($single->person_art == 1)
			{
				echo '<tr>';
				echo '<td>';
				echo $single->match_number;
				echo '</td>';

				if ($single->teamplayer1_id)
				{
					$playerinfo = $this->getMatchTeamPlayer((int) ($single->teamplayer1_id ?? 0));

					foreach ($playerinfo as $player)
					{
						$picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						echo '<td>';
						echo Text::_($player->position_name);
						echo '</td>';
						echo '<td>';
						echo $escape(($player->firstname ?? '') . ' ' . ($player->lastname ?? ''));
						?>
                        <a href="<?php echo $escape(PersonImageHelper::url($picture)); ?>" title="<?php echo $escape($player->lastname ?? ''); ?>"
                           class="modal">
                            <img src="<?php echo $escape(PersonImageHelper::url($picture)); ?>" alt="<?php echo $escape($player->lastname ?? ''); ?>"
                                 width="<?php echo $this->config['player_picture_width']; ?>"/>
                        </a>
						<?PHP
						echo '</td>';
					}
				}
				else
				{
					echo '<td>';
					echo '</td>';

					echo '<td>';
					echo '</td>';
				}

				if ($single->teamplayer2_id)
				{
					$playerinfo = $this->getMatchTeamPlayer((int) ($single->teamplayer2_id ?? 0));

					foreach ($playerinfo as $player)
					{
						$picture = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						echo '<td>';
						echo Text::_($player->position_name);
						echo '</td>';
						echo '<td>';
						echo $escape(($player->firstname ?? '') . ' ' . ($player->lastname ?? ''));
						?>
                        <a href="<?php echo $escape(PersonImageHelper::url($picture)); ?>" title="<?php echo $escape($player->lastname ?? ''); ?>"
                           class="modal">
                            <img src="<?php echo $escape(PersonImageHelper::url($picture)); ?>" alt="<?php echo $escape($player->lastname ?? ''); ?>"
                                 width="<?php echo $this->config['player_picture_width']; ?>"/>
                        </a>
						<?PHP
						echo '</td>';
					}
				}
				else
				{
					echo '<td>';
					echo '</td>';

					echo '<td>';
					echo '</td>';
				}


				$result_split1 = explode(";", $single->team1_result_split);
				$result_split2 = explode(";", $single->team2_result_split);

				for ($gp = 0; $gp < $this->project->game_parts; $gp++)
				{
					echo '<td>';
					echo $result_split1[$gp] . ':' . $result_split2[$gp];
					echo '</td>';

					if (is_numeric($result_split1[$gp]))
					{
						if ($result_split1[$gp] > $result_split2[$gp])
						{
							$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['SETS1'] += 1;
						}
						else
						{
							$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['SETS2'] += 1;
						}

						if (empty($tie_break_set))
						{
							$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES1'] += $result_split1[$gp];
							$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES2'] += $result_split2[$gp];
						}
						else
						{
							if ($tie_break_set != $gp)
							{
								$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES1'] += $result_split1[$gp];
								$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES2'] += $result_split2[$gp];
							}
							else
							{
								if ($result_split1[$gp] > $result_split2[$gp])
								{
									$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES1'] += 1;
								}
								else
								{
									$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['GAMES2'] += 1;
								}
							}
						}
					}
				}

				if ($single->team1_result > $single->team2_result)
				{
					$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['POINTS1'] += 1;
				}
				else
				{
					$complete_results['COM_SPORTSMANAGEMENT_SINGLE']['POINTS2'] += 1;
				}
                
?>                
<td>
<?php
echo $single->tt_startpoints_teamplayer1_id;
?>
</td>                
<td>
<?php
echo $single->tt_startpoints_teamplayer2_id;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer1_id_normal_won;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer1_id_normal_lost;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer2_id_normal_won;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer2_id_normal_lost;
?>
</td>


<td>
<?php
echo $single->tt_teamplayer1_id_anormal_won;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer1_id_anormal_lost;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer2_id_anormal_won;
?>
</td>
<td>
<?php
echo $single->tt_teamplayer2_id_anormal_lost;
?>
</td>







                
<?php
				echo '</tr>';
			}
		}


		?>


    </table>


    <h3><?php echo Text::_('COM_SPORTSMANAGEMENT_DOUBLE'); ?></h3>
    <table class="table table-striped ">
        <tr style="">
            <th>Nr</th>
            <th>Pos</th>
            <th>Heim</th>
            <th>Pos</th>
            <th>Gast</th>
			<?PHP
			for ($gp = 1; $gp <= $this->project->game_parts; $gp++)
			{
				?>
                <th><?php echo $gp; ?></th>
				<?PHP
			}
			?>


           <!-- <th>gsp.</th> -->
        </tr>

		<?PHP
		foreach ($this->matchsingle as $single)
		{
			if ($single->person_art == 2 )
			{
				echo '<tr>';
				echo '<td>';
				echo $single->match_number;
				echo '</td>';

				if ($single->double_team1_player1)
				{
					$playerinfo1 = $this->getMatchTeamPlayer((int) ($single->double_team1_player1 ?? 0));
					$playerinfo2 = $this->getMatchTeamPlayer((int) ($single->double_team1_player2 ?? 0));

					foreach ($playerinfo1 as $player)
					{
						$picture1 = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						$matchposition = Text::_($player->position_name) . '<br>';
						$matchplayer1  = $player->firstname . ' ' . $player->lastname;
					}

					foreach ($playerinfo2 as $player)
					{
						$picture2 = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						$matchposition .= Text::_($player->position_name);
						$matchplayer2  = $player->firstname . ' ' . $player->lastname;
					}

					echo '<td>';
					echo $matchposition;
					echo '</td>';
					echo '<td>';
					echo $matchplayer1;
					?>
                    <a href="<?php echo $escape(PersonImageHelper::url($picture1)); ?>" title="<?php echo $matchplayer1; ?>" class="modal">
                        <img src="<?php echo $escape(PersonImageHelper::url($picture1)); ?>" alt="<?php echo $matchplayer1; ?>"
                             width="<?php echo $this->config['player_picture_width']; ?>"/>
                    </a>
					<?PHP
					echo ' / <br>';
					echo $matchplayer2;
					?>
                    <a href="<?php echo $escape(PersonImageHelper::url($picture2)); ?>" title="<?php echo $matchplayer2; ?>" class="modal">
                        <img src="<?php echo $escape(PersonImageHelper::url($picture2)); ?>" alt="<?php echo $matchplayer2; ?>"
                             width="<?php echo $this->config['player_picture_width']; ?>"/>
                    </a>
					<?PHP
					echo '</td>';
				}
				else
				{
					echo '<td>';
					echo '</td>';

					echo '<td>';
					echo '</td>';
				}

				if ($single->double_team2_player1)
				{
					$playerinfo1 = $this->getMatchTeamPlayer((int) ($single->double_team2_player1 ?? 0));
					$playerinfo2 = $this->getMatchTeamPlayer((int) ($single->double_team2_player2 ?? 0));

					foreach ($playerinfo1 as $player)
					{
						$picture1 = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						$matchposition = Text::_($player->position_name) . '<br>';
						$matchplayer1  = $player->firstname . ' ' . $player->lastname;
					}

					foreach ($playerinfo2 as $player)
					{
						$picture2 = MatchPictureResolver::choose(JPATH_SITE, $player->picture ?? '', $player->ppic ?? '', $placeholder);

						$matchposition .= Text::_($player->position_name);
						$matchplayer2  = $player->firstname . ' ' . $player->lastname;
					}

					echo '<td>';
					echo $matchposition;
					echo '</td>';
					echo '<td>';
					echo $matchplayer1;
					?>
                    <a href="<?php echo $escape(PersonImageHelper::url($picture1)); ?>" title="<?php echo $matchplayer1; ?>" class="modal">
                        <img src="<?php echo $escape(PersonImageHelper::url($picture1)); ?>" alt="<?php echo $matchplayer1; ?>"
                             width="<?php echo $this->config['player_picture_width']; ?>"/>
                    </a>
					<?PHP
					echo ' / <br>';
					echo $matchplayer2;
					?>
                    <a href="<?php echo $escape(PersonImageHelper::url($picture2)); ?>" title="<?php echo $matchplayer2; ?>" class="modal">
                        <img src="<?php echo $escape(PersonImageHelper::url($picture2)); ?>" alt="<?php echo $matchplayer2; ?>"
                             width="<?php echo $this->config['player_picture_width']; ?>"/>
                    </a>
					<?PHP
					echo '</td>';
				}
				else
				{
					echo '<td>';
					echo '</td>';

					echo '<td>';
					echo '</td>';
				}

				$result_split1 = explode(";", $single->team1_result_split);
				$result_split2 = explode(";", $single->team2_result_split);

				for ($gp = 0; $gp < $this->project->game_parts; $gp++)
				{
					echo '<td>';
					echo $result_split1[$gp] . ':' . $result_split2[$gp];
					echo '</td>';

					if (is_numeric($result_split1[$gp]))
					{
						if ($result_split1[$gp] > $result_split2[$gp])
						{
							$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['SETS1'] += 1;
						}
						else
						{
							$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['SETS2'] += 1;
						}

						if (empty($tie_break_set))
						{
							$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES1'] += $result_split1[$gp];
							$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES2'] += $result_split2[$gp];
						}
						else
						{
							if ($tie_break_set != $gp)
							{
								$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES1'] += $result_split1[$gp];
								$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES2'] += $result_split2[$gp];
							}
							else
							{
								if ($result_split1[$gp] > $result_split2[$gp])
								{
									$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES1'] += 1;
								}
								else
								{
									$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['GAMES2'] += 1;
								}
							}
						}
					}
				}

				if ($single->team1_result > $single->team2_result)
				{
					$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['POINTS1'] += 1;
				}
				else
				{
					$complete_results['COM_SPORTSMANAGEMENT_DOUBLE']['POINTS2'] += 1;
				}


				echo '</tr>';
			}
		}


		?>

    </table>

    <h3><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS'); ?></h3>
    <table class="table table-striped ">
        <tr style="">
            <th></th>
            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS_POINTS'); ?></th>
            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS_SETS'); ?></th>
            <th><?php echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS_GAMES'); ?></th>
        </tr>

		<?PHP
		$all_over_points_1 = 0;
		$all_over_points_2 = 0;
		$all_over_sets_1   = 0;
		$all_over_sets_2   = 0;
		$all_over_games_1  = 0;
		$all_over_games_2  = 0;

		foreach ($complete_results as $key => $value)
		{
			echo '<tr>';
			echo '<td>';
			echo Text::_($key);
			echo '</td>';
			echo '<td>';
			echo $value['POINTS1'] . ':' . $value['POINTS2'];
			echo '</td>';
			echo '<td>';
			echo $value['SETS1'] . ':' . $value['SETS2'];
			echo '</td>';
			echo '<td>';
			echo $value['GAMES1'] . ':' . $value['GAMES2'];
			echo '</td>';
			echo '</tr>';

			$all_over_points_1 += $value['POINTS1'];
			$all_over_points_2 += $value['POINTS2'];
			$all_over_sets_1   += $value['SETS1'];
			$all_over_sets_2   += $value['SETS2'];
			$all_over_games_1  += $value['GAMES1'];
			$all_over_games_2  += $value['GAMES2'];
		}

		echo '<tr>';
		echo '<td>';
		echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS_ALL_OVER_AGO');
		echo '</td>';
		echo '<td>';
		echo $all_over_points_1 . ':' . $all_over_points_2;
		echo '</td>';
		echo '<td>';
		echo $all_over_sets_1 . ':' . $all_over_sets_2;
		echo '</td>';
		echo '<td>';
		echo $all_over_games_1 . ':' . $all_over_games_2;
		echo '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<td>';
		echo Text::_('COM_SPORTSMANAGEMENT_MATCHREPORT_TENNIS_RESULTS_ALL_OVER_AFTER');
		echo '</td>';
		echo '<td>';
		echo $all_over_points_1 . ':' . $all_over_points_2;
		echo '</td>';
		echo '<td>';
		echo $all_over_sets_1 . ':' . $all_over_sets_2;
		echo '</td>';
		echo '<td>';
		echo $all_over_games_1 . ':' . $all_over_games_2;
		echo '</td>';
		echo '</tr>';

		?>

    </table>
	<?PHP
	?>

</div>
