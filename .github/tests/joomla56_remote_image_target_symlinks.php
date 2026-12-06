<?php
/**
 * Joomla 5/6 administrator image destination and symlink regression tests.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

define('_JEXEC', 1);

$base = sys_get_temp_dir() . '/jsm-image-target-' . getmypid();
$images = $base . '/images/com_sportsmanagement/database';
$outside = $base . '/external';

if (!@mkdir($images, 0700, true) || !@mkdir($outside, 0700, true)) {
    throw new RuntimeException('Unable to prepare isolated image destination test.');
}

define('JPATH_ROOT', $base);

try {
    require_once dirname(__DIR__, 2) . '/admin/src/Helper/RemoteImageDownloadHelper.php';

    $helper = new \Diddipoeler\Component\SportsManagement\Administrator\Helper\RemoteImageDownloadHelper();
    $check = new ReflectionMethod($helper, 'isAllowedTargetPath');

    foreach ([
        [$images . '/clubs/club.png', true],
        [$images . '/photo.JPG', true],
        [$images . '/photo.webp', true],
        [$images . '/../escape.png', false],
        [$images . '/clubs/../../escape.png', false],
        [$outside . '/escape.png', false],
        [$images . '/photo.svg', false],
        [$images . '/photo.php', false],
        [$images . '/sub//photo.jpg', false],
    ] as [$path, $expected]) {
        if ($check->invoke($helper, $path) !== $expected) {
            throw new RuntimeException('Invalid image target path validation: ' . $path);
        }
    }

    if (!symlink($outside, $images . '/linked')) {
        throw new RuntimeException('Unable to create a test directory symlink.');
    }

    if (!symlink($outside . '/image.jpg', $images . '/linked-image.jpg')) {
        throw new RuntimeException('Unable to create a test file symlink.');
    }

    foreach ([$images . '/linked/image.jpg', $images . '/linked-image.jpg'] as $path) {
        if ($check->invoke($helper, $path)) {
            throw new RuntimeException('Administrator image download accepted an escaping symlink.');
        }
    }

    // A small valid PNG fixture exercises exclusive image storage without networking.
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=', true);
    $target = $images . '/fixture.png';
    if (!$helper->storeNewImage($target, $png) || file_get_contents($target) !== $png) {
        throw new RuntimeException('Valid image could not be stored.');
    }
    if ($helper->storeNewImage($target, $png) || file_get_contents($target) !== $png) {
        throw new RuntimeException('Existing image was not protected.');
    }
    foreach ([$images . '/wrong.jpg', $images . '/linked/escape.png', $outside . '/escape.png'] as $unsafe) {
        if ($helper->storeNewImage($unsafe, $png)) {
            throw new RuntimeException('Unsafe image destination accepted.');
        }
    }
    if ($helper->storeNewImage($images . '/invalid.png', 'not an image')) {
        throw new RuntimeException('Invalid image bytes accepted.');
    }
    $public = new ReflectionMethod($helper, 'isPublicIp');
    foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', '100.64.0.1', '::1', '::ffff:127.0.0.1', 'fc00::1', 'ff02::1'] as $address) {
        if ($public->invoke($helper, $address)) {
            throw new RuntimeException('Non-public address accepted.');
        }
    }
    foreach (['8.8.8.8', '2606:4700:4700::1111'] as $address) {
        if (!$public->invoke($helper, $address)) {
            throw new RuntimeException('Public address rejected.');
        }
    }
    echo "Joomla 5/6 image download destination checks passed.\n";
} finally {
    @unlink($images . '/fixture.png');
    @unlink($images . '/linked-image.jpg');
    @unlink($images . '/linked');
    @rmdir($images);
    @rmdir(dirname($images));
    @rmdir(dirname(dirname($images)));
    @rmdir($outside);
    @rmdir($base);
}
