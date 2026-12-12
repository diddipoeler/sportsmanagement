<?php
/**
 * Native Joomla 5/6 match matrix team and score presentation.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

/**
 * Normalize matrix teams and scores without executing legacy HTML markup.
 *
 * Produces a compact indexed representation of matches for the Joomla
 * presentation template. All stored names and score values remain plain data.
 */
final class MatrixPresentationHelper
{
    /**
     * Preserve unique positive project-team IDs and safe labels.
     *
     * Rejects malformed records, objects in name properties, oversized
     * slugs and duplicates before rendering a quadratic matrix table.
     *
     * @param iterable<mixed> $teams Teams returned by the native matrix model.
     * @return array<int,array{id:int,teamId:int,name:string,teamSlug:string,logos:array}> Indexed team metadata.
     */
    public static function teams(iterable $teams): array
    {
        $rows = [];

        foreach ($teams as $team) {
            if (is_array($team) && $team !== []) {
                $team = (object) $team;
            }
            if (!is_object($team)) {
                continue;
            }

            $id = self::id($team->projectteamid ?? null);
            if ($id === 0 || isset($rows[$id])) {
                continue;
            }

            $name = $team->name ?? '';
            $slug = $team->team_slug ?? '';

            $rows[$id] = [
                'id' => $id,
                'teamId' => self::id($team->team_id ?? $team->id ?? null),
                'name' => is_string($name) ? $name : '',
                'teamSlug' => is_string($slug) && strlen($slug) <= 128 ? $slug : '',
                'logos' => array_values(array_filter([
                    $team->logo_small ?? null, $team->logo_middle ?? null, $team->logo_big ?? null,
                    $team->projectteam_picture ?? null, $team->team_picture ?? null, $team->picture ?? null,
                ], static fn ($value): bool => is_string($value) && $value !== '')),
            ];

        }

        return $rows;
    }

    /**
     * Group all valid results by home and away team in linear match time.
     *
     * Supports multiple matches per pair, decision scores and cancelled
     * games. Never copies untrusted result strings into HTML, and excludes
     * fixtures whose teams are not part of the current matrix selection.
     *
     * @param iterable<mixed> $matches Project-scoped match records.
     * @param array<int,array{id:int,teamId:int,name:string,teamSlug:string,logos:array}> $teams Visible teams.
     * @param bool $mirror Include reverse-perspective scores for the Russian matrix.
     * @return array<int,array<int,array<int,string>>> Text-only fixture labels.
     */
    public static function results(iterable $matches, array $teams, bool $mirror = false): array
    {
        $cells = self::entries($matches, $teams, $mirror);
        foreach ($cells as &$row) {
            foreach ($row as &$entries) {
                $entries = array_column($entries, 'label');
            }
            unset($entries);
        }
        unset($row);
        return $cells;
    }

    /**
     * Index individual fixtures with their safe score and routing metadata.
     * @param iterable $matches Project-scoped matches.
     * @param array $teams Visible project teams.
     * @param bool $mirror Include the reverse perspective.
     * @return array Nested fixture entries indexed by team IDs.
     */
    public static function entries(iterable $matches, array $teams, bool $mirror = false): array
    {
        $cells = [];

        foreach ($matches as $match) {
            if (is_array($match) && $match !== []) {
                $match = (object) $match;
            }
            if (!is_object($match)) {
                continue;
            }

            $homeId = self::id($match->projectteam1_id ?? null);
            $awayId = self::id($match->projectteam2_id ?? null);
            if ($homeId === 0 || $awayId === 0 || $homeId === $awayId
                || !isset($teams[$homeId], $teams[$awayId])) {
                continue;
            }

            $decision = self::id($match->decision ?? 0) > 0;
            $home = self::score($decision ? ($match->v1 ?? null) : ($match->e1 ?? null));
            $away = self::score($decision ? ($match->v2 ?? null) : ($match->e2 ?? null));

            $label = self::id($match->cancel ?? 0) > 0 || ($home === null && $away === null)
                ? '–'
                : ($home ?? '–') . ':' . ($away ?? '–');

            $cancelled = self::id($match->cancel ?? 0) > 0;
            $outcome = $cancelled || $home === null || $away === null ? ''
                : ((float) $home > (float) $away ? 'win' : ((float) $home < (float) $away ? 'loss' : 'draw'));
            $entry = [
                'label' => $label,
                'outcome' => $outcome,
                'resultType' => !$cancelled && !$decision && $home !== null && $away !== null
                    ? self::id($match->rtype ?? 0) : 0,
                'id' => self::id($match->id ?? null),
                'round' => self::id($match->roundid ?? null),
                'report' => self::id($match->show_report ?? 0) === 1,
                'pending' => !$cancelled && $home === null && $away === null,
                'cancelled' => $cancelled,
            ];
            $cells[$homeId][$awayId][] = $entry;
            if ($mirror) {
                $entry['label'] = $cancelled || ($home === null && $away === null)
                    ? '–' : ($away ?? '–') . ':' . ($home ?? '–');
                $entry['outcome'] = match ($outcome) {'win' => 'loss', 'loss' => 'win', default => $outcome};
                $cells[$awayId][$homeId][] = $entry;
            }
        }

        return $cells;
    }

