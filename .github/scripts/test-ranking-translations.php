<?php
/**
 * Verify ranking translation keys and dynamic column labels in both site languages.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
$root = dirname(__DIR__, 2);
$files = array_merge(glob($root . '/site/tmpl/ranking/*.php'), [
    $root . '/site/src/View/Ranking/HtmlView.php',
    $root . '/site/src/Helper/RankingPresentationHelper.php',
]);
$required = [];
foreach ($files as $file) {
    $source = file_get_contents($file);
    preg_match_all('/Text::(?:_|sprintf)\(\s*[\'"](COM_SPORTSMANAGEMENT_[A-Z0-9_]+)[\'"]/', $source, $matches);
    foreach ($matches[1] as $key) {
        if (!str_ends_with($key, '_')) {
            $required[$key] = true;
        }
    }
}
foreach (explode(' ', 'PLAYED WINS TIES DRAWS LOSSES WOT WSO LOT LSO WINPCT GB LEGS LEGS_DIFF LEGS_RATIO BALLS BALLS_DIFF SCOREFOR GOALSFOR SCOREAGAINST GOALSAGAINST SCOREPCT RESULTS DIFF POINTS PENALTYPOINTS NEGPOINTS OLDNEGPOINTS POINTS_RATIO BONUS START MATCHPOINTS SETS GAMES SHOOTERRINGS GFA GAA PPG PPP') as $code) {
    $required['COM_SPORTSMANAGEMENT_' . $code] = true;
}
foreach (['XML_RANKING_LAYOUT_TITLE', 'RANKING_FIRST_HALF', 'RANKING_SECOND_HALF', 'RANKING_FROM_TO',
    'FES_OVERALL_PARAM_LABEL_SHOW_BUTTON_DOWNLOAD_PDF', 'RANKING_LEGEND', 'RANKING_EXPLANATION',
    'RANKING_PREVIOUS_RANK', 'RANKING', 'RANKING_DIVISION', 'GLOBAL_SELECT'] as $key) {
    $required['COM_SPORTSMANAGEMENT_' . $key] = true;
}
foreach (['de-DE', 'en-GB'] as $language) {
    $path = $root . '/site/language/' . $language . '/' . $language . '.com_sportsmanagement.ini';
    $source = file_get_contents($path);
    // Inspect individual required entries, independent of unrelated historical INI syntax.
    foreach (array_keys($required) as $key) {
        preg_match_all('/^' . preg_quote($key, '/') . '\s*=\s*"([^"\r\n]+)"\s*$/m', $source, $matches);
        if (count($matches[1]) < 1 || trim(end($matches[1])) === '' || end($matches[1]) === $key) {
            throw new RuntimeException($language . ': missing ranking translation ' . $key);
        }
        if ($key === 'COM_SPORTSMANAGEMENT_RANKING_FROM_TO') {
            $rendered = sprintf(end($matches[1]), 3, 12);
            if (!str_contains($rendered, '3') || !str_contains($rendered, '12')) {
                throw new RuntimeException($language . ': invalid matchday placeholders.');
            }
        }
    }
    echo $language . ': ' . count($required) . " ranking translations checked.\n";
}
