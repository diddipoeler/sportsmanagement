<?php
/**
 * Standalone source regression guard for search activation.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$plugin = file_get_contents($root . '/plugins/jsm_search/script.php');
$component = file_get_contents($root . '/script.joomla56.php');
$manifest = simplexml_load_file($root . '/plugins/jsm_search/jsm_search.xml');
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$check(is_string($plugin) && is_string($component), 'Installer sources missing.');
$check($manifest !== false && (string) $manifest['group'] === 'finder', 'Finder manifest missing.');
$check((string) $manifest->scriptfile === 'script.php', 'Plugin installer script not registered.');
foreach (['install', 'update', 'discover_install'] as $operation) {
    $check(str_contains($plugin, "'" . $operation . "'"), 'Plugin operation missing: ' . $operation);
    $check(str_contains($component, "'" . $operation . "'"), 'Component operation missing: ' . $operation);
}
foreach (['sportsmanagement', 'search_sportsmanagement', 'jsm_search'] as $element) {
    $check(str_contains($plugin, "quote('" . $element . "')"), 'Plugin activation element missing: ' . $element);
    $check(str_contains($component, "setPluginEnabled('search', '" . $element . "', true)"), 'Component activation missing: ' . $element);
}
$check(str_contains($component, "setPluginEnabled('finder', 'jsm_search', true)"), 'Finder activation missing.');
$check(!preg_match("/quoteName\\('enabled'\\)\\s*\\.\\s*' = 0'/", $plugin), 'Plugin installer contains explicit deactivation.');
echo "Search activation source guards passed. Runtime installation tests are still required.\n";
