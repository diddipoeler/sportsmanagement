<?php
/**
 * Inventory inline object arguments passed to Joomla database write methods.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = '/var/www/html';
$roots = [
    $root . '/components/com_sportsmanagement/src',
    $root . '/administrator/components/com_sportsmanagement/src',
];
$files = 0;
$findings = 0;
foreach ($roots as $base) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink() || $file->getExtension() !== 'php') {
            continue;
        }
        ++$files;
        $tokens = array_values(array_filter(token_get_all(file_get_contents($file->getPathname())),
            static fn ($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $count = count($tokens);
        for ($i = 1; $i < $count - 2; ++$i) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_STRING
                || !in_array(strtolower($token[1]), ['updateobject', 'insertobject'], true)
                || !is_array($tokens[$i - 1])
                || !in_array($tokens[$i - 1][0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
                || $tokens[$i + 1] !== '(') {
                continue;
            }
            $depth = 0;
            for ($j = $i + 2; $j < $count - 1; ++$j) {
                $part = $tokens[$j];
                if (in_array($part, ['(', '[', '{'], true)) {
                    ++$depth;
                } elseif (in_array($part, [')', ']', '}'], true)) {
                    if ($depth === 0) {
                        break;
                    }
                    --$depth;
                } elseif ($part === ',' && $depth === 0) {
                    $argument = $tokens[$j + 1];
                    if (is_array($argument) && in_array($argument[0], [T_OBJECT_CAST, T_NEW], true)) {
                        ++$findings;
                        printf("%s:%d: %s receives an inline object expression\n",
                            substr($file->getPathname(), strlen($root) + 1), $token[2], $token[1]);
                    }
                    break;
                }
            }
        }
    }
}
printf("Database reference inventory: %d PHP files, %d inline object argument candidates.\n", $files, $findings);
// Inventory only: review findings before turning this into a release gate.
