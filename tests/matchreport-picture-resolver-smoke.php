<?php
/**
 * Standalone regression test for match report picture resolution.
 * Run with: php tests/matchreport-picture-resolver-smoke.php
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);

define('_JEXEC', 1);
require __DIR__ . '/../site/src/Service/MatchPictureResolver.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchPictureResolver;

$root = sys_get_temp_dir() . '/jsm-picture-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create temporary test directory.');
}
try {
    foreach (['team.png', 'person.png', 'placeholder.png'] as $name) {
        file_put_contents($root . '/' . $name, 'fixture');
    }
    $cases = [
        ['team.png', 'person.png', 'placeholder.png', 'team.png'],
        ['missing.png', 'person.png', 'placeholder.png', 'person.png'],
        ['placeholder.png', 'person.png', 'placeholder.png', 'person.png'],
        [null, null, 'placeholder.png', 'placeholder.png'],
        [null, null, 'missing.png', ''],
        ['https://example.org/player.png', 'person.png', 'placeholder.png', 'https://example.org/player.png'],
        ['https://user:pass@example.org/player.png', 'person.png', 'placeholder.png', 'person.png'],
        ['javascript:alert(1)', null, 'placeholder.png', 'placeholder.png'],
        ['../team.png', null, 'placeholder.png', 'placeholder.png'],
        ['%2e%2e/team.png', null, 'placeholder.png', 'placeholder.png'],
        [[], new stdClass(), 'placeholder.png', 'placeholder.png'],
        ["https://example.org/a\n.png", null, 'placeholder.png', 'placeholder.png'],
    ];
    foreach ($cases as $index => [$team, $person, $placeholder, $expected]) {
        $actual = MatchPictureResolver::choose($root, $team, $person, $placeholder);
        if ($actual !== $expected) {
            throw new RuntimeException('Picture resolution case ' . ($index + 1) . ' failed.');
        }
    }
    if (MatchPictureResolver::exists($root, 'https://example.org/player.png')) {
        throw new RuntimeException('Local existence check must reject remote URLs.');
    }
    echo count($cases) . " picture resolution cases and local-only check passed.\n";
} finally {
    foreach (['team.png', 'person.png', 'placeholder.png'] as $name) {
        if (is_file($root . '/' . $name)) {
            unlink($root . '/' . $name);
        }
    }
    rmdir($root);
}
