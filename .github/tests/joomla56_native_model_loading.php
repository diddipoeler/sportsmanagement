<?php
/**
 * Load installed native site and administrator MVC classes in isolated PHP processes.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = '/var/www/html';
$site = $root . '/components/com_sportsmanagement/src';
$admin = $root . '/administrator/components/com_sportsmanagement/src';
$client = $argv[1] ?? 'Site';
if (!in_array($client, ['Site', 'Administrator'], true)) {
    throw new InvalidArgumentException('Invalid MVC client.');
}
$base = $client === 'Site' ? $site : $admin;

$kind = $argv[2] ?? 'Model';
if (!in_array($kind, ['Model', 'Controller', 'View'], true)) {
    throw new InvalidArgumentException('Invalid MVC class kind.');
}

if ($argc <= 3) {
    $files = glob($base . ($kind === 'View' ? '/View/*/HtmlView.php' : '/' . $kind . '/*' . $kind . '.php')) ?: [];
    $minimum = $kind === 'Model' ? ($client === 'Site' ? 99 : 129) : 1;
    if (count($files) < $minimum) {
        throw new RuntimeException('Unexpectedly incomplete native ' . $kind . ' inventory: ' . count($files));
    }
    $failed = [];
    foreach ($files as $file) {
        $name = $kind === 'View' ? basename(dirname($file)) : basename($file, '.php');
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($client) . ' ' . escapeshellarg($kind) . ' ' . escapeshellarg($name);
        passthru($command, $status);
        if ($status !== 0) {
            $failed[] = $name;
        }
    }
    if ($kind === 'Model') {
        printf("Checked %d installed %s models; %d failures.\n", count($files), $client, count($failed));
    } else {
        printf("Checked %d installed %s %s classes; %d failures.\n", count($files), $client, $kind, count($failed));
    }
    if ($failed !== []) {
        fwrite(STDERR, 'Failed ' . strtolower($kind) . ' classes: ' . implode(', ', $failed) . PHP_EOL);
        exit(1);
    }
    exit(0);
}

$name = $argv[3];
if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $name)
    || ($kind !== 'View' && !str_ends_with($name, $kind))) {
    throw new InvalidArgumentException('Invalid native class name.');
}

define('_JEXEC', 1);
define('JPATH_BASE', $client === 'Site' ? $root : $root . '/administrator');
require JPATH_BASE . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

$prefix = 'Diddipoeler\\Component\\SportsManagement\\Site\\';
$loader = new \Composer\Autoload\ClassLoader();
$loader->addPsr4($prefix, $site);
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src');
$loader->register(true);

$class = 'Diddipoeler\\Component\\SportsManagement\\' . $client . '\\' . $kind . '\\' . $name;
if ($kind === 'View') {
    $class .= '\\HtmlView';
}
echo 'Checking ' . $class . PHP_EOL;
if (!class_exists($class)) {
    throw new RuntimeException('Native MVC class missing: ' . $class);
}
new ReflectionClass($class);
echo "PASS: $name" . PHP_EOL;
