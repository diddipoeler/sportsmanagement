<?php
/**
 * Verify the reviewed module cleanup runner against isolated temporary files.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

define('_JEXEC', 1);
$cleanup = require dirname(__DIR__, 2) . '/package/modules/legacy-cleanup.php';
$base = sys_get_temp_dir() . '/jsm-module-cleanup-' . bin2hex(random_bytes(8));
$module = 'mod_sportsmanagement_fixture';
$root = $base . '/site/modules/' . $module;
$source = $base . '/source';
mkdir($source, 0700, true);
mkdir($root . '/services', 0700, true);
mkdir($root . '/src/Dispatcher', 0700, true);
mkdir($root . '/src/Helper', 0700, true);

try {
    $required = [];
    foreach ([$module . '.xml', 'services/provider.php', 'src/Dispatcher/Dispatcher.php', 'src/Helper/FixtureHelper.php'] as $name) {
        file_put_contents($root . '/' . $name, 'native ' . $name);
        $required[$name] = hash_file('sha256', $root . '/' . $name);
    }
    $retired = [];
    foreach (['Exact', 'Modified', 'Linked', 'WrongModule', 'Unknown'] as $name) {
        $path = 'src/Helper/' . $name . 'CompatibilityHelper.php';
        file_put_contents($root . '/' . $path, 'old ' . $name);
        $retired[$path] = hash_file('sha256', $root . '/' . $path);
    }
    $exact = 'src/Helper/ExactCompatibilityHelper.php';
    $modified = 'src/Helper/ModifiedCompatibilityHelper.php';
    $linked = 'src/Helper/LinkedCompatibilityHelper.php';
    $unknown = 'src/Helper/UnknownCompatibilityHelper.php';
    unset($retired[$unknown]);
    file_put_contents($root . '/' . $modified, 'locally customized');
    $outside = $base . '/outside.php';
    file_put_contents($outside, 'old Linked');
    unlink($root . '/' . $linked);
    symlink($outside, $root . '/' . $linked);
    $retired['../outside.php'] = hash_file('sha256', $outside);
    $inventory = [$module => ['required' => $required, 'retired' => $retired]];
    file_put_contents($source . '/jsm-module-cleanup.json', json_encode($inventory, JSON_THROW_ON_ERROR));

    if ($cleanup($source, $base . '/site', ['mod_sportsmanagement_other']) !== []
        || !is_file($root . '/' . $exact)) {
        throw new RuntimeException('An unrelated module update removed a file.');
    }
    file_put_contents($root . '/services/provider.php', 'different native version');
    if ($cleanup($source, $base . '/site', [$module]) !== [] || !is_file($root . '/' . $exact)) {
        throw new RuntimeException('A native target mismatch did not block cleanup.');
    }
    file_put_contents($root . '/services/provider.php', 'native services/provider.php');
    $removed = $cleanup($source, $base . '/site', [$module]);
    sort($removed);
    if ($removed !== [$module . '/' . $exact, $module . '/src/Helper/WrongModuleCompatibilityHelper.php']
        || file_exists($root . '/' . $exact)
        || file_get_contents($root . '/' . $modified) !== 'locally customized'
        || !is_link($root . '/' . $linked) || !is_file($outside)
        || !is_file($root . '/' . $unknown)
        || $cleanup($source, $base . '/site', [$module]) !== []) {
        throw new RuntimeException('Reviewed module cleanup violated preservation or idempotency.');
    }
    echo "Reviewed module cleanup: scoped, hash-checked and idempotent.\n";
} finally {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($base);
}
