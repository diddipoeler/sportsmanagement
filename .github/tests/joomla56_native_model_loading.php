<?php
/**
 * Load installed native site and administrator model classes in isolated PHP processes.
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

if ($argc <= 2) {
    $files = glob($base . '/Model/*Model.php') ?: [];
    if (count($files) < ($client === 'Site' ? 99 : 129)) {
        throw new RuntimeException('Unexpectedly incomplete native model inventory: ' . count($files));
    }
    $failed = [];
    foreach ($files as $file) {
        $name = basename($file, '.php');
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($client) . ' ' . escapeshellarg($name);
        passthru($command, $status);
        if ($status !== 0) {
            $failed[] = $name;
        }
    }
    printf("Checked %d installed %s models; %d failures.\n", count($files), $client, count($failed));
    if ($failed !== []) {
        fwrite(STDERR, 'Failed models: ' . implode(', ', $failed) . PHP_EOL);
        exit(1);
    }
    exit(0);
}

$name = $argv[2];
if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $name)) {
    throw new InvalidArgumentException('Invalid native model name.');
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

$class = 'Diddipoeler\\Component\\SportsManagement\\' . $client . '\\Model\\' . $name;
echo 'Checking ' . $class . PHP_EOL;
if (!class_exists($class)) {
    throw new RuntimeException('Native model missing: ' . $class);
}
new ReflectionClass($class);
echo "PASS: $name" . PHP_EOL;
