<?php
/**
 * Report site and administrator legacy view files, template coverage and native view classes.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);

$area = $argv[1] ?? 'site';
if (!in_array($area, ['site', 'admin'], true)) {
    throw new InvalidArgumentException('Expected site or admin.');
}
$site = dirname(__DIR__) . '/' . $area;
$legacy = $site . '/views';
$native = $site . '/src/View';
$templates = $site . '/tmpl';
if (!is_dir($legacy) || !is_dir($native) || !is_dir($templates)) {
    throw new RuntimeException('Run this inventory from a complete repository checkout.');
}
$directories = static function (string $root): array {
    $result = [];
    foreach (new DirectoryIterator($root) as $entry) {
        if (!$entry->isDot() && $entry->isDir() && !$entry->isLink()) {
            $result[strtolower($entry->getFilename())] = $entry->getPathname();
        }
    }
    ksort($result);
    return $result;
};
$nativeDirs = $directories($native);
$templateDirs = $directories($templates);
$rows = [];
foreach ($directories($legacy) as $name => $path) {
    $viewFiles = glob($path . '/view.*.php') ?: [];
    $oldTemplates = [];
    if (is_dir($path . '/tmpl')) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $path . '/tmpl', FilesystemIterator::SKIP_DOTS
        ));
        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'xml'], true)) {
                $oldTemplates[] = substr($file->getPathname(), strlen($path . '/tmpl/'));
            }
        }
    }
    sort($oldTemplates);
    $missing = [];
    $different = [];
    $templateBridges = [];
    $differentImplementations = [];
    foreach ($oldTemplates as $file) {
        $target = ($templateDirs[$name] ?? $templates . '/' . $name) . '/' . $file;
        if (!is_file($target)) {
            $missing[] = $file;
        } elseif (hash_file('sha256', $path . '/tmpl/' . $file) !== hash_file('sha256', $target)) {
            $different[] = $file;
            $source = (string) file_get_contents($path . '/tmpl/' . $file);
            $tokens = token_get_all($source);
            $code = '';
            foreach ($tokens as $token) {
                if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= is_array($token) ? $token[1] : $token;
            }
            $root = $area === 'admin' ? 'JPATH_ADMINISTRATOR' : 'JPATH_SITE';
            $destination = '/components/com_sportsmanagement/tmpl/' . $name . '/' . $file;
            $guard = "\\defined('_JEXEC')ordie;";
            $plainGuard = "defined('_JEXEC')ordie;";
            $bridge = 'require' . $root . '.' . var_export($destination, true) . ';';
            if ($code === $guard . $bridge || $code === $plainGuard . $bridge) {
                $templateBridges[] = $file;
            } else {
                $differentImplementations[] = $file;
            }
        }
    }
    $formats = [];
    $aliases = [];
    $legacyLoaders = [];
    $nativeAliases = [];
    $nativeLegacyPaths = [];
    foreach ($viewFiles as $file) {
        $format = substr(basename($file), 5, -4);
        $formats[$format] = isset($nativeDirs[$name])
            && is_file($nativeDirs[$name] . '/' . ucfirst($format) . 'View.php');
        $legacySource = (string) file_get_contents($file);
        $aliases[$format] = str_contains($legacySource, 'class_alias(');
        $legacyLoaders[$format] = $area === 'admin' && $name === 'match' && $format === 'html'
            && str_contains($legacySource, "require_once dirname(__DIR__, 2) . '/src/View/Match/LegacyView.php';")
            && is_file($native . '/Match/LegacyView.php');
        $source = $formats[$format] ? (string) file_get_contents($nativeDirs[$name] . '/' . ucfirst($format) . 'View.php') : '';
        $nativeAliases[$format] = str_contains($source, 'class_alias(');
        $nativeLegacyPaths[$format] = str_contains($source, '/views/');
    }
    $rows[$name] = [
        'native_view_files_exist' => (object) $formats,
        'legacy_view_contains_alias' => (object) $aliases,
        'legacy_view_uses_compatibility_loader' => (object) $legacyLoaders,
        'native_view_contains_alias' => (object) $nativeAliases,
        'native_view_references_legacy_path' => (object) $nativeLegacyPaths,
        'legacy_template_count' => count($oldTemplates),
        'missing_native_templates' => $missing,
        'different_native_templates' => $different,
        'verified_legacy_template_bridges' => $templateBridges,
        'different_template_implementations' => $differentImplementations,
    ];
}
echo json_encode(['area' => $area, 'legacy_view_count' => count($rows), 'native_only_view_directories' => array_values(array_diff(array_keys($nativeDirs), array_keys($rows))), 'views' => (object) $rows],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
