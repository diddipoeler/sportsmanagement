<?php
/**
 * Native ranking table rows; included with renderer context.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\TeamPresentationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
?>
            <tbody>
            <?php foreach ($ranking as $projectTeamId => $rankingTeam) : ?>
                <?php
                $projectTeamId = (int) $projectTeamId;
                $team = ($rankingContext['teams'] ?? $this->teams)[$projectTeamId] ?? null;
                if (!$team || !is_object($rankingTeam)) {
                    continue;
                }

                $displayTeam = clone $team;
                $rankingName = trim((string) ($rankingTeam->teamname ?? ''));
                if ($rankingName !== '') {
                    $displayTeam->name = $rankingName;
                }

                $teamId = (int) ($displayTeam->id ?? $displayTeam->team_id ?? 0);
                $isFavourite = in_array($teamId, ($rankingContext['favteams'] ?? $this->favteams), true);
                $rank = (int) ($rankingTeam->rank ?? 0);
                $previous = ($rankingContext['previousRanking'] ?? $this->previousRanking)[$divisionId][$projectTeamId] ?? null;
                $color = RankingPresentationHelper::colorForRank($rank, $colors);
                $background = RankingPresentationHelper::cellBackground($color);
                $colorWholeRow = !empty(($rankingContext['config'] ?? $this->config)['use_background_row_color']);
                $rowStyle = $colorWholeRow ? $background : '';
                $rankStyle = $background;
                $cellStyle = $rowStyle !== '' ? ' style="' . $this->escape($rowStyle) . '"' : '';
                ?>
                <tr class="team<?php echo $projectTeamId; ?>"<?php echo $rowStyle !== '' ? ' style="' . $this->escape($rowStyle) . '"' : ''; ?>>
                    <td class="text-end"<?php echo $rankStyle !== '' ? ' style="' . $this->escape($rankStyle) . '"' : ''; ?>>
                        <?php echo $rank > 0 ? $rank : '&nbsp;'; ?>
                    </td>
                    <?php if ($showLastRank) : ?>
                        <td class="text-center"<?php echo $cellStyle; ?>><?php echo RankingPresentationHelper::trend($rankingTeam, is_object($previous) ? $previous : null); ?></td>
                        <td class="text-end"<?php echo $cellStyle; ?>><?php echo is_object($previous) && isset($previous->rank) ? (int) $previous->rank : '&nbsp;'; ?></td>
                    <?php endif; ?>
                    <?php if ($showLogo) : ?>
                        <td class="text-center"<?php echo $cellStyle; ?>>
                            <?php echo $teamIcon($displayTeam, $tableId . '-team-' . $teamId); ?>
                        </td>
                    <?php endif; ?>
                    <td class="text-nowrap"<?php echo $cellStyle; ?>>
                        <?php
                        echo TeamPresentationHelper::formatName(
                            $displayTeam,
                            $tableId . '-',
                            ($rankingContext['config'] ?? $this->config),
                            $isFavourite,
                            $this->project,
                            ($rankingContext['cfg_which_database'] ?? $this->cfg_which_database),
                            ($rankingContext['season_id'] ?? $this->season_id),
                            nativeDisclosure: true,
                            modernActionIcons: true
                        );
                        if (!empty(($rankingContext['config'] ?? $this->config)['show_unique_id']) && trim((string) ($displayTeam->unique_id ?? '')) !== '') {
                            echo ' (' . $this->escape((string) $displayTeam->unique_id) . ')';
                        }
                        ?>
                    </td>

                    <?php foreach (($rankingContext['columns'] ?? $this->columns) as $column) : ?>
                        <?php
                        $code = (string) $column['code'];
                        $value = RankingPresentationHelper::value($rankingTeam, $code);
                        $mode = match ($code) {
                            'WINS' => 1,
                            'TIES', 'DRAWS' => 2,
                            'LOSSES' => 3,
                            default => 0,
                        };
                        if ($mode > 0 && !empty(($rankingContext['config'] ?? $this->config)['show_wdl_teamplan_link'])) {
                            $value = HTMLHelper::link(
                                SiteRouteHelper::view('teamplan', [
                                    'cfg_which_database' => ($rankingContext['cfg_which_database'] ?? $this->cfg_which_database),
                                    's' => ($rankingContext['season_id'] ?? $this->season_id),
                                    'p' => (string) ($this->project->slug ?? $this->project->id ?? ''),
                                    'tid' => (string) ($displayTeam->team_slug ?? $teamId),
                                    'division' => $divisionId,
                                    'mode' => $mode,
                                    'ptid' => (string) ($displayTeam->projectteam_slug ?? $projectTeamId),
                                ]),
                                $value
                            );
                        }
                        ?>
                        <td class="text-end text-nowrap"<?php echo $cellStyle; ?>><?php echo $value !== '' ? $value : '&nbsp;'; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
