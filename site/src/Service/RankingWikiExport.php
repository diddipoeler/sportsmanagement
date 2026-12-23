<?php
/**
 * Build a MediaWiki export from native ranking and matrix records.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;

final class RankingWikiExport
{
    /**
     * Render standings and the cross-table without contacting an external wiki.
     * Accept both older sport-specific rows and the native ranking value objects,
     * retain group ordering and index matches once rather than scanning per cell.
     */
    public static function build(object $project, array $presentation, array $teams, array $results): string
    {
        $name = self::cell($project->name ?? '');
        $lines = ['{| class="wikitable sortable"', '|+ ' . $name, '|-',
            '! Platz !! Mannschaft !! gespielt !! gewonnen !! unentschieden !! verloren !! Tore !! Tordifferenz !! Punkte'];

        foreach (($presentation['activeRanking'] ?? []) as $group => $members) {
            if (!is_array($members)) {
                continue;
            }

            $members = array_filter($members, 'is_object');
            uasort($members, static fn (object $a, object $b): int => self::rank($a) <=> self::rank($b));
            foreach ($members as $id => $row) {
                $rank = self::rank($row);
                $metadata = $teams[$id] ?? null;
                $label = self::cell($row->_name ?? $row->name ?? $metadata->name ?? '');
                $club = self::cell($row->clubname ?? '');
                $color = '';
                $rules = $presentation['colorsByDivision'][$group] ?? $presentation['colors'] ?? [];
                foreach (is_array($rules) ? $rules : [] as $rule) {
                    if (is_array($rule) && is_numeric($rule['from'] ?? null) && is_numeric($rule['to'] ?? null)
                        && $rank >= (int) $rule['from'] && $rank <= (int) $rule['to']) {
                        $color = RankingPresentationHelper::safeColor(self::scalar($rule['color'] ?? ''));
                    }
                }
                $label = $color !== '' ? '<span style="background-color: ' . $color . ';">' . $label . '</span>' : $label;
                if ($club !== '') {
                    $label = '[[' . $club . '|' . $label . ']]';
                }

                $lines[] = '|-';
                $lines[] = '|' . implode('||', [
                    (string) $rank, $label,
                    self::cell($row->cnt_matches ?? 0), self::cell($row->cnt_won ?? 0),
                    self::cell($row->cnt_draw ?? 0), self::cell($row->cnt_lost ?? 0),
                    self::cell($row->sum_team1_result ?? 0) . ':' . self::cell($row->sum_team2_result ?? 0),
                    self::cell($row->diff_team_results ?? 0),
                    self::cell($row->sum_points ?? 0) . ':' . self::cell($row->neg_points ?? 0),
                ]);
            }
        }

        // Project information is intentionally kept as administrator-authored wiki text.
        $lines[] = '|}';
        $lines[] = '';
        $lines[] = self::scalar($project->projectinfo ?? '');
        $lines[] = '';
        $lines[] = '{| class="wikitable sortable"';
        $lines[] = '|+ Matrix ' . $name;
        $lines[] = '|-';

        $teams = array_values(array_filter($teams, static fn ($team): bool =>
            is_object($team) && self::id($team->projectteamid ?? null) > 0));
        $header = ['Team'];
        foreach ($teams as $index => $team) {
            $header[] = (string) ($index + 1);
        }
        $lines[] = '|' . implode('||', $header);

        $scores = [];
        foreach ($results as $result) {
            if (!is_object($result)) {
                continue;
            }
            $home = self::id($result->projectteam1_id ?? null);
            $away = self::id($result->projectteam2_id ?? null);
            if ($home > 0 && $away > 0) {
                $scores[$home][$away][] = self::cell($result->e1 ?? '') . '-' . self::cell($result->e2 ?? '');
            }
        }

        foreach ($teams as $home) {
            $homeId = self::id($home->projectteamid);
            $cells = [self::cell($home->name ?? '')];
            foreach ($teams as $away) {
                $awayId = self::id($away->projectteamid);
                $cells[] = $homeId === $awayId ? '---' : implode('<br>', $scores[$homeId][$awayId] ?? []);
            }
            $lines[] = '|-';
            $lines[] = '|' . implode('||', $cells);
        }
        $lines[] = '|}';
        $lines[] = '';
        foreach (['assoname' => 'Tabellen ', 'league_name' => 'Tabellen ', 'season_name' => 'Tabellen Saison '] as $key => $prefix) {
            $value = self::cell($project->{$key} ?? '');
            if ($value !== '') {
                $lines[] = '[[Kategorie:' . $prefix . $value . ']]';
            }
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * Build the season category page and its image reference from project metadata.
     * @return array|null Category title and content, or null for missing or invalid season names.
     */
    public static function seasonCategory(object $project): ?array
    {
        $season = trim(self::scalar($project->season_name ?? ''));
        if ($season === '' || !preg_match('~^[0-9]{4}(?:[ ]*[/–-][ ]*[0-9]{2,4})?$~uD', $season)) {
            return null;
        }
        $imageSeason = preg_replace('~[ ]*[/–-][ ]*~u', '-', $season);

        return [
            'title' => 'Kategorie:Tabellen Saison ' . $season,
            'text' => '[[Datei:Saison_' . $imageSeason . '.png|mini|alternativtext={{FULLPAGENAME}}|{{FULLPAGENAME}}]]',
        ];
    }

    /**
     * Select a positive final rank if available, otherwise use the current standings rank.
     */
    private static function rank(object $row): int
    {
        return self::id($row->_finaltablerank ?? null) ?: self::id($row->finaltablerank ?? null)
            ?: self::id($row->rank ?? null);
    }

    /**
     * Validate positive record identifiers without accepting partially numeric strings.
     */
    private static function id(mixed $value): int
    {
        if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
            return 0;
        }
        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        return $parsed !== false && $parsed > 0 ? $parsed : 0;
    }

    /**
     * Read optional legacy scalar fields without coercing nested objects or arrays.
     */
    private static function scalar(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /**
     * Escape wiki delimiters in labels so stored values cannot create extra table cells.
     */
    private static function cell(mixed $value): string
    {
        return strtr(self::scalar($value), [
            '&' => '&amp;', '<' => '&lt;', '>' => '&gt;', '|' => '&#124;',
            '[' => '&#91;', ']' => '&#93;', '{' => '&#123;', '}' => '&#125;',
            "\r" => ' ', "\n" => ' ',
        ]);
    }
}
