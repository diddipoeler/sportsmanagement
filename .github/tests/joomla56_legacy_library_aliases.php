<?php
/**
 * Verify namespaced compatibility libraries without a running Joomla application.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller {
    abstract class SportsManagementAdminController {}
    class SportsManagementFormController {}
}
namespace Diddipoeler\Component\SportsManagement\Administrator\Table {
    abstract class SportsManagementTable {}
}
namespace Joomla\CMS\MVC\Controller {
    class AdminController {}
}
namespace Joomla\Utilities {
    class ArrayHelper {
        public static function toInteger($array, $default = null) {
            return array_map('intval', $array);
        }
    }
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    $client = $argv[1] ?? '';
    $base = 'Diddipoeler\\Component\\SportsManagement\\';
    if ($client === 'admin') {
        $base .= 'Administrator\\Legacy\\';
        require_once $root . '/admin/src/Legacy/LegacyAdministratorLibraryAliases.php';
        $loader = \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases::class;
        $loader::registerControllers();
        $loader::registerTable();
        $loader::registerControllers();
        $loader::registerTable();
        $entries = [
            'controller.php' => [
                'JSMControllerAdmin' => 'AdministratorControllerCompatibility',
                'JSMControllerForm' => 'FormControllerCompatibility',
            ],
            'table.php' => ['JSMTable' => 'TableCompatibility'],
        ];
    } elseif ($client === 'site') {
        $base .= 'Site\\Legacy\\';
        require_once $root . '/site/src/Legacy/LegacySiteLibraryAliases.php';
        $loader = \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteLibraryAliases::class;
        $loader::registerControllers();
        $loader::registerControllers();
        $loader::registerArrayHelper();
        $loader::registerArrayHelper();
        if (class_exists('JArrayHelper', false) || !class_exists('JArrayHelper')) {
            throw new \RuntimeException('Array helper alias was not loaded on demand.');
        }
        $entries = [
            'controller.php' => ['JSMControllerAdmin' => 'SiteControllerCompatibility'],
            'arrayhelper.php' => ['JArrayHelper' => 'ArrayHelperCompatibility'],
        ];
    } else {
        throw new \RuntimeException('Expected admin or site.');
    }

    foreach ($entries as $file => $aliases) {
        $entry = "$root/$client/libraries/sportsmanagement/$file";
        if ($file === 'arrayhelper.php') {
            require $entry;
            require $entry;
        } elseif (is_file($entry)) {
            throw new \RuntimeException('Retired compatibility entry still exists: ' . $entry);
        }
        foreach ($aliases as $legacy => $target) {
            if ((new \ReflectionClass($legacy))->getName() !== $base . $target) {
                throw new \RuntimeException('Incorrect historical alias: ' . $legacy);
            }
        }
    }
    if ($client === 'site') {
        $values = ['1', '8'];
        \JArrayHelper::toInteger($values);
        if ($values !== [1, 8]) {
            throw new \RuntimeException('Legacy by-reference array conversion changed.');
        }
    }
    echo "$client compatibility library aliases verified.\n";
}
