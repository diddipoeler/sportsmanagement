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
        public static function getContainer(): object
        {
            return new class {
                public function get(string $class): object
                {
                    static $app = null;

                    return $app ??= new $class();
                }
            };
        }
    }
}

namespace {
    \define('_JEXEC', 1);

    require \dirname(__DIR__, 2) . '/admin/src/Helper/SportsManagementAdministratorApplicationResolver.php';

    $resolver = \Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementAdministratorApplicationResolver::class;

    foreach ([1, 2] as $call) {
        $resolver::resolve();

        if (\Joomla\CMS\Uri\Uri::root(true) !== '/subfolder') {
            \fwrite(STDERR, "Site root changed on call $call\n");
            exit(1);
        }
    }

    echo "OK\n";
}
