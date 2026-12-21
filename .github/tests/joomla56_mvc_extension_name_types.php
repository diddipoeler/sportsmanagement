<?php
/**
 * Exercise native extension-directory filtering and MVC lookup under PHP 8.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}
namespace Joomla\CMS {
    final class Factory {
        public static mixed $view = 'valid-extension';
        /** Expose the simulated current view through Joomla's application contract. */
        public static function getApplication(): \Joomla\CMS\Application\CMSApplicationInterface {
            return new class implements \Joomla\CMS\Application\CMSApplicationInterface {
                /** Provide a request input fixture that can return malformed values. */
                public function getInput(): object {
                    return new class {
                        /** Return the test's current extension view identifier. */
                        public function getCmd(string $name, string $default = ''): mixed {
                            return $name === 'view' ? Factory::$view : $default;
                        }
                    };
                }
            };
        }
    }
}
namespace Joomla\CMS\MVC\Factory {
    class MVCFactory {}
}
namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementSiteApplicationResolver {
        /** Return the same simulated active site client used by MVC dispatch. */
        public static function resolve(): \Joomla\CMS\Application\CMSApplicationInterface {
            return \Joomla\CMS\Factory::getApplication();
        }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Return the requested language key in the isolated icon test. */
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Component {
    final class ComponentHelper {
        /** Supply the component's default image presentation settings. */
        public static function getParams(string $option): object {
            return new class {
                /** Leave optional thumbnail libraries and popups disabled. */
                public function get(string $key, mixed $default = null): mixed { return $default; }
            };
        }
    }
}
namespace Joomla\Filesystem {
    final class Path {
        /** Preserve the fixture's already normalized local filesystem path. */
        public static function clean(string $path): string { return $path; }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Return a deterministic Joomla root for icon rendering. */
        public static function root(bool $pathOnly = false): string { return '/joomla'; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Produce a marker for each routed team icon without Joomla HTML services. */
        public static function link(string $url, string $label): string { return '[' . $url . ']'; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class RouteHelper {
        public static array $calls = [];
        /** Capture destination and context supplied to the native route helper. */
        public static function getSportsmanagementRoute(string $view, array $parameters): string {
            self::$calls[$view] = $parameters;
            return 'index.php?view=' . $view;
        }
    }
    final class CountriesHelper {
        /** Return a marker identifying the native country helper call. */
        public static function getCountryFlag(string $country): string {
            return 'native-flag:' . $country;
        }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Service\ExtensionDirectoryRegistry;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementMVCFactory;
    use Joomla\CMS\Factory;
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementHelper;
    use Diddipoeler\Component\SportsManagement\Site\Legacy\RankingLegacyHelper;
    use Diddipoeler\Component\SportsManagement\Site\Helper\RouteHelper;

    define('_JEXEC', 1);
    $temp = sys_get_temp_dir() . '/jsm-mvc-' . bin2hex(random_bytes(6));
    define('JPATH_ADMINISTRATOR', $temp . '/administrator');
    define('JPATH_SITE', $temp . '/site');
    define('JPATH_BASE', JPATH_SITE);

    $extensionsRoot = JPATH_SITE . '/components/com_sportsmanagement/extensions';
    $validPath = $extensionsRoot . '/valid-extension/admin';
    if (!mkdir($validPath, 0700, true) || !mkdir($extensionsRoot . '/site-only', 0700)) {
        throw new \RuntimeException('Could not create the MVC extension fixture.');
    }

    register_shutdown_function(static function () use ($temp): void {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temp, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($temp);
    });

    /** Assert path validation without relying on PHP assertion settings. */
    function extensionCheck(bool $valid, string $message): void
    {
        if (!$valid) {
            throw new \RuntimeException($message);
        }
    }

    require dirname(__DIR__, 2) . '/site/src/Service/ExtensionDirectoryRegistry.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/SportsManagementMVCFactory.php';
    require dirname(__DIR__, 2) . '/admin/src/Helper/SportsManagementHelper.php';
    require dirname(__DIR__, 2) . '/site/src/Legacy/RankingLegacyHelper.php';

    $factory = new SportsManagementMVCFactory();
    $method = new \ReflectionMethod($factory, 'legacySearchPaths');
    $base = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement';
    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        extensionCheck(ExtensionDirectoryRegistry::forView('valid-extension', $extensionsRoot) === ['valid-extension'],
            'Installed extension was not discovered.');
        extensionCheck(SportsManagementHelper::getExtensions() === ['valid-extension']
            && RankingLegacyHelper::getExtensions() === ['valid-extension'],
            'Shared presentation and ranking helpers did not use the installed extension registry.');
        extensionCheck($method->invoke($factory, 'Administrator') === [$base, $validPath],
            'Native MVC lookup omitted the installed extension.');
        extensionCheck(ExtensionDirectoryRegistry::administratorPaths(
            ['valid-extension', [], new \stdClass(), false, 22, '../outside', 'not-installed', 'site-only', 'valid-extension'],
            $extensionsRoot
        ) === [$validPath], 'Malformed or duplicate extension paths were not filtered.');
        foreach ([[], new \stdClass(), false, 22, '../outside', 'bad/name', "valid-extension\n", '', 'not-installed'] as $invalid) {
            Factory::$view = $invalid;
            extensionCheck(ExtensionDirectoryRegistry::forView($invalid, $extensionsRoot) === [],
                'Invalid view unexpectedly resolved an extension.');
            extensionCheck(SportsManagementHelper::getExtensions() === [] && RankingLegacyHelper::getExtensions() === [],
                'Malformed view reached a presentation extension directory.');
            extensionCheck($method->invoke($factory, 'Administrator') === [$base],
                'Invalid view reached an administrator extension directory.');
        }
        Factory::$view = 'site-only';
        extensionCheck($method->invoke($factory, 'Administrator') === [$base],
            'Site-only extension incorrectly supplied an administrator directory.');
        Factory::$view = 'valid-extension';
        extensionCheck($method->invoke($factory, 'Site') === [JPATH_SITE . '/components/com_sportsmanagement'],
            'Administrator extension paths leaked into site dispatch.');
        $team = (object) [
            'id' => 7, 'projectteamid' => 7, 'projectteam_slug' => '7:test', 'name' => 'Test Team',
            'team_id' => 10, 'club_id' => 11, 'division_id' => 0, 'project_id' => 99, 'country' => 'DEU',
        ];
        $config = [];
        extensionCheck(SportsManagementHelper::showTeamIcons($team, $config) === '<ul class="list-inline"></ul>',
            'Disabled team icons required administrator request context or undefined settings.');
        $config = array_fill_keys([
            'show_team_link', 'show_alltime_team_link', 'show_plan_link', 'show_curve_link',
            'show_teaminfo_link', 'show_club_link', 'show_teamstats_link', 'show_clubplan_link', 'show_rivals_link',
        ], true);
        $icons = SportsManagementHelper::showTeamIcons($team, $config, 1, 2026);
        extensionCheck(array_keys(RouteHelper::$calls) === [
            'roster', 'rosteralltime', 'teamplan', 'curve', 'teaminfo', 'clubinfo', 'teamstats', 'clubplan', 'rivals',
        ] && substr_count($icons, 'list-inline-item') === 9, 'Team icon destinations changed.');
        foreach (RouteHelper::$calls as $route) {
            extensionCheck($route['cfg_which_database'] === 1 && $route['s'] === 2026 && $route['p'] === 99,
                'Team icon native route lost its project or database context.');
        }
        ob_start();
        SportsManagementHelper::showClubIcon($team, 2);
        $flag = ob_get_clean();
        extensionCheck($flag === 'native-flag:DEU', 'Club flag rendering still depends on a global country alias.');
        extensionCheck(!class_exists('sportsmanagementHelper', false) && !class_exists('JSMCountries', false),
            'Native lookup or club flag rendering loaded a global helper alias.');
    } finally {
        restore_error_handler();
    }

    echo "MVC extension paths: native registry, invalid records ignored, installed directory retained.\n";
}
