<?php
/**
 * Test both real bundled match-report forms through the native PDF service.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _($message): string { return (string) $message; }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetDataService;
    use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetPdfService;

    define('_JEXEC', 1);
    define('JPATH_ROOT', dirname(__DIR__, 2));
    require JPATH_ROOT . '/site/src/Service/ScoresheetDataService.php';
    require JPATH_ROOT . '/site/src/Service/ScoresheetPdfService.php';
    $legacy = JPATH_ROOT . '/site/helpers/scoresheet.php';
    $legacyFirst = in_array('--legacy-first', $argv, true);
    if ($legacyFirst) {
        require $legacy;
    }

    $match = (object) [
        'projectname' => 'CI League',
        'playgroundname' => 'CI Arena',
        'match_date' => '2026-01-15 17:30:00',
        'match_number' => 42,
        'team1_name' => 'CI Home',
        'team2_name' => 'CI Away',
        'referee' => 'CI Referee',
    ];
    $players = array_fill(0, 10, (object) ['lastname' => 'Player', 'firstname' => 'Test', 'knvbnr' => 123]);
    foreach ([3, 5] as $parts) {
        $match->game_parts = $parts;
        $form = ScoresheetDataService::prepare($match, $players, $players);
        if ($form['template'] !== "Spielbericht_$parts.pdf"
            || $form['fields']['SpielerA8'] !== 'Player Test'
            || isset($form['fields']['SpielerA9']) || isset($form['fields']['SpielerB9'])
            || $form['fields']['Spielnummer'] !== '42') {
            throw new \RuntimeException('Incorrect historical form fields.');
        }
        ob_start();
        try {
            $body = ScoresheetPdfService::render($match, $players, $players);
            // The original files have compact /Type/Annot/Subtype/Widget dictionaries.
            // Check that the actual value changed, not merely that a PDF was returned.
            $expected = 'FEFF004300490020004C00650061006700750065';
            if (!preg_match('~/T\(Bewerb\)\s*/V\s*<' . $expected . '>~i', $body)) {
                throw new \RuntimeException('Expected filled PDF field is missing.');
            }
            if (!preg_match('~startxref\s+(\d+)\s+%%EOF\s*$~', $body, $xref)
                || substr($body, (int) $xref[1], 4) !== 'xref') {
                throw new \RuntimeException('Invalid PDF cross-reference offset.');
            }
            if (ob_get_contents() !== '' || !str_starts_with($body, '%PDF-')
                || !str_ends_with(rtrim($body), '%%EOF') || strlen($body) < 1000) {
                throw new \RuntimeException('Invalid PDF bytes or unexpected parser output.');
            }
        } finally {
            ob_end_clean();
        }
    }
    if (!$legacyFirst && in_array(realpath($legacy), get_included_files(), true)) {
        throw new \RuntimeException('Native PDF rendering loaded the historical helper entry point.');
    }
    require_once $legacy;
    if (!class_exists('FPDM', false)) {
        throw new \RuntimeException('ScoreSheet compatibility entry point failed after native rendering.');
    }
    echo "Both scoresheet PDF forms rendered successfully.\n";
}
