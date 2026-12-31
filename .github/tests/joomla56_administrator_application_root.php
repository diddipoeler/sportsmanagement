<?php
/**
 * Verify that resolving the administrator application preserves the request URI root.
 *
 * @version 5.6.0
 * @author diddipoeler, ortwin20000
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Uri {
    final class Uri
    {
        public static string $path = '';

        /** Simulate the Joomla URI root getter and optional path setter. */
        public static function root($pathonly = false, $path = null): string
        {
            if ($path !== null) {
                self::$path = $path;
            }

            return $pathonly ? self::$path : 'http://localhost' . self::$path . '/';
        }
    }
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface
    {
    }

    final class AdministratorApplication implements CMSApplicationInterface
    {
        /** Simulate Joomla initializing the administrator application in a subdirectory. */
        public function __construct()
        {
            \Joomla\CMS\Uri\Uri::root(false, '');
        }

        /** Verify the expected Joomla client. */
        public function isClient(string $client): bool
        {
            return $client === 'administrator';
        }
    }
}

namespace Joomla\CMS {
    final class Factory
    {
        private static ?object $container = null;

        /** Reset the container, selecting a normal lookup, failure or invalid service. */
        public static function reset(string $mode): void
        {
            self::$container = new class($mode) {
                private ?object $app = null;

                /** Store the requested fixture mode. */
                public function __construct(private string $mode) {}

                /** Emulate lazy creation, including a failure after mutating the root. */
                public function get(string $class): object
                {
                    if ($this->mode === 'throw') {
                        \Joomla\CMS\Uri\Uri::root(false, '/changed');
                        throw new \RuntimeException('Fixture lookup failed');
                    }
                    if ($this->mode === 'invalid') {
                        \Joomla\CMS\Uri\Uri::root(false, '/changed');
                        return new \stdClass();
                    }

                    return $this->app ??= new $class();
                }
            };
        }

        /** Return the isolated service container. */
        public static function getContainer(): object
        {
            return self::$container ?? throw new \LogicException('Reset the test container first.');
        }
    }
}

namespace {
    \define('_JEXEC', 1);

    /** Check both URI forms after each resolver call. */
    function assertRoot(string $expected, string $context): void
    {
        if (\Joomla\CMS\Uri\Uri::root(true) !== $expected
            || \Joomla\CMS\Uri\Uri::root() !== 'http://localhost' . $expected . '/') {
            throw new \RuntimeException('Unexpected URI root after ' . $context);
        }
    }

    foreach (['Helper', 'Service'] as $folder) {
        require \dirname(__DIR__, 2) . "/admin/src/$folder/SportsManagementAdministratorApplicationResolver.php";
        $resolver = "Diddipoeler\\Component\\SportsManagement\\Administrator\\$folder\\SportsManagementAdministratorApplicationResolver";

        foreach (['', '/subfolder', '/nested/sports'] as $path) {
            \Joomla\CMS\Uri\Uri::root(false, $path);
            \Joomla\CMS\Factory::reset('normal');
            foreach ([1, 2] as $call) {
                $app = $resolver::resolve();
                if (!$app->isClient('administrator')) {
                    throw new \RuntimeException('Wrong Joomla application');
                }
                assertRoot($path, "$folder normal lookup $call");
            }

            foreach (['throw', 'invalid'] as $mode) {
                \Joomla\CMS\Factory::reset($mode);
                $rejected = false;
                try {
                    $resolver::resolve();
                } catch (\RuntimeException $error) {
                    $rejected = true;
                    if ($mode === 'throw') {
                        $cause = $error->getPrevious() ?? $error;
                        if ($cause->getMessage() !== 'Fixture lookup failed') {
                            throw new \RuntimeException('Original lookup error was lost', 0, $error);
                        }
                    }
                }
                if (!$rejected) {
                    throw new \RuntimeException("$folder accepted a $mode service");
                }
                assertRoot($path, "$folder $mode lookup");
            }
        }
    }

    echo "Administrator URI root preserved for successful, repeated and failed resolution.\n";
}
