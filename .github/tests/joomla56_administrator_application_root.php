<?php
/**
 * Resolving the administrator application on the site must not move the site root.
 */
namespace Joomla\CMS\Uri {
    final class Uri
    {
        public static string $path = '/subfolder';

        public static function root($pathonly = false, $path = null)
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
        public function __construct()
        {
            // Joomla does the same: the administrator assumes to live one folder below the site.
            \Joomla\CMS\Uri\Uri::root(null, '');
        }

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

        public static function reset(): void
        {
            self::$container = null;
        }

        public static function getContainer(): object
        {
            return self::$container ??= new class {
                private ?object $app = null;

                public function get(string $class): object
                {
                    return $this->app ??= new $class();
                }
            };
        }
    }
}

namespace {
    \define('_JEXEC', 1);

    // The component has two resolvers. The global helper uses the one in Service.
    foreach (['Helper', 'Service'] as $folder) {
        require \dirname(__DIR__, 2) . "/admin/src/$folder/SportsManagementAdministratorApplicationResolver.php";

        $resolver = "Diddipoeler\\Component\\SportsManagement\\Administrator\\$folder\\SportsManagementAdministratorApplicationResolver";

        // A new container per resolver, so each one creates the application itself.
        \Joomla\CMS\Factory::reset();

        foreach ([1, 2] as $call) {
            $resolver::resolve();

            if (\Joomla\CMS\Uri\Uri::root(true) !== '/subfolder') {
                \fwrite(STDERR, "Site root changed by the $folder resolver on call $call\n");
                exit(1);
            }
        }
    }

    echo "OK\n";
}
