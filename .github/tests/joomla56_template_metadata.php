<?php
/**
 * Test template title resolution with and without historical metadata files.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
define('_JEXEC', 1);

use Diddipoeler\Component\SportsManagement\Administrator\Helper\TemplateMetadataHelper;

require dirname(__DIR__, 2) . '/admin/src/Helper/TemplateMetadataHelper.php';
$source = dirname(__DIR__, 2) . '/site';

// Configuration-only templates must retain their titles without a fake MVC view.
foreach (['flash', 'map', 'overall', 'predictionflash', 'predictionoverall', 'tree'] as $name) {
    $file = $source . '/src/Metadata/Template/' . $name . '.xml';
    $metadata = is_file($file) ? simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NONET) : false;
    $expected = $metadata && isset($metadata->layout) ? (string) $metadata->layout->attributes()->title : '';
    if ($expected === '' || TemplateMetadataHelper::title($source, $name) !== $expected) {
        throw new RuntimeException('Template metadata title missing: ' . $name);
    }
}

// Reproduce an installer that contains only the native metadata.
$root = sys_get_temp_dir() . '/jsm-meta-' . bin2hex(random_bytes(6));
mkdir($root . '/tmpl/sample', 0700, true);
mkdir($root . '/src/Metadata/Template', 0700, true);
mkdir($root . '/views/sample/tmpl', 0700, true);
$native = $root . '/tmpl/sample/default.xml';
$legacy = $root . '/views/sample/tmpl/default.xml';
$config = $root . '/src/Metadata/Template/sample.xml';
try {
    file_put_contents($native, '<metadata><layout title="NATIVE"/></metadata>');
    if (TemplateMetadataHelper::title($root, 'sample') !== 'NATIVE') {
        throw new RuntimeException('New-only installation lost the metadata title.');
    }
    file_put_contents($legacy, '<metadata><layout title="LEGACY"/></metadata>');
    file_put_contents($config, '<metadata><layout title="CONFIG"/></metadata>');
    if (TemplateMetadataHelper::title($root, 'sample') !== 'NATIVE') {
        throw new RuntimeException('Native metadata must take precedence.');
    }
    unlink($native);
    if (TemplateMetadataHelper::title($root, 'sample') !== 'CONFIG') {
        throw new RuntimeException('Configuration-only template lost its title.');
    }
    unlink($config);
    if (TemplateMetadataHelper::title($root, 'sample') !== 'LEGACY'
        || TemplateMetadataHelper::title($root, '../sample') !== '') {
        throw new RuntimeException('Legacy metadata fallback or basename validation failed.');
    }
} finally {
    foreach ([$native, $legacy, $config] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach (['/views/sample/tmpl', '/views/sample', '/views', '/tmpl/sample', '/tmpl',
              '/src/Metadata/Template', '/src/Metadata', '/src', ''] as $path) {
        rmdir($root . $path);
    }
}
echo "Native template metadata lookup verified.\n";
