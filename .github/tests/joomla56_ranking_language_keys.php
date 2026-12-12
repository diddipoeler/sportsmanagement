<?php
/**
 * Verify frontend combined ranking translation keys against shipped language files.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) 2026 SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$files = [
    'site/tmpl/resultsranking/default_ranking.php',
    'site/tmpl/resultsranking/default.php',
    'site/tmpl/resultsrankingmatrix/default.php',
    'site/tmpl/rankingmatrix/default.php',
    'site/tmpl/matrix/default_matrix.php',
];
foreach (['de-DE', 'en-GB'] as $locale) {
    $language = file($root . '/site/language/' . $locale . '/' . $locale . '.com_sportsmanagement.ini');
    if ($language === false) {
        throw new RuntimeException('Missing language file: ' . $locale);
    }
    $keys = [];
    foreach ($language as $line) {
        if (preg_match('/^\s*(COM_SPORTSMANAGEMENT_[A-Z0-9_]+)\s*=\s*"([^"]+)/', $line, $match)) {
            $keys[$match[1]] = $match[2];
        }
    }
    foreach ($files as $file) {
        $source = file_get_contents($root . '/' . $file);
        if ($source === false) {
            throw new RuntimeException('Missing template: ' . $file);
        }
        preg_match_all("/Text::_\('((?:COM_SPORTSMANAGEMENT_)[A-Z0-9_]+)'\)/", $source, $matches);
        foreach (array_unique($matches[1]) as $key) {
            if (!isset($keys[$key]) || $keys[$key] === $key) {
                throw new RuntimeException($locale . ': untranslated ' . $key . ' in ' . $file);
            }
        }
    }
}
echo "Combined ranking frontend language keys OK.\n";
