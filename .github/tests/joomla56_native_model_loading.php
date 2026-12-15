<?php
/**
 * Load installed native frontend model classes in isolated PHP processes.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

$root = '/var/www/html';
$site = $root . '/components/com_sportsmanagement/src';

if ($argc === 1) {
    $files = glob($site . '/Model/*Model.php') ?: [];
    if (count($files) < 80) {
        throw new RuntimeException('Unexpectedly incomplete native model inventory: ' . count($files));
    }
    $failed = [];
    foreach ($files as $file) {
        $name = basename($file, '.php');
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($name);
        passthru($command, $status);
        if ($status !== 0) {
            $failed[] = $name;
        }
    }
    printf("Checked %d installed frontend models; %d failures.\n", count($files), count($failed));
    if ($failed !== []) {
        fwrite(STDERR, 'Failed models: ' . implode(', ', $failed) . PHP_EOL);
        exit(1);
    }
    exit(0);
}

$name = $argv[1];
if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $name)) {
    throw new InvalidArgumentException('Invalid native model name.');
}

define('_JEXEC', 1);
define('JPATH_BASE', $root);
require JPATH_BASE . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

$prefix = 'Diddipoeler\\Component\\SportsManagement\\Site\\';
$loader = new \Composer\Autoload\ClassLoader();
$loader->addPsr4($prefix, $site);
$loader->addPsr4('Diddipoeler\\Component\\SportsManagement\\Administrator\\',
    JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src');
$loader->register(true);

$class = $prefix . 'Model\\' . $name;
echo 'Checking ' . $class . PHP_EOL;
if (!class_exists($class)) {
    throw new RuntimeException('Native model missing: ' . $class);
}
new ReflectionClass($class);
echo "PASS: $name" . PHP_EOL;
