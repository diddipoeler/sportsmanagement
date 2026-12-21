<?php
/**
 * Validated values for the native administrator match-list editor.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;

final class MatchShortForm
{
    /**
     * Validate selected positive fixture IDs without lossy numeric coercion.
     * @param mixed $raw Selected checkboxes from the administrator form.
     * @return array<int,int> Distinct match IDs.
     */
    public static function selection(mixed $raw): array
    {
        if (!is_array($raw) || count($raw) > 500) {
            throw new \InvalidArgumentException('Invalid match selection.', 400);
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = self::id($value);
            if ($id === 0) {
                throw new \InvalidArgumentException('Invalid match selection.', 400);
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /**
     * Interpret a complete nonnegative decimal identifier, including zero.
     * @param mixed $raw Raw identifier or empty optional form field.
     * @return int Validated identifier.
     */
    public static function id(mixed $raw): int
    {
        if ($raw === '' || $raw === null) {
            return 0;
        }
        if (is_int($raw) && $raw >= 0) {
            return $raw;
        }
        if (!is_string($raw) || strlen($raw) > 20 || preg_match('/^[0-9]+$/D', $raw) !== 1) {
            throw new \InvalidArgumentException('Invalid match editor identifier.', 400);
        }
        $digits = ltrim($raw, '0');
        $id = $digits === '' ? 0 : filter_var($digits, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new \InvalidArgumentException('Match editor identifier out of range.', 400);
        }
        return $id;
    }

    /**
     * Build a match update using only fields present in the selected fixture's form.
     * Preserves hidden/disabled editor values, distinguishes blank scores from zero,
     * validates dates, and derives tournament winners from the last decisive result.
     * @param array $post Posted inline editor fields.
     * @param object $old Persisted fixture.
     * @param object $project Persisted project settings.
     * @param bool $tournament Whether the destination round is a tournament.
     * @return object Validated database update row.
     */
    public static function row(array $post, object $old, object $project, bool $tournament): object
    {
        $id = (int) $old->id;
        $row = (object) ['id' => $id];

        foreach (['round_id', 'division_id', 'projectteam1_id', 'projectteam2_id', 'result_type',
            'match_result_type', 'content_id', 'crowd', 'playground_id'] as $field) {
            if (array_key_exists($field . $id, $post)) {
                $value = self::id($post[$field . $id]);
                if ($field === 'round_id' && $value === 0) {
                    $value = self::id($post['rid'] ?? $old->round_id);
                }
                $row->$field = $field === 'playground_id' && $value === 0 ? null : $value;
            }
        }
        if (array_key_exists('match_number' . $id, $post)) {
            $number = $post['match_number' . $id];
            if ((!is_string($number) && !is_int($number)) || strlen((string) $number) > 255) {
                throw new \InvalidArgumentException('Invalid match number.', 400);
            }
            $row->match_number = (string) $number;
        }
        if (array_key_exists('match_date' . $id, $post) || array_key_exists('match_time' . $id, $post)) {
            $rawDate = $post['match_date' . $id] ?? substr((string) ($old->match_date ?? ''), 0, 10);
            $rawTime = $post['match_time' . $id] ?? substr((string) ($old->match_date ?? ''), 11, 8);
            if (!is_string($rawDate) || !is_string($rawTime)) {
                throw new \InvalidArgumentException('Invalid match date or time.', 400);
            }
            if ($rawDate === '' || $rawDate === '0000-00-00' || $rawDate === '00-00-0000') {
                $row->match_date = '0000-00-00 00:00:00';
                $row->match_timestamp = 0;
            } else {
                $day = SportsManagementDateHelper::validatedSqlDate($rawDate);
                $rawTime = $rawTime === '' ? '00:00' : $rawTime;
                if ($day === null || preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $rawTime) !== 1) {
                    throw new \InvalidArgumentException('Invalid match date or time.', 400);
                }
                $row->match_date = $day . ' ' . $rawTime . (strlen($rawTime) === 5 ? ':00' : '');
                $row->match_timestamp = SportsManagementDateHelper::getTimestamp($row->match_date);
            }
        }

        foreach (['single_matchpoint', 'single_sets', 'single_games'] as $type) {
            foreach ([1, 2] as $team) {
                $field = 'team' . $team . '_' . $type;
                if (array_key_exists($field . $id, $post)) {
                    $row->$field = self::score($post[$field . $id]);
                }
            }
        }

        $useLegs = (int) ($project->use_legs ?? 0) > 0;
        foreach (['', '_ot', '_so'] as $suffix) {
            if ($useLegs && $suffix !== '') {
                continue;
            }
            $home = 'team1_result' . $suffix;
            $away = 'team2_result' . $suffix;
            if (array_key_exists($home . $id, $post) || array_key_exists($away . $id, $post)) {
                $a = self::score($post[$home . $id] ?? null);
                $b = self::score($post[$away . $id] ?? null);
                $row->$home = $a !== null && $b !== null ? $a : null;
                $row->$away = $a !== null && $b !== null ? $b : null;
            }
        }

        $left = 'team1_result_split' . $id;
        $right = 'team2_result_split' . $id;
        if (array_key_exists($left, $post) || array_key_exists($right, $post)) {
            $a = $post[$left] ?? null;
            $b = $post[$right] ?? null;
            if (!is_array($a) || !is_array($b) || count($a) > 100 || array_keys($a) !== array_keys($b)) {
                throw new \InvalidArgumentException('Invalid split results.', 400);
            }
            $home = $away = 0;
            $played = false;
            $homeParts = $awayParts = [];
            foreach ($a as $key => $value) {
                $x = self::score($value);
                $y = self::score($b[$key]);
                $homeParts[] = $x ?? '';
                $awayParts[] = $y ?? '';
                if ($x !== null && $y !== null) {
                    $played = true;
                    $home += $x >= $y ? 1 : 0;
                    $away += $y >= $x ? 1 : 0;
                }
            }
            $row->team1_result_split = implode(';', $homeParts);
            $row->team2_result_split = implode(';', $awayParts);
            if ($useLegs && $played) {
                $row->team1_result = $home;
                $row->team2_result = $away;
            }
        }

        if ($tournament && (property_exists($row, 'team1_result') || property_exists($row, 'team1_result_ot')
            || property_exists($row, 'team1_result_so') || property_exists($row, 'projectteam1_id')
            || property_exists($row, 'projectteam2_id'))) {
            $teams = [(int) ($row->projectteam1_id ?? $old->projectteam1_id),
                (int) ($row->projectteam2_id ?? $old->projectteam2_id)];
            $row->team_won = $row->team_lost = 0;
            foreach ($useLegs ? [''] : ['', '_ot', '_so'] as $suffix) {
                $home = 'team1_result' . $suffix;
                $away = 'team2_result' . $suffix;
                $a = property_exists($row, $home) ? $row->$home : ($old->$home ?? null);
                $b = property_exists($row, $away) ? $row->$away : ($old->$away ?? null);
                if (is_numeric($a) && is_numeric($b) && $a != $b) {
                    $row->team_won = $teams[$a > $b ? 0 : 1];
                    $row->team_lost = $teams[$a > $b ? 1 : 0];
                }
            }
        }
        return $row;
    }

    /**
     * Accept finite decimal scores while preserving zero and empty values.
     * @param mixed $value Submitted single score.
     * @return int|float|null Numeric score or unplayed field.
     */
    private static function score(mixed $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ((!is_int($value) && !is_float($value) && !is_string($value))
            || strlen((string) $value) > 24 || !is_numeric($value)) {
            throw new \InvalidArgumentException('Invalid match score.', 400);
        }
        $number = $value + 0;
        if (!is_finite((float) $number) || abs($number) > 1000000000) {
            throw new \InvalidArgumentException('Match score out of range.', 400);
        }
        return $number;
    }
}
