<?php
/**
 * Verify safe Joomla MVC dispatch and compatible native-first layout resolution.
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
namespace Joomla\Input {
    final class Input {}
}
namespace Joomla\CMS\MVC\Factory {
    class MVCFactory {
        public static array $requests = [];
        /** Simulate normal Joomla class resolution before a compatibility retry. */
        public function createController($name, $prefix, array $config, \Joomla\CMS\Application\CMSApplicationInterface $app, \Joomla\Input\Input $input) {
            self::$requests[] = ['controller', $name, $prefix, $config];
            $class = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\Controller\\' . ucfirst($name) . 'Controller';
            return class_exists($class, false) ? new $class() : null;
        }
        /** Simulate native namespaced models. */
        public function createModel($name, $prefix = '', array $config = []) {
            self::$requests[] = ['model', $name, $prefix, $config];
            $class = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\Model\\' . ucfirst($name) . 'Model';
            return class_exists($class, false) ? new $class() : null;
        }
        /** Capture both the first attempt and any retried view configuration. */
        public function createView($name, $prefix = '', $type = '', array $config = []) {
            self::$requests[] = ['view', $name, $prefix, $config, $type];
            $class = 'Diddipoeler\\Component\\SportsManagement\\' . $prefix . '\\View\\' . ucfirst($name) . '\\' . ucfirst($type) . 'View';
            return class_exists($class, false) ? (object) ['config' => $config] : null;
        }
    }
}
namespace Joomla\CMS {
    final class Factory {
        public static int $requests = 0;
        /** Return the active Joomla application with an installed extension view. */
        public static function getApplication(): \Joomla\CMS\Application\CMSApplicationInterface {
            return new class implements \Joomla\CMS\Application\CMSApplicationInterface {
                /** Supply the current view selection without a legacy helper. */
                public function getInput(): object {
                    return new class {
                        /** Return the requested installed extension identifier. */
                        public function getCmd(string $name, string $default = ''): string {
                            ++Factory::$requests;
                            return $name === 'view' ? 'valid-extension' : $default;
                        }
                    };
                }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy {
    final class LegacyBootstrap {
        public static array $views = [];
        public static function bootForView(string $view): void { self::$views[] = $view; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Legacy {
    final class LegacyBootstrap {
        public static array $views = [];
        public static function bootForView(string $view): void { self::$views[] = $view; }
        public static function bootViewForView(string $view): void { self::$views[] = $view; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\View\Nativefirst {
    final class HtmlView {}
}
namespace {
    use Joomla\CMS\Factory;
    use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyBootstrap as AdminBootstrap;
    use Diddipoeler\Component\SportsManagement\Site\Legacy\LegacyBootstrap as SiteBootstrap;
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementMVCFactory;
    use Joomla\CMS\MVC\Factory\MVCFactory;

    define('_JEXEC', 1);
    $temp = sys_get_temp_dir() . '/jsm-native-mvc-' . bin2hex(random_bytes(6));
    define('JPATH_SITE', $temp . '/site');
    define('JPATH_ADMINISTRATOR', $temp . '/administrator');
    $site = JPATH_SITE . '/components/com_sportsmanagement';
    $admin = JPATH_ADMINISTRATOR . '/components/com_sportsmanagement';
    $extension = $site . '/extensions/valid-extension/admin';

    /** Fail explicitly even when PHP assertions are disabled. */
    function expectMvc(bool $condition, string $message): void {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    /** Create only harmless isolated compatibility fixtures. */
    function writeMvc(string $file, string $code): void {
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0700, true);
        }
        file_put_contents($file, $code);
    }

    /** Prepare a legacy view and optionally a complete native HTML target. */
    function viewMvc(string $base, string $name, string $format = 'html', bool $native = true): void {
        writeMvc($base . '/views/' . $name . '/view.' . $format . '.php',
            '<?php class sportsmanagementView' . ucfirst($name) . ' {}');
        writeMvc($base . '/views/' . $name . '/tmpl/default.php', '<?php');
        if ($native) {
            writeMvc($base . '/tmpl/' . $name . '/default.php', '<?php');
        }
    }

    register_shutdown_function(static function () use ($temp): void {
        if (!is_dir($temp)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($temp, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($temp);
    });

    // A native registry must not force a global alias into the request.
    require dirname(__DIR__, 2) . '/site/src/Legacy/LegacySiteControllerAliases.php';
    require dirname(__DIR__, 2) . '/site/src/Service/ExtensionDirectoryRegistry.php';
    require dirname(__DIR__, 2) . '/admin/src/Service/SportsManagementMVCFactory.php';
    $factory = new SportsManagementMVCFactory();
    $app = new class implements \Joomla\CMS\Application\CMSApplicationInterface {};
    $input = new \Joomla\Input\Input();

    viewMvc($site, 'fresh');
    viewMvc($admin, 'adminfresh');
    viewMvc($site, 'explicit');
    viewMvc($site, 'customonly');
    writeMvc($site . '/views/customonly/tmpl/custom.php', '<?php');
    viewMvc($site, 'legacyonly', 'html', false);
    viewMvc($site, 'rawlegacy', 'raw');
    viewMvc($extension, 'extensionview');
    writeMvc($admin . '/models/legacytest.php', '<?php class sportsmanagementModelLegacytest {}');
    writeMvc($admin . '/controllers/legacytask.php', '<?php class sportsmanagementControllerLegacytask {}');

    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });
    try {
        $native = $factory->createView('Nativefirst', 'Site', 'html', ['custom' => 1]);
        expectMvc($native->config === ['custom' => 1] && !SiteBootstrap::$views && count(MVCFactory::$requests) === 1,
            'Native view was not returned immediately.');

        foreach ([
            ['fresh', 'Site', 'HTML', [], $site . '/tmpl/fresh'],
            ['adminfresh', 'Administrator', 'html', [], $admin . '/tmpl/adminfresh'],
            ['explicit', 'Site', 'html', ['template_path' => $temp . '/user-override'], $temp . '/user-override'],
            ['customonly', 'Site', 'html', ['layout' => 'custom'], $site . '/views/customonly/tmpl'],
            ['legacyonly', 'Site', 'html', [], $site . '/views/legacyonly/tmpl'],
            ['rawlegacy', 'Site', 'raw', [], $site . '/views/rawlegacy/tmpl'],
            ['extensionview', 'Administrator', 'html', [], $extension . '/views/extensionview/tmpl'],
        ] as [$name, $prefix, $format, $config, $expected]) {
            $result = $factory->createView($name, $prefix, $format, $config);
            expectMvc($result !== null && ($result->config['template_path'] ?? null) === $expected,
                'Wrong template path for ' . $prefix . '/' . $name);
        }
        expectMvc(Factory::$requests > 0 && !class_exists('sportsmanagementHelper', false),
            'Native extension registry unexpectedly loaded the global helper.');

        expectMvc($factory->createModel('legacytest', 'admin') instanceof \sportsmanagementModelLegacytest,
            'Legacy model fallback was removed.');
        expectMvc($factory->createController('legacytask', 'admin', [], $app, $input) instanceof \sportsmanagementControllerLegacytask,
            'Legacy controller fallback was removed.');
        expectMvc(in_array('legacytest', AdminBootstrap::$views, true) && in_array('legacytask', AdminBootstrap::$views, true),
            'Actual compatibility files still require their bootstrap.');

        $before = count(MVCFactory::$requests);
        foreach ([['bad'], new \stdClass(), '../invalid', 'bad/name', str_repeat('x', 129)] as $invalid) {
            expectMvc($factory->createModel($invalid, 'Site') === null, 'Invalid model reached Joomla.');
            expectMvc($factory->createView($invalid, 'Site', 'html') === null, 'Invalid view reached Joomla.');
            expectMvc($factory->createController($invalid, 'Site', [], $app, $input) === null, 'Invalid controller reached Joomla.');
        }
        expectMvc($factory->createView('fresh', 'Site', ['html']) === null
            && $factory->createView('fresh', 'Site', '../raw') === null
            && $factory->createModel('legacytest', ['Administrator']) === null
            && $factory->createController('legacytask', '../admin', [], $app, $input) === null
            && count(MVCFactory::$requests) === $before, 'Invalid MVC prefix or format reached the native factory.');

        $adminBoots = AdminBootstrap::$views;
        $siteBoots = SiteBootstrap::$views;
        expectMvc($factory->createView('missingview', 'Site', 'html') === null
            && $factory->createView('missingview', 'Administrator', 'html') === null
            && $factory->createModel('missingmodel', 'Administrator') === null
            && $factory->createController('missingcontroller', 'Site', [], $app, $input) === null
            && $factory->createController('missingcontroller', 'Administrator', [], $app, $input) === null
            && AdminBootstrap::$views === $adminBoots && SiteBootstrap::$views === $siteBoots,
            'Missing or unregistered classes must not initialise the legacy bootstrap.');
    } finally {
        restore_error_handler();
    }

    echo "Joomla 5/6 MVC native-first paths, explicit overrides and validated fallback dispatch passed.\n";
}
