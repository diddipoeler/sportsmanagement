<?php
/**
 * Remove only unchanged source-retired module helpers after successful installation.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') or die;

/**
 * Verify the new native module files and the old file hash before any deletion.
 * The caller supplies only site modules successfully installed by its package.
 * Preserve changed, unknown, symlinked and uninstalled files.
 * @param string $source Extracted package root containing the generated inventory.
 * @param string $site Joomla site root.
 * @param array $modules Site module elements covered by the installer.
 * @return array Removed module-relative paths for diagnostics and regression tests.
 */
return static function (string $source, string $site, array $modules): array {
    $inventoryFile = $source . '/jsm-module-cleanup.json';
    if (!is_file($inventoryFile) || is_link($inventoryFile)) {
        return [];
    }
    $inventory = json_decode((string) file_get_contents($inventoryFile), true, 512, JSON_THROW_ON_ERROR);
    $moduleRoot = realpath($site . '/modules');
    if (!is_array($inventory) || $moduleRoot === false || is_link($site . '/modules')) {
        return [];
    }

    $removed = [];
    // Match canonical paths and inspect their hashes; reject symlinked ancestors.
    $matches = static function (string $root, string $relative, mixed $digest): bool {
        $file = $root . '/' . $relative;
        return is_string($digest) && preg_match('/\A[a-f0-9]{64}\z/D', $digest)
            && !is_link($file) && is_file($file) && realpath($file) === $file
            && hash_equals($digest, (string) hash_file('sha256', $file));
    };

    foreach (array_unique($modules) as $module) {
        if (!is_string($module) || !preg_match('/\Amod_sportsmanagement_[a-z0-9_]+\z/D', $module)
            || !isset($inventory[$module]) || !is_array($inventory[$module])) {
            continue;
        }
        $root = $moduleRoot . '/' . $module;
        if (is_link($root) || realpath($root) !== $root) {
            continue;
        }
        $required = $inventory[$module]['required'] ?? null;
        $retired = $inventory[$module]['retired'] ?? null;
        if (!is_array($required) || count($required) !== 4 || !is_array($retired)
            || !isset($required[$module . '.xml'], $required['services/provider.php'], $required['src/Dispatcher/Dispatcher.php'])) {
            continue;
        }
        $valid = true;
        $helperCount = 0;
        foreach ($required as $file => $digest) {
            $isHelper = is_string($file) && preg_match('~\Asrc/Helper/[A-Za-z0-9]+Helper\.php\z~D', $file);
            $helperCount += (int) $isHelper;
            if ((!$isHelper && !in_array($file, [$module . '.xml', 'services/provider.php', 'src/Dispatcher/Dispatcher.php'], true))
                || !$matches($root, $file, $digest)) {
                $valid = false;
                break;
            }
        }
        if (!$valid || $helperCount !== 1) {
            continue;
        }

        foreach ($retired as $file => $digest) {
            if (!is_string($file) || !preg_match('~\Asrc/Helper/[A-Za-z0-9]+CompatibilityHelper\.php\z~D', $file)
                || isset($required[$file]) || !$matches($root, $file, $digest)) {
                continue;
            }
            if (@unlink($root . '/' . $file)) {
                $removed[] = $module . '/' . $file;
            }
        }
    }

    return $removed;
};
