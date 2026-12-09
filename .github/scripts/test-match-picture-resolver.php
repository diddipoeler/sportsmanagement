<?php
/**
 * Verify local and remote match picture selection and local path containment.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') || define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Service/MatchPictureResolver.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;

$root = sys_get_temp_dir() . '/jsm-picture-' . bin2hex(random_bytes(8));
mkdir($root);
try {
    foreach (['team.png', 'person.png', 'default.png'] as $name) {
        touch($root . '/' . $name);
    }
    foreach ([
        ['team.png', 'person.png', 'default.png', 'team.png'],
        ['missing.png', 'person.png', 'default.png', 'person.png'],
        ['default.png', 'person.png', 'default.png', 'person.png'],
        [null, [], 'default.png', 'default.png'],
        [null, null, 'missing.png', ''],
        ['../outside.png', 'https://example.org/a.png', 'default.png', 'https://example.org/a.png'],
        ['https://user:pass@example.org/a.png', 'person.png', 'default.png', 'person.png'],
        ['javascript:alert(1)', null, 'default.png', 'default.png'],
        ['https://example.org/a.png', 'person.png', 'default.png', 'https://example.org/a.png'],
    ] as [$team, $person, $fallback, $expected]) {
        if (MatchPictureResolver::choose($root, $team, $person, $fallback) !== $expected) {
            throw new RuntimeException('Unexpected picture selection for expected value: ' . $expected);
        }
    }
    foreach (['../team.png', './team.png', '/team.png', 'file:///team.png', 'https://example.org/a.png', 'a\\b.png',
        'team.png?x=1', '%2e%2e/team.png', "team.png\0", '', [], null] as $invalid) {
        if (MatchPictureResolver::exists($root, $invalid)) {
            throw new RuntimeException('Unsafe picture path accepted.');
        }
    }
    if (!MatchPictureResolver::exists($root, 'team.png') || MatchPictureResolver::exists($root, 'missing.png')) {
        throw new RuntimeException('Local file detection failed.');
    }
    if (function_exists('symlink') && symlink(__FILE__, $root . '/outside.png')) {
        if (MatchPictureResolver::exists($root, 'outside.png')) {
            throw new RuntimeException('External symlink accepted.');
        }
    }
} finally {
    foreach (glob($root . '/*') as $file) {
        unlink($file);
    }
    rmdir($root);
}
echo "Match picture resolver regression passed.\n";
