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

    /**
     * Interpret a positive Joomla identifier without truncating malformed values.
     * @param mixed $value Decimal ID or ID:alias, never a boolean, float or structured value.
     * @return int Positive ID, or zero for an invalid value.
     */
    public function selectionId(mixed $value): int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/^([0-9]+)(?::[^:\s,;]+)?$/D', trim((string) $value), $matches)) {
            return 0;
        }

        $digits = ltrim($matches[1], '0');
        $id = $digits === '' ? false : filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Decode the historical project,team list for one project.
     * @param string $raw Stored semicolon-separated selections.
     * @param int $projectId Owning project.
     * @return array<int,int> Valid team IDs in stored order, including repeated entries.
     */
    public function projectTeamSelections(string $raw, int $projectId): array
    {
        return $projectId > 0 ? ($this->selectionMap($raw, true)[$projectId] ?? []) : [];
    }

    /**
     * Decode stored project/team pairs for member profiles, editors and bonus scoring.
     * @param string $raw Semicolon-separated project,team pairs.
     * @param bool $multiple Retain all teams, or the latest selection for each project.
     * @return array<int,int|array<int,int>> Valid selections grouped by project.
     */
    public function selectionMap(string $raw, bool $multiple = false): array
    {
        $result = [];
        foreach (explode(';', $raw) as $entry) {
            $pair = explode(',', $entry);
            if (count($pair) !== 2) {
                continue;
            }

            $projectId = $this->selectionId($pair[0]);
            $teamId = $this->selectionId($pair[1]);
            if ($projectId <= 0 || $teamId <= 0) {
                continue;
            }

            if ($multiple) {
                $result[$projectId][] = $teamId;
            } else {
                $result[$projectId] = $teamId;
            }
        }

        return $result;
    }

    /**
     * Read a configured ID list, keeping flat-entry and nested-results contracts distinct.
     * @param mixed $value Configured scalar or array of selectors.
     * @param bool $allowNested Whether nested arrays from results configuration are accepted.
     * @param int $depth Internal depth guard for malformed recursively nested arrays.
     * @return array<int,int> Distinct positive identifiers in their original order.
     */
    public function selectionIds(mixed $value, bool $allowNested = false, int $depth = 0): array
    {
        if ($depth > 16 || (!is_array($value) && !is_string($value) && !is_int($value))) {
            return [];
        }

        $parts = is_array($value) ? $value : (preg_split('/[;,\s]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $ids = [];
        foreach ($parts as $part) {
            if ($allowNested && is_array($part)) {
                foreach ($this->selectionIds($part, true, $depth + 1) as $id) {
                    $ids[$id] = $id;
                }
                continue;
            }

            $id = $this->selectionId($part);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /**
     * Interpret the raw database switch exactly as the native site database binding does.
     * @param mixed $value Unfiltered Joomla request value.
     * @return int Supported database selector zero or one.
     */
    public function databaseSelector(mixed $value): int
    {
        return $value === 1 || (is_string($value) && strlen($value) <= 64
            && preg_match('/^0*1$/D', $value) === 1) ? 1 : 0;
    }

    /**
     * Evaluate the champion prediction with the configured awarded points.
     * @param int $teamId Selected project team, or zero.
     * @param object|null $settings Enabled champion evaluation, or null.
     * @return int|false Awarded points, or false if no champion is configured.
     */
    public function championPoints(int $teamId, ?object $settings): int|false
    {
        $champion = $this->selectionId($settings->league_champ ?? null);
        if ($champion <= 0) {
            return false;
        }

        return $teamId === $champion ? (int) ($settings->points_tipp_champ ?? 0) : 0;
    }

    /**
     * Evaluate one final-four team only when four distinct teams are configured.
     * @param int $teamId Selected project team, or zero.
     * @param object|null $settings Enabled final-four evaluation, or null.
     * @return int|false Awarded points, or false when evaluation is incomplete.
     */
    public function final4Points(int $teamId, ?object $settings): int|false
    {
        $teams = array_map(fn(string $value): int => $this->selectionId($value),
            explode(',', (string) ($settings->league_final4 ?? '')));
        if (count($teams) !== 4 || in_array(0, $teams, true) || count(array_unique($teams)) !== 4) {
            return false;
        }

        return in_array($teamId, $teams, true) ? (int) ($settings->points_tipp_final4 ?? 0) : 0;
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
