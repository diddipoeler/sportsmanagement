<?php
/**
 * Regression checks for Random Player database selectors and safe media URLs.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Uri {
    final class Uri
    {
        /**
         * Return the installation root used by relative image URL tests.
         *
         * @return string Simulated Joomla subdirectory installation URL.
         */
        public static function root(): string
        {
            return 'https://sports.example.test/subdir/';
        }
    }
}

namespace Joomla\CMS\Component {
    final class ComponentHelper
    {
        public static mixed $placeholder = '';
        public static mixed $server = '';

        /**
         * Provide placeholder component parameters for the media fallback test.
         *
         * @param string $name Requested Joomla component.
         * @return object Registry-like component settings fixture.
         */
        public static function getParams(string $name): object
        {
            return new class {
                /**
                 * Read the simulated player placeholder parameter.
                 *
                 * @param string $key Component configuration key.
                 * @param mixed $default Default when unset.
                 * @return mixed Fixture placeholder, including malformed values.
                 */
                public function get(string $key, mixed $default = null): mixed
                {
                    return match ($key) {
                        'ph_player' => ComponentHelper::$placeholder,
                        'cfg_which_database_server' => ComponentHelper::$server,
                        default => $default,
                    };
                }
            };
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/site/src/Service/SportsManagementMediaResolver.php';
    define('JPATH_ROOT', '/nonexistent-joomla-site');

    require dirname(__DIR__, 2)
        . '/modules/mod_sportsmanagement_randomplayer/src/Helper/RandomPlayerHelper.php';

    $class = \Diddipoeler\Module\SportsManagementRandomPlayer\Site\Helper\RandomPlayerHelper::class;
    $helper = new $class();
    $selector = new \ReflectionMethod($class, 'nonNegativeSelector');
    $databaseChoice = new \ReflectionMethod($class, 'databaseSelector');
    $media = new \ReflectionMethod($class, 'mediaUrl');
    $picture = new \ReflectionMethod($class, 'picture');

    foreach ([
        [0, 0], [7, 7], ['0007', 7], ['000', 0],
        [true, null], [false, null], [['7'], null], ['7bad', null],
        ['-1', null], [PHP_INT_MAX . '0', null],
    ] as [$raw, $expected]) {
        if ($selector->invoke(null, $raw) !== $expected) {
            throw new \RuntimeException('Random Player malformed database selector accepted.');
        }
    }

    // Generic nonnegative settings can exceed one; a database mode cannot.
    foreach ([
        [0, 0], [1, 1], ['0', 0], ['1', 1], ['0000', 0], ['0001', 1],
        [2, null], ['2', null], [7, null], ['0007', null],
        [-1, null], [true, null], [false, null], [['1'], null],
        ['1junk', null], ['1.0', null], [' 1', null],
        [PHP_INT_MAX . '0', null],
    ] as [$raw, $expected]) {
        if ($databaseChoice->invoke(null, $raw) !== $expected) {
            throw new \RuntimeException('Random Player unsupported database mode accepted.');
        }
    }

    foreach ([
        ['images/player logo.png', 'https://sports.example.test/subdir/images/player%20logo.png'],
        ['/images/team.png', 'https://sports.example.test/subdir/images/team.png'],
        ['https://cdn.example.test/player.png', 'https://cdn.example.test/player.png'],
        ['https://user:secret@cdn.example.test/player.png', ''],
        ['https://bad host/player.png', ''],
        ['javascript:alert(1)', ''],
        ['//cdn.example.test/player.png', ''],
        ['images/../private.png', ''],
        ['images/%2e%2e/private.png', ''],
        ['images/player.png?redirect=x', ''],
        ['images/player.png#fragment', ''],
        ["images/player.png\0", ''],
        ["\nimages/player.png", ''],
        ['images\\player.png', ''],
    ] as [$raw, $expected]) {
        if ($media->invoke($helper, $raw) !== $expected) {
            throw new \RuntimeException('Random Player unsafe image URL accepted: ' . $raw);
        }
    }

    $validRows = new \ReflectionMethod($class, 'validRows');
    $valid = (object) ['projectteam_id' => '42', 'project_id' => 7];
    $rows = [
        null,
        ['projectteam_id' => 1, 'project_id' => 2],
        (object) ['projectteam_id' => -1, 'project_id' => 2],
        (object) ['projectteam_id' => true, 'project_id' => 2],
        (object) ['projectteam_id' => '1junk', 'project_id' => 2],
        (object) ['projectteam_id' => PHP_INT_MAX . '0', 'project_id' => 2],
        (object) ['projectteam_id' => 1],
        $valid,
    ];
    if ($validRows->invoke(null, $rows, ['projectteam_id', 'project_id']) !== [$valid]
        || $validRows->invoke(null, false, ['projectteam_id']) !== []) {
        throw new \RuntimeException('Random Player accepted malformed database rows.');
    }

    \Joomla\CMS\Component\ComponentHelper::$placeholder = ['invalid'];
    if ($picture->invoke($helper, '') !== '') {
        throw new \RuntimeException('Random Player invalid image placeholder was accepted.');
    }

    $server = new \ReflectionMethod($class, 'pictureServer');
    $local = 'https://sports.example.test/subdir/';
    $remote = 'https://cdn.example.test/media/';
    foreach ([
        ['https://cdn.example.test/media', $remote],
        ['http://cdn.example.test/media/', 'http://cdn.example.test/media/'],
        ['https://user:secret@cdn.example.test/media', ''],
        ['https://cdn.example.test/media?token=1', ''],
        ['https://cdn.example.test/media#fragment', ''],
        ["https://cdn.example.test/\nmedia", ''],
        ['https://cdn.example.test/media\\unsafe', ''],
        ['//cdn.example.test/media', ''],
        ['javascript:alert(1)', ''],
        [['invalid'], ''],
        ['', ''],
    ] as [$configured, $expected]) {
        \Joomla\CMS\Component\ComponentHelper::$server = $configured;
        if ($server->invoke($helper, true) !== $expected
            || $server->invoke($helper, false) !== $local) {
            throw new \RuntimeException('Random Player media base validation failed.');
        }
    }

    \Joomla\CMS\Component\ComponentHelper::$placeholder = 'images/placeholder.png';
    if ($picture->invoke($helper, 'images/player one.png', $remote, true) !== $remote . 'images/player%20one.png'
        || $picture->invoke($helper, 'images/player.png', $local, false) !== $local . 'images/placeholder.png'
        || $picture->invoke($helper, 'images/player.png', '', true) !== $local . 'images/placeholder.png'
        || $media->invoke($helper, 'images/team.png', $remote) !== $remote . 'images/team.png'
        || $media->invoke($helper, 'images/flag.png', '') !== ''
        || $media->invoke($helper, '../private.png', $remote) !== '') {
        throw new \RuntimeException('Random Player effective media base or placeholder regression.');
    }

    echo "Random Player selector and media regression checks passed.\n";
}
