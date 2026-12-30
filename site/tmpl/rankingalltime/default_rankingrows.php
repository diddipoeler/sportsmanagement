<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage rankingalltime
 * @file       default_rankingrows.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die('Restricted access');
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\HtmlPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\TeamPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\TeamLogoHelper;

$current  = $this->current;
$previous = $this->previousRanking[$this->division] ?? [];
$config   = $this->tableconfig;
$temprank = 0;
$columns = RankingPresentationHelper::columns($config);
$project = $this->project ?? null;
$favourites = array_map('intval', explode(',', (string) ($project->fav_team ?? '')));
$logoSetting = (string) ($config['show_logo_small_table'] ?? 'no_logo');
$showLastRank = !empty($config['last_ranking']);
$showLogo = $logoSetting !== 'no_logo';
$ref_won = $ref_lost = 0;
foreach ($current as $leader) {
    if ((int) ($leader->rank ?? 0) === 1) {
        $ref_won = (int) ($leader->cnt_won ?? 0);
        $ref_lost = (int) ($leader->cnt_lost ?? 0);
        break;
    }
}

foreach ($current as $ptid => $team)
{
	if (!isset($this->teams[$ptid])) { continue; }
    $displayTeam = $this->teams[$ptid];
    $rank = (int) ($team->rank ?? 0);
    $format = "%s";
    $isFavTeam = in_array((int) ($displayTeam->id ?? 0), $favourites, true);
    $color = RankingPresentationHelper::colorForRank($rank, $this->colors);
    $textStyle = '';
    if ($isFavTeam && (int) ($project->fav_team_highlight_type ?? 0) === 1) {
        $favColor = RankingPresentationHelper::safeColor((string) ($project->fav_team_color ?? ''));
        if ($favColor !== '') {
            $color = $favColor;
        }
        $textColor = RankingPresentationHelper::safeColor((string) ($project->fav_team_text_color ?? ''));
        $textStyle = (!empty($project->fav_team_text_bold) ? 'font-weight:bold;' : '')
            . ($textColor !== '' ? 'color:' . $textColor . ';--bs-table-color:' . $textColor . ';' : '');
    }
    $background = RankingPresentationHelper::cellBackground($color);
    $rowBackground = !empty($config['use_background_row_color']) ? $background : '';
    $cellStyle = $rowBackground . $textStyle;
    $rankStyle = $background . $textStyle;
    $cellAttribute = $cellStyle !== '' ? ' style="' . $this->escape($cellStyle) . '"' : '';
    $rankAttribute = $rankStyle !== '' ? ' style="' . $this->escape($rankStyle) . '"' : '';
    $old = $previous[$ptid] ?? null;
    $target = 'rankingalltime-' . (int) $this->division . '-' . (int) $ptid;
    ?>
    <tr>
        <td class="rankingrow_rank text-end text-nowrap"<?php echo $rankAttribute; ?>><?php echo $rank !== $temprank ? $rank : '–'; ?></td>
        <?php if ($showLastRank) : ?>
            <td class="rankingrow_lastrankimg"<?php echo $cellAttribute; ?>><?php echo RankingPresentationHelper::trend($team, is_object($old) ? $old : null); ?></td>
            <td class="rankingrow_lastrank text-end"<?php echo $cellAttribute; ?>><?php echo isset($old->rank) ? (int) $old->rank : ''; ?></td>
        <?php endif; ?>
        <?php if ($showLogo) : ?>
            <td class="rankingrow_logo"<?php echo $cellAttribute; ?>>
                <?php
                $flag = static fn (): string => CountryPresentationHelper::flag((string) ($displayTeam->country ?? ''));
                $logo = fn (string $property): string => TeamLogoHelper::renderVariant(
                    $displayTeam, $property, $target,
                    max(1, (int) ($config['team_picture_width'] ?? 20)),
                    $this->modalwidth, $this->modalheight,
                    (int) ($this->overallconfig['use_jquery_modal'] ?? 0)
                );
                echo match ($logoSetting) {
                    'country_flag' => $flag(),
                    'logo_small_country_flag' => $logo('logo_small') . ' ' . $flag(),
                    'country_flag_logo_small' => $flag() . ' ' . $logo('logo_small'),
                    'logo_middle' => $logo('logo_middle'),
                    'logo_big' => $logo('logo_big'),
                    default => $logo('logo_small'),
                };
                ?>
            </td>
        <?php endif; ?>
        <td class="rankingrow_teamname text-nowrap"<?php echo $cellAttribute; ?>>
            <?php
            $nameConfig = $config;
            $nameConfig['highlight_fav'] = $isFavTeam ? 1 : 0;
            echo TeamPresentationHelper::formatName(
                $displayTeam, $target . '-', $nameConfig, $isFavTeam, $project,
                $this->databaseSelector, (int) ($displayTeam->season_id ?? 0),
                nativeDisclosure: true,
                modernActionIcons: true
            );
            if (trim((string) ($displayTeam->unique_id ?? '')) !== '') {
                echo ' (' . $this->escape((string) $displayTeam->unique_id) . ')';
            }
            ?>
        </td>
    <?php

	/** START OPTIONAL COLUMNS DISPLAY */
	foreach ($columns as $column)
	{
		switch ($column['code'])
		{
			case 'PLAYED':
				echo '<td class="rankingrow_played" ';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->cnt_matches);
				echo '</td>';
				echo "\n";
				break;

			case 'WINS':
				echo '<td class="rankingrow" ';

				echo $cellAttribute;

				echo '>';

				if (!empty($config['show_wdl_teamplan_link']))
				{
					//				    $routeparameter['mode'] = 1;
					//                    $teamplan_link  = RouteHelper::getSportsmanagementRoute('teamplan',$routeparameter);
					//					echo HTMLHelper::link($teamplan_link, $team->cnt_won);
					printf($format, $team->cnt_won);
				}
				else
				{
					printf($format, $team->cnt_won);
				}

				echo '</td>';
				echo "\n";
				break;

			case 'TIES':
				echo '<td class="rankingrow" ';

				echo $cellAttribute;

				echo '>';

				if (!empty($config['show_wdl_teamplan_link']))
				{
					//				    $routeparameter['mode'] = 2;
					//                    $teamplan_link  = RouteHelper::getSportsmanagementRoute('teamplan',$routeparameter);
					//					echo HTMLHelper::link($teamplan_link, $team->cnt_draw);
					printf($format, $team->cnt_draw);
				}
				else
				{
					printf($format, $team->cnt_draw);
				}

				echo '</td>';
				echo "\n";
				break;

			case 'LOSSES':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';

				if (!empty($config['show_wdl_teamplan_link']))
				{
					//				    $routeparameter['mode'] = 3;
					//                    $teamplan_link  = RouteHelper::getSportsmanagementRoute('teamplan',$routeparameter);
					//					echo HTMLHelper::link($teamplan_link, $team->cnt_lost);
					printf($format, $team->cnt_lost);
				}
				else
				{
					printf($format, $team->cnt_lost);
				}

				echo '</td>';
				echo "\n";
				break;

			case 'WOT':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->cnt_wot);
				echo '</td>';
				echo "\n";
				break;

			case 'WSO':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->cnt_wso);
				echo '</td>';
				echo "\n";
				break;

			case 'LOT':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->cnt_lot);
				echo '</td>';
				echo "\n";
				break;

			case 'LSO':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->cnt_lso);
				echo '</td>';
				echo "\n";
				break;

			case 'WINPCT':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%.3F", ($team->winpct())));
				echo '</td>';
				echo "\n";
				break;

			case 'GB':

				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, round((($ref_won - $team->cnt_won) - ($ref_lost - $team->cnt_lost)) / 2, 1));
				echo '</td>';
				echo "\n";

				break;

			case 'LEGS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s:%s", $team->sum_team1_legs, $team->sum_team2_legs));
				echo '</td>';
				echo "\n";
				break;

			case 'LEGS_DIFF':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->diff_team_legs);
				echo '</td>';
				echo "\n";
				break;

			case 'BALLS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s:%s", $team->sum_team1_balls, $team->sum_team2_balls));
				echo '</td>';
				echo "\n";
				break;

			case 'BALLS_DIFF':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->diff_team_balls);
				echo '</td>';
				echo "\n";
				break;

			case 'LEGS_RATIO':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$legsratio = round(($team->legsRatio()), 2);
				printf($format, $legsratio);
				echo '</td>';
				echo "\n";
				break;

			case 'SCOREFOR':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s", $team->sum_team1_result));
				echo '</td>';
				echo "\n";
				break;

			case 'SCOREAGAINST':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s", $team->sum_team2_result));
				echo '</td>';
				echo "\n";
				break;

			case 'SCOREPCT':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$scorepct = round(($team->scorePct()), 2);
				printf($format, $scorepct);

				echo '</td>';
				echo "\n";
				break;

			case 'RESULTS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s" . ":" . "%s", $team->sum_team1_result, $team->sum_team2_result));
				echo '</td>';
				echo "\n";
				break;

			case 'DIFF':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->diff_team_results);
				echo '</td>';
				echo "\n";
				break;

			case 'POINTS':
				echo '<td class="rankingrow_points"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->getPoints());
				echo '</td>';
				echo "\n";
				break;

			case 'NEGPOINTS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->neg_points);
				echo '</td>';
				echo "\n";
				break;

			case 'OLDNEGPOINTS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, sprintf("%s" . ":" . "%s", $team->getPoints(), $team->neg_points));
				echo '</td>';
				echo "\n";
				break;

			case 'POINTS_RATIO':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$pointsratio = round(($team->pointsRatio()), 2);
				printf($format, $pointsratio);
				echo '</td>';
				echo "\n";
				break;

			case 'BONUS':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				printf($format, $team->bonus_points);
				echo '</td>';
				echo "\n";
				break;

			case 'START':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';

				$start = $this->escape((string) ($displayTeam->start_points ?? 0));
                if (!empty($displayTeam->start_points) && !empty($config['show_manipulations'])) {
                    echo '<span title="' . $this->escape(Text::_('COM_SPORTSMANAGEMENT_START') . ': ' . (string) ($displayTeam->reason ?? '')) . '">' . $start . '</span>';
                } else {
                    echo $start;
                }

				echo '</td>';
				echo "\n";
				break;

			case 'QUOT':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$pointsquot = number_format($team->pointsQuot(), 3, ",", ".");
				printf($format, $pointsquot);
				echo '</td>';
				echo "\n";
				break;

			case 'TADMIN':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				echo $this->escape((string) ($displayTeam->username ?? ''));
				echo '</td>';
				echo "\n";
				break;

			case 'GFA':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$gfa = round(($team->getGFA()), 2);
				printf($format, $gfa);

				echo '</td>';
				echo "\n";
				break;

			case 'GAA':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$gaa = round(($team->getGAA()), 2);
				printf($format, $gaa);

				echo '</td>';
				echo "\n";
				break;

			case 'PPG':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$gaa = round(($team->getPPG()), 2);
				printf($format, $gaa);

				echo '</td>';
				echo "\n";
				break;

			case 'PPP':
				echo '<td class="rankingrow"';

				echo $cellAttribute;

				echo '>';
				$gaa = round(($team->getPPP()), 2);
				printf($format, $gaa);

				echo '</td>';
				echo "\n";
				break;

			case 'LASTGAMES':
				echo '<td class="rankingrow lastgames"';

				echo $cellAttribute;

				echo '>';

				foreach (($this->previousgames[$ptid] ?? []) as $g)
				{
					$txt = (string) ($this->teams[$g->projectteam1_id]->name ?? '') . ' [ ' . (string) ($g->team1_result ?? '') . ' - ' . (string) ($g->team2_result ?? '') . ' ] ' . (string) ($this->teams[$g->projectteam2_id]->name ?? '');
					$attribs = array('title' => $txt);

					if (!$img = HtmlPresentationHelper::getThumbUpDownImg($g, $ptid, $attribs))
					{
						continue;
					}


					$attr = [];
					switch (SportsManagementHelper::getTeamMatchResult($g, $ptid))
					{
						case -1:
							$attr = array('class' => 'thumblost');
							break;
						case 0:
							$attr = array('class' => 'thumbdraw');
							break;
						case 1:
							$attr = array('class' => 'thumbwon');
							break;
					}

					$url = SiteRouteHelper::view('matchreport', ['p' => $g->project_slug, 'mid' => $g->slug]);
					echo HTMLHelper::link($url, $img, $attr);
				}

				echo '</td>';
				echo "\n";
				break;
            default:
                echo '<td class="rankingrow"' . $cellAttribute . '>' . RankingPresentationHelper::value($team, $column['code']) . '</td>';
                break;
		}
	}

	echo '</tr>';
	echo "\n";
	$temprank = $rank;
}
