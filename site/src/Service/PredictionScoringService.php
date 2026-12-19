<?php
/**
 * Stateless scoring and standing rules for native and compatibility prediction callers.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class PredictionScoringService
{
    /** Determine whether a result contains the actual and predicted values required for its mode. */
    public function canScore(object $project, object $result): bool
    {
        if (!isset($result->team1_result, $result->team2_result)) {
            return false;
        }

        return (int) ($project->mode ?? 0) !== 0
            ? isset($result->tipp)
            : isset($result->tipp_home, $result->tipp_away);
    }

    /**
     * Score standard or Toto predictions with the current game's round overrides.
     * @param object $project Prediction project and points configuration.
     * @param object $result Actual and predicted scores.
     * @param array $roundRatings Published ratings indexed by round ID.
     * @return int Awarded points.
     */
    public function scoreResult(object $project, object $result, array $roundRatings = []): int
    {
        if (!$this->canScore($project, $result)) {
            return 0;
        }

        if ((int) ($project->mode ?? 0) !== 0) {
            $correct = ($result->team1_result > $result->team2_result && (string) $result->tipp === '1')
                || ($result->team1_result < $result->team2_result && (string) $result->tipp === '2')
                || ($result->team1_result == $result->team2_result && (string) $result->tipp === '0');

            return $correct ? (int) ($project->points_tipp ?? 0) : 0;
        }

        $joker = !empty($result->joker);
        $roundId = (int) ($result->matchRoundId ?? 0);
        if (!$joker && $roundId > 0 && isset($roundRatings[$roundId])) {
            return $this->scoreStandard($roundRatings[$roundId], $result);
        }

        $suffix = $joker ? '_joker' : '';
        $rating = (object) [
            'points_tipp' => (int) ($project->{'points_tipp' . $suffix} ?? 0),
            'points_correct_result' => (int) ($project->{'points_correct_result' . $suffix} ?? 0),
            'points_correct_diff' => (int) ($project->{'points_correct_diff' . $suffix} ?? 0),
            'points_correct_draw' => (int) ($project->{'points_correct_draw' . $suffix} ?? 0),
            'points_correct_tendence' => (int) ($project->{'points_correct_tendence' . $suffix} ?? 0),
        ];

        return $this->scoreStandard($rating, $result);
    }

    /** Apply standard scoring in the established exact, draw, difference, tendency and participation order. */
    public function scoreStandard(object $rating, object $result): int
    {
        if (!isset($result->team1_result, $result->team2_result, $result->tipp_home, $result->tipp_away)) {
            return 0;
        }
        if ($result->team1_result == $result->tipp_home && $result->team2_result == $result->tipp_away) {
            return (int) ($rating->points_correct_result ?? 0);
        }
        if ($result->team1_result == $result->team2_result
            && ($result->team1_result - $result->team2_result) == ($result->tipp_home - $result->tipp_away)) {
            return (int) ($rating->points_correct_draw ?? 0);
        }
        if (($result->team1_result - $result->team2_result) == ($result->tipp_home - $result->tipp_away)) {
            return (int) ($rating->points_correct_diff ?? 0);
        }
        if ((($result->team1_result - $result->team2_result) > 0 && ($result->tipp_home - $result->tipp_away) > 0)
            || (($result->team1_result - $result->team2_result) < 0 && ($result->tipp_home - $result->tipp_away) < 0)) {
            return (int) ($rating->points_correct_tendence ?? 0);
        }

        return (int) ($rating->points_tipp ?? 0);
    }

    /** Compare aggregate rows by the configured ranking criteria and then by name. */
    public function compareRows(array $a, array $b, array $config): int
    {
        $keys = [];
        for ($i = 1; $i <= 5; $i++) {
            $value = (string) ($config['sort_order_' . $i] ?? '');
            if ($value !== '') {
                $keys[] = $value;
            }
        }
        $keys = $keys ?: ['points', 'correct_tips', 'correct_diffs', 'correct_tend', 'count_tips_p'];

        foreach ($keys as $key) {
            $result = match ($key) {
                'points' => (int) ($b['totalPoints'] ?? 0) <=> (int) ($a['totalPoints'] ?? 0),
                'correct_tips', 'correct_tipps' => (int) ($b['totalTop'] ?? 0) <=> (int) ($a['totalTop'] ?? 0),
                'correct_diffs' => (int) ($b['totalDiff'] ?? 0) <=> (int) ($a['totalDiff'] ?? 0),
                'correct_tend' => (int) ($b['totalTend'] ?? 0) <=> (int) ($a['totalTend'] ?? 0),
                'count_tips_p' => (int) ($b['predictionsCount'] ?? 0) <=> (int) ($a['predictionsCount'] ?? 0),
                'count_tips_m' => (int) ($a['predictionsCount'] ?? 0) <=> (int) ($b['predictionsCount'] ?? 0),
                default => 0,
            };

            if ($result !== 0) {
                return $result;
            }
        }

        return strcasecmp((string) ($a['membernameAtoZ'] ?? ''), (string) ($b['membernameAtoZ'] ?? ''));
    }

    /** Sort without losing member keys and preserve the historical dash for equal-point ranks. */
    public function rankMembers(array $rows, array $config): array
    {
        uasort($rows, fn (array $a, array $b): int => $this->compareRows($a, $b, $config));

        $position = 0;
        $previousPoints = null;
        foreach ($rows as $key => $row) {
            $position++;
            $points = (int) ($row['totalPoints'] ?? 0);
            $rows[$key]['rank'] = $previousPoints !== null && $points === $previousPoints ? '-' : $position;
            $previousPoints = $points;
        }

        return $rows;
    }
}
