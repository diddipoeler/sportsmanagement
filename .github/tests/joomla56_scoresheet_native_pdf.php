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
            if (ob_get_contents() !== '' || !str_starts_with($body, '%PDF-')
                || !str_ends_with(rtrim($body), '%%EOF') || strlen($body) < 1000) {
                throw new \RuntimeException('Invalid PDF bytes or unexpected parser output.');
            }
        } finally {
            ob_end_clean();
        }
    }
    echo "Both scoresheet PDF forms rendered successfully.\n";
}
