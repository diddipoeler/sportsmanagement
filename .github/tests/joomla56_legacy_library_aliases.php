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
        $entries = [
            'controller.php' => [
                'JSMControllerAdmin' => 'AdministratorControllerCompatibility',
                'JSMControllerForm' => 'FormControllerCompatibility',
            ],
            'table.php' => ['JSMTable' => 'TableCompatibility'],
        ];
    } elseif ($client === 'site') {
        $base .= 'Site\\Legacy\\';
        $entries = [
            'controller.php' => ['JSMControllerAdmin' => 'SiteControllerCompatibility'],
            'arrayhelper.php' => ['JArrayHelper' => 'ArrayHelperCompatibility'],
        ];
    } else {
        throw new \RuntimeException('Expected admin or site.');
    }

    foreach ($entries as $file => $aliases) {
        $entry = "$root/$client/libraries/sportsmanagement/$file";
        require $entry;
        require $entry;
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
