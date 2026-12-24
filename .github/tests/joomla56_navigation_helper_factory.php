<?php
/**
 * Test navigation helper construction with Joomla factory options and legacy params.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\Registry {
    final class Registry
    {
        public function __construct(private array $values = []) {}
        public function get(string $key, mixed $default = null): mixed
        {
            return $this->values[$key] ?? $default;
        }
    }
}

namespace Joomla\CMS\Application {
    interface CMSApplicationInterface {}
}

namespace Joomla\Database {
    interface DatabaseInterface {}
}

namespace Diddipoeler\Component\SportsManagement\Site\Service {
    final class SportsManagementSiteApplicationResolver
    {
        public static function resolve(): never
        {
            throw new \RuntimeException('Factory construction resolved the application too early.');
        }
    }
}

namespace {
    use Diddipoeler\Module\SportsManagementNavigationMenu\Site\Helper\NativeNavigationMenuHelper;
    use Joomla\CMS\Application\CMSApplicationInterface;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Registry\Registry;

    define('_JEXEC', 1);
    $base = dirname(__DIR__, 2) . '/modules/mod_sportsmanagement_navigation_menu/src/Helper/';
    require $base . 'NavigationMenuHelper.php';
    require $base . 'NativeNavigationMenuHelper.php';

    $app = new class implements CMSApplicationInterface {
        public function getInput(): object
        {
            return new class {
                public function getCmd(string $name): string { return 'com_sportsmanagement'; }
                public function getInt(string $name, int $default = 0): int { return $default; }
            };
        }
    };
    $db = new class implements DatabaseInterface {};

    // Core HelperFactory constructs the selected class with an array, even
    // when it is empty. Neither form should resolve a global application.
    foreach ([[], ['probe' => true]] as $options) {
        $helper = new NativeNavigationMenuHelper($options);
        if ($helper->getData(new Registry(['cfg_which_database' => 2]), $app, $db) !== []) {
            throw new \RuntimeException('Malformed database selector must still fail closed.');
        }
    }
    // Historical Registry/app/database construction still initializes state.
    $legacy = new NativeNavigationMenuHelper(new Registry(['default_project_id' => 12]), $app, $db);
    if ($legacy->getDivisionId() !== 0 || $legacy->getTeamId() !== 0) {
        throw new \RuntimeException('Legacy navigation selection defaults changed.');
    }
    echo "Native navigation helper factory and legacy constructor contracts passed.\n";
}
