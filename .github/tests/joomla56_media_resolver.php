<?php
/**
 * Standalone regression tests for the shared Joomla 5/6 media resolver.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Database {
    interface DatabaseInterface {}
}
namespace Joomla\CMS\Uri {
    final class Uri
    {
        /** Provide a simulated Joomla installation root without a trailing slash. */
        public static function root(): string
        {
            return 'https://local.example.test/joomla';
        }
    }
}
namespace Joomla\CMS\Component {
    final class ComponentHelper
    {
        public static mixed $server = '';
        public static int $reads = 0;

        /** Record component configuration access and supply the configured media server. */
        public static function getParams(string $component): object
        {
            if ($component !== 'com_sportsmanagement') {
                throw new \RuntimeException('Unexpected component identifier.');
            }
            ++self::$reads;

            return new class {
                /** Return the media server fixture for the expected configuration key. */
                public function get(string $key, mixed $default = null): mixed
                {
                    if ($key !== 'cfg_which_database_server') {
                        throw new \RuntimeException('Unexpected media setting.');
                    }

                    return ComponentHelper::$server;
                }
            };
        }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementMediaResolver as Resolver;
    use Joomla\CMS\Component\ComponentHelper;
    use Joomla\Database\DatabaseInterface;

    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Service/SportsManagementMediaResolver.php';

    $local = new class implements DatabaseInterface {};
    $external = new class implements DatabaseInterface {};
    $localBase = 'https://local.example.test/joomla/';
    $prefix = 'https://cdn.example.test/';
    $maxLength = $prefix . str_repeat('a', 2048 - strlen($prefix));

    foreach ([
        [$prefix, $prefix],
        ['https://cdn.example.test/media', $prefix . 'media/'],
        ['http://cdn.example.test:8080/media/', 'http://cdn.example.test:8080/media/'],
        [$maxLength, $maxLength . '/'],
        [$maxLength . 'a', ''],
        ['https://user@cdn.example.test/media', ''],
        ['https://user:secret@cdn.example.test/media', ''],
        ['https://cdn.example.test/media?token=x', ''],
        ['https://cdn.example.test/media#fragment', ''],
        ["https://cdn.example.test/\nmedia", ''],
        ["https://cdn.example.test/\x00media", ''],
        ['https://cdn.example.test/media\\unsafe', ''],
        ['https://bad host/media', ''],
        ['//cdn.example.test/media', ''],
        ['file:///tmp/media', ''],
        ['javascript:alert(1)', ''],
        ['https://', ''],
        ['', ''],
        [null, ''],
        [true, ''],
        [1, ''],
        [['https://cdn.example.test'], ''],
        [new \stdClass(), ''],
    ] as [$raw, $expected]) {
        ComponentHelper::$server = $raw;
        $reads = ComponentHelper::$reads;

        if (Resolver::externalBase($raw) !== $expected
            || Resolver::forConnection($local, $local) !== $localBase
            || ComponentHelper::$reads !== $reads
            || Resolver::forConnection($external, $local) !== $expected
            || ComponentHelper::$reads !== $reads + 1) {
            throw new \RuntimeException('Media resolver regression: ' . var_export($raw, true));
        }
    }

    echo "Shared SportsManagement media resolver: OK\n";
}