    /**
     * Prepare a bounded chronological match list for a combined results view.
     *
     * The native combined results/matrix page reuses the same project-scoped
     * matrix records rather than querying fixtures from another database
     * context. Home/away identifiers must both be members of the selected
     * matrix team list. Invalid result types and scores are normalized to
     * text, and cancelled games are displayed as a dash. All names are
     * plain data and are escaped by the Joomla template.
     *
     * @param iterable<mixed> $matches Selected project round match records.
     * @param array<int,array{id:int,teamId:int,name:string,teamSlug:string,logos:array}> $teams Validated project teams.
     * @return array<int,array{home:string,away:string,score:string,round:string}> Public fixture rows.
     */
    public static function fixtures(iterable $matches, array $teams): array
    {
        $fixtures = [];

        foreach ($matches as $match) {
            if (is_array($match) && $match !== []) {
                $match = (object) $match;
            }
            if (!is_object($match)) {
                continue;
            }

            $homeId = self::id($match->projectteam1_id ?? null);
            $awayId = self::id($match->projectteam2_id ?? null);
            if ($homeId === 0 || $awayId === 0 || $homeId === $awayId
                || !isset($teams[$homeId], $teams[$awayId])) {
                continue;
            }

            $decision = self::id($match->decision ?? 0) > 0;
            $home = self::score($decision ? ($match->v1 ?? null) : ($match->e1 ?? null));
            $away = self::score($decision ? ($match->v2 ?? null) : ($match->e2 ?? null));
            $round = $match->roundname ?? '';

            $fixtures[] = [
                'home' => $teams[$homeId]['name'],
                'away' => $teams[$awayId]['name'],
                'score' => self::id($match->cancel ?? 0) > 0 || ($home === null && $away === null)
                    ? '–'
                    : ($home ?? '–') . ':' . ($away ?? '–'),
                'round' => is_string($round) && strlen($round) <= 512 ? $round : '',
            ];

            if (count($fixtures) >= 1000) {
                break;
            }
        }

        return $fixtures;
    }

    /**
     * Normalize positive integral database IDs, including padded and decimal-form values.
     *
     * @param mixed $value Raw numeric team identifier.
     * @return int Valid positive ID or zero.
     */
    private static function id(mixed $value): int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }

        if (is_float($value)) {
            // Avoid rounding a fractional or out-of-range database identifier.
            if (!is_finite($value) || $value < 1 || $value > 9007199254740991
                || floor($value) !== $value) {
                return 0;
            }
            $value = sprintf('%.0F', $value);
        }
        if (!is_string($value)) {
            return 0;
        }
        $value = trim($value);
        if (preg_match('/^([0-9]+)\.0+$/D', $value, $parts) === 1) {
            $value = $parts[1];
        }
        $value = ltrim($value, '0');
        if (preg_match('/^[1-9][0-9]*$/D', $value) !== 1) {
            return 0;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Normalize a match score to a safe decimal display value.
     *
     * Scores from zero through 9999 are supported, including numeric database
     * floats and decimal strings. Rejects markup, negative and non-finite values.
     *
     * @param mixed $value Stored normal or decision score.
     * @return string|null Decimal text or null when invalid/missing.
     */
    private static function score(mixed $value): ?string
    {
        if (is_float($value) || is_int($value)) {
            if (!is_finite((float) $value) || $value < 0 || $value > 9999) {
                return null;
            }
            $value = (string) $value;
        }

        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (preg_match('/^[0-9]{1,4}(?:\.[0-9]{1,12})?$/D', $value) !== 1 || (float) $value > 9999) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = rtrim($fraction, '0');
        return (string) (int) $whole . ($fraction === '' ? '' : '.' . $fraction);
    }
}
