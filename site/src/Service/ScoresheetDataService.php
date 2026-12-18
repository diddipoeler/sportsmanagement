<?php
/**
 * Prepare scoresheet form values independently of PDF output.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class ScoresheetDataService
{
    /** Prepare the historical form fields and fixed template filename. */
    public static function prepare(object $match, array $home, array $away): array
    {
        $date = null;
        $raw = self::text($match->match_date ?? null);
        if ($raw !== '' && !str_starts_with($raw, '0000-00-00')) {
            try {
                $date = new \DateTimeImmutable($raw);
            } catch (\Exception) {
                // Invalid imported dates leave the form fields blank.
            }
        }
        $fields = [
            'Bewerb' => self::text($match->projectname ?? null),
            'Ort' => self::text($match->playgroundname ?? null),
            'Datum' => $date?->format('d.m.Y') ?? '',
            'Zeit' => $date?->format('H:i') ?? '',
            'Spielfeld' => '',
            'Spielnummer' => self::text($match->match_number ?? null),
            'MannschaftA' => self::text($match->team1_name ?? null),
            'MannschaftB' => self::text($match->team2_name ?? null),
            'Schiedsrichter' => self::text($match->referee ?? null),
            'Anschreiber' => '',
            'Linienrichter1' => '',
            'Linienrichter2' => '',
        ];
        foreach (['A' => $home, 'B' => $away] as $side => $players) {
            $position = 0;
            foreach ($players as $player) {
                if (!is_object($player)) {
                    continue;
                }
                if ($position >= 8) {
                    break;
                }
                ++$position;
                $fields['Spieler' . $side . $position] = trim(
                    self::text($player->lastname ?? null) . ' ' . self::text($player->firstname ?? null)
                );
                $fields['Spielernummer' . $side . $position] = self::text($player->knvbnr ?? null);
            }
        }
        return [
            'fields' => $fields,
            'template' => (int) ($match->game_parts ?? 0) <= 3 ? 'Spielbericht_3.pdf' : 'Spielbericht_5.pdf',
        ];
    }

    /** Normalize optional database fields without PHP array conversion warnings. */
    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }
}
