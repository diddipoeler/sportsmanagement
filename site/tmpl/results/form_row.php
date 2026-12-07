<?php
/**
 * Native result editor match rows; included within the authorised editor.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Diddipoeler\Component\SportsManagement\Site\Helper\NamePresentationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
?>
                        <?php foreach ($this->matches as $match) : ?>
                            <?php
                            $matchId = (int) ($match->id ?? 0);
                            $homeProjectTeamId = (int) ($match->projectteam1_id ?? 0);
                            $awayProjectTeamId = (int) ($match->projectteam2_id ?? 0);
                            $homeTeam = $this->teams[$homeProjectTeamId] ?? null;
                            $awayTeam = $this->teams[$awayProjectTeamId] ?? null;
                            if ($matchId <= 0 || !$homeTeam || !$awayTeam) {
                                continue;
                            }

                            $allowed = !empty($match->allowed);
                            $disabled = $allowed ? '' : ' disabled';
                            $dateValue = substr((string) ($match->match_date ?? ''), 0, 10);
                            $timeValue = substr((string) ($match->match_date ?? ''), 11, 5);
                            $homeSplits = explode(';', (string) ($match->team1_result_split ?? ''));
                            $awaySplits = explode(';', (string) ($match->team2_result_split ?? ''));
                            $partCount = max($gameParts, count($homeSplits), count($awaySplits));
                            ?>
                            <tr data-match-id="<?php echo $matchId; ?>"<?php echo $allowed ? '' : ' class="table-secondary"'; ?>>
                                <td class="text-center">
                                    <input
                                        class="form-check-input result-row-selector"
                                        type="checkbox"
                                        name="cid[]"
                                        value="<?php echo $matchId; ?>"
                                        aria-label="<?php echo $this->escape(Text::sprintf('COM_SPORTSMANAGEMENT_ADMIN_MATCH_SAVED', $matchId)); ?>"
                                        <?php echo $disabled; ?>
                                    >
                                </td>

                                <?php if ($showMatchNumber) : ?>
                                    <td>
                                        <input
                                            class="form-control form-control-sm result-edit-field"
                                            type="text"
                                            name="match_number<?php echo $matchId; ?>"
                                            value="<?php echo $this->escape((string) ($match->match_number ?? '')); ?>"
                                            <?php echo $disabled; ?>
                                        >
                                    </td>
                                <?php endif; ?>

                                <?php if ($showMatchDate) : ?>
                                    <td>
                                        <input
                                            class="form-control form-control-sm result-edit-field"
                                            type="date"
                                            name="match_date<?php echo $matchId; ?>"
                                            value="<?php echo $this->escape($dateValue); ?>"
                                            <?php echo $disabled; ?>
                                        >
                                    </td>
                                <?php endif; ?>

                                <?php if ($showMatchTime) : ?>
                                    <td>
                                        <input
                                            class="form-control form-control-sm result-edit-field"
                                            type="time"
                                            name="match_time<?php echo $matchId; ?>"
                                            value="<?php echo $this->escape($timeValue); ?>"
                                            <?php echo $disabled; ?>
                                        >
                                    </td>
                                <?php endif; ?>

                                <td class="text-end">
                                    <?php echo NamePresentationHelper::team($homeTeam, $nameFormat); ?>
                                </td>
                                <td class="text-center text-nowrap">
                                    <?php if (!$useLegs) : ?>
                                        <div class="d-inline-flex align-items-center gap-1">
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                inputmode="decimal"
                                                name="team1_result<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team1_result ?? '')); ?>"
                                                <?php echo $disabled; ?>
                                            >
                                            <span><?php echo $this->escape((string) ($this->config['seperator'] ?? ':')); ?></span>
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                inputmode="decimal"
                                                name="team2_result<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team2_result ?? '')); ?>"
                                                <?php echo $disabled; ?>
                                            >
                                        </div>
                                    <?php else : ?>
                                        <span class="badge bg-secondary">
                                            <?php echo $this->escape((string) ($match->team1_result ?? '')); ?>
                                            <?php echo $this->escape((string) ($this->config['seperator'] ?? ':')); ?>
                                            <?php echo $this->escape((string) ($match->team2_result ?? '')); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo NamePresentationHelper::team($awayTeam, $nameFormat); ?></td>

                                <?php if ($gameParts > 0 || $useLegs) : ?>
                                    <td>
                                        <details>
                                            <summary><?php echo Text::_('COM_SPORTSMANAGEMENT_ADMIN_EDIT_MATRIX_ROUNDS_PART_RESULT'); ?></summary>
                                            <div class="mt-2 d-grid gap-1">
                                                <?php for ($part = 0; $part < $partCount; $part++) : ?>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <span class="small text-muted" style="width:2rem"><?php echo $part + 1; ?>.</span>
                                                        <input
                                                            class="form-control form-control-sm text-center result-edit-field"
                                                            style="width:4.5rem"
                                                            inputmode="decimal"
                                                            name="team1_result_split<?php echo $matchId; ?>[]"
                                                            value="<?php echo $this->escape((string) ($homeSplits[$part] ?? '')); ?>"
                                                            <?php echo $disabled; ?>
                                                        >
                                                        <span><?php echo $this->escape((string) ($this->config['seperator'] ?? ':')); ?></span>
                                                        <input
                                                            class="form-control form-control-sm text-center result-edit-field"
                                                            style="width:4.5rem"
                                                            inputmode="decimal"
                                                            name="team2_result_split<?php echo $matchId; ?>[]"
                                                            value="<?php echo $this->escape((string) ($awaySplits[$part] ?? '')); ?>"
                                                            <?php echo $disabled; ?>
                                                        >
                                                    </div>
                                                <?php endfor; ?>
                                            </div>
                                        </details>
                                    </td>
                                <?php endif; ?>

                                <?php if ($allowAddTime) : ?>
                                    <td>
                                        <select
                                            class="form-select form-select-sm result-edit-field"
                                            name="match_result_type<?php echo $matchId; ?>"
                                            <?php echo $disabled; ?>
                                        >
                                            <option value="0"<?php echo (int) ($match->match_result_type ?? 0) === 0 ? ' selected' : ''; ?>>
                                                <?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_REGULAR_TIME'); ?>
                                            </option>
                                            <option value="1"<?php echo (int) ($match->match_result_type ?? 0) === 1 ? ' selected' : ''; ?>>
                                                <?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_OVERTIME'); ?>
                                            </option>
                                            <option value="2"<?php echo (int) ($match->match_result_type ?? 0) === 2 ? ' selected' : ''; ?>>
                                                <?php echo Text::_('COM_SPORTSMANAGEMENT_RESULTS_SHOOTOUT'); ?>
                                            </option>
                                        </select>
                                        <div class="mt-2 d-flex gap-1">
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                name="team1_result_ot<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team1_result_ot ?? '')); ?>"
                                                placeholder="OT"
                                                <?php echo $disabled; ?>
                                            >
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                name="team2_result_ot<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team2_result_ot ?? '')); ?>"
                                                placeholder="OT"
                                                <?php echo $disabled; ?>
                                            >
                                        </div>
                                        <div class="mt-1 d-flex gap-1">
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                name="team1_result_so<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team1_result_so ?? '')); ?>"
                                                placeholder="SO"
                                                <?php echo $disabled; ?>
                                            >
                                            <input
                                                class="form-control form-control-sm text-center result-edit-field"
                                                style="width:4.5rem"
                                                name="team2_result_so<?php echo $matchId; ?>"
                                                value="<?php echo $this->escape((string) ($match->team2_result_so ?? '')); ?>"
                                                placeholder="SO"
                                                <?php echo $disabled; ?>
                                            >
                                        </div>
                                    </td>
                                <?php endif; ?>

                                <td>
                                    <input
                                        class="form-control form-control-sm text-end result-edit-field"
                                        style="width:6rem"
                                        type="number"
                                        min="0"
                                        name="crowd<?php echo $matchId; ?>"
                                        value="<?php echo (int) ($match->crowd ?? 0); ?>"
                                        <?php echo $disabled; ?>
                                    >
                                </td>
                            </tr>

                            <?php foreach ([
                                'result_type',
                                'round_id',
                                'division_id',
                                'projectteam1_id',
                                'projectteam2_id',
                                'team1_single_matchpoint',
                                'team2_single_matchpoint',
                                'team1_single_sets',
                                'team2_single_sets',
                                'team1_single_games',
                                'team2_single_games',
                                'content_id',
                            ] as $hiddenField) : ?>
                                <input
                                    type="hidden"
                                    name="<?php echo $hiddenField . $matchId; ?>"
                                    value="<?php echo $this->escape((string) ($match->{$hiddenField} ?? '0')); ?>"
                                >
                            <?php endforeach; ?>
                        <?php endforeach; ?>
