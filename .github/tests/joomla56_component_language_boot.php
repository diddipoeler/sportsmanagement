<?php
/**
 * Regression test for component boot before Joomla initialises its language.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Psr\Container { interface ContainerInterface {} }
namespace Joomla\CMS\Application { interface CMSApplicationInterface {} }
namespace Joomla\CMS\Component\Router {
    interface RouterInterface {}
    interface RouterServiceInterface {}
    trait RouterServiceTrait {
        /** Stand-in for Joomla's native router factory. */
        public function createRouter($application, $menu) {}
    }
}
namespace Joomla\CMS\Extension {
    interface BootableExtensionInterface {}
    class MVCComponent {}
}
namespace Joomla\CMS\HTML { trait HTMLRegistryAwareTrait {} }
namespace Joomla\CMS\Menu { class AbstractMenu {} }
namespace Joomla\CMS {
    class Factory {
        public static $application;
        /** Return the active fixture application. */
        public static function getApplication() { return self::$application; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    class ExtensionLanguageHelper {
        /** No extension-specific translations in this fixture. */
        public static function forView($view): array { return []; }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_SITE', '/fixture/site');
    define('JPATH_ADMINISTRATOR', '/fixture/admin');
    require dirname(__DIR__, 2) . '/admin/src/Extension/SportsManagementComponent.php';

    $app = new class implements \Joomla\CMS\Application\CMSApplicationInterface {
        public $language = null;
        public bool $administrator = false;
        /** Simulate the language lifecycle. */
        public function getLanguage() { return $this->language; }
        /** Identify the currently simulated client. */
        public function isClient($client): bool { return $client === 'administrator' && $this->administrator; }
        /** Return an empty valid administrator view. */
        public function getInput() {
            return new class {
                /** Supply an empty command. */
                public function getCmd($key, $default) { return $default; }
                /** Supply an empty raw view. */
                public function get($key, $default, $type) { return $default; }
            };
        }
    };
    \Joomla\CMS\Factory::$application = $app;
    $container = new class implements \Psr\Container\ContainerInterface {};
    $component = new \Diddipoeler\Component\SportsManagement\Administrator\Extension\SportsManagementComponent();
    $component->boot($container);
    $app->administrator = true;
    $component->boot($container);
    $app->language = new class {
        public array $calls = [];
        /** Preserve the selected locale. */
        public function getTag(): string { return 'de-DE'; }
        /** Record the language file and path. */
        public function load($name, $path, $tag, $reload): bool {
            $this->calls[] = [$name, $path, $tag, $reload];
            return true;
        }
    };
    foreach ([false, true] as $administrator) {
        $app->administrator = $administrator;
        $app->language->calls = [];
        $component->boot($container);
        $paths = $administrator ? [JPATH_SITE, JPATH_ADMINISTRATOR] : [JPATH_ADMINISTRATOR, JPATH_SITE];
        $expected = [
            ['com_sportsmanagement', $paths[0] . '/components/com_sportsmanagement', 'de-DE', true],
            ['com_sportsmanagement', $paths[0], 'de-DE', true],
            ['com_sportsmanagement', $paths[1] . '/components/com_sportsmanagement', 'de-DE', true],
            ['com_sportsmanagement', $paths[1], 'de-DE', true],
            ['com_sportsmanagement_countries', JPATH_ADMINISTRATOR, 'de-DE', true],
        ];
        if ($app->language->calls !== $expected) {
            throw new \RuntimeException('Unexpected language loading order or locale.');
        }
    }
    echo "Component language boot regression passed.\n";
}
