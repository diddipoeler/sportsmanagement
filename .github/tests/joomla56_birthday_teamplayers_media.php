<?php
/**
 * Verify local and external portrait media selection for Birthday and Teamplayers.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Registry {
    final class Registry {
        /** Store component settings without a Joomla installation. */
        public function __construct(private array $values = []) {}
        /** Return the configured value or the requested default. */
        public function get(string $key, mixed $default = null): mixed {
            return $this->values[$key] ?? $default;
        }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Represent a local Joomla installation in a subdirectory. */
        public static function root(): string { return 'https://local.example.test/joomla/'; }
    }
}
namespace {
    use Joomla\Registry\Registry;
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/site/src/Service/SportsManagementMediaResolver.php';
    $root = dirname(__DIR__, 2);
    require $root . '/modules/mod_sportsmanagement_birthday/src/Helper/BirthdayHelper.php';
    require $root . '/modules/mod_sportsmanagement_teamplayers/src/Helper/TeamPlayersHelper.php';

    $birthday = new \Diddipoeler\Module\SportsManagementBirthday\Site\Helper\BirthdayHelper();
    $team = new \Diddipoeler\Module\SportsManagementTeamPlayers\Site\Helper\TeamPlayersHelper();
    $local = 'https://local.example.test/joomla/';
    $remote = 'https://cdn.example.test/media/';

    foreach ([$birthday, $team] as $helper) {
        $server = new \ReflectionMethod($helper, 'pictureServer');
        foreach ([
            ['https://cdn.example.test/media', $remote],
            ['http://cdn.example.test/media/', 'http://cdn.example.test/media/'],
            ['https://user:secret@cdn.example.test/media', ''],
            ['https://cdn.example.test/media?token=secret', ''],
            ['https://cdn.example.test/media#fragment', ''],
            ["https://cdn.example.test/\nmedia", ''],
            ['https://cdn.example.test/media\\unsafe', ''],
            ['//cdn.example.test/media', ''],
            ['file:///tmp/media', ''],
            ['javascript:alert(1)', ''],
            [['https://cdn.example.test'], ''],
            ['', ''],
        ] as [$configured, $expected]) {
            $params = new Registry(['cfg_which_database_server' => $configured]);
            if ($server->invoke($helper, $params, true) !== $expected
                || $server->invoke($helper, $params, false) !== $local) {
                throw new \RuntimeException('Incorrect local or external portrait base: ' . get_class($helper));
            }
        }
    }

    $portrait = new \ReflectionMethod($birthday, 'pictureUrl');
    $image = new \ReflectionMethod($team, 'imageUrl');
    foreach ([
        ['images/player one.png', $remote . 'images/player%20one.png'],
        ['/images/player.png', $remote . 'images/player.png'],
        ['images/../private.png', ''],
        ['images/./player.png', ''],
        ['images/%2e%2e/private.png', ''],
        ['//evil.example.test/player.png', ''],
        ['images/player.png?token=1', ''],
        ['images/player.png#fragment', ''],
        ['images/', ''],
        ["images/\x00player.png", ''],
        ['javascript:alert(1)', ''],
    ] as [$path, $expected]) {
        $row = (object) ['picture' => $path, 'default_picture' => ''];
        if ($portrait->invoke($birthday, $row, true, $remote, true) !== $expected
            || $image->invoke($team, $path, $remote) !== $expected) {
            throw new \RuntimeException('Unexpected portrait URL for ' . json_encode($path));
        }
    }
    $row = (object) ['picture' => '../invalid.png', 'default_picture' => 'images/fallback.png'];
    if ($portrait->invoke($birthday, $row, true, $remote, true) !== $remote . 'images/fallback.png'
        || $portrait->invoke($birthday, $row, false, $remote, true) !== ''
        || $portrait->invoke($birthday, $row, true, '', true) !== ''
        || $image->invoke($team, 'images/player.png', '') !== ''
        || $image->invoke($team, 'images/player.png', $local) !== $local . 'images/player.png') {
        throw new \RuntimeException('Portrait fallback or display preference changed.');
    }

    echo "Birthday and Teamplayers portrait server regressions: OK\n";
}
