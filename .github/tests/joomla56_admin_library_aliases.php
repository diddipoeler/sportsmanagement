<?php
/**
 * Exercise native administrator compatibility aliases without Joomla bootstrap.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Model {
    class AdminModel {}
    class ListModel {}
    class BaseDatabaseModel {}
}
namespace Joomla\CMS\Table {
    class Table {}
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\MatchLegacyModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Table\SmextxmleditorCompatibilityTable;

    define('_JEXEC', 1);
    $admin = dirname(__DIR__, 2) . '/admin';
    $oldFiles = [$admin . '/libraries/sportsmanagement/model.php', $admin . '/libraries/sportsmanagement/table.php'];
    $legacyFirst = in_array('--legacy-first', $argv, true);
    if ($legacyFirst) {
        foreach ($oldFiles as $oldFile) {
            require_once $oldFile;
        }
    }

    require_once $admin . '/src/Model/MatchLegacyModel.php';
    require_once $admin . '/src/Table/SmextxmleditorCompatibilityTable.php';

    if (!$legacyFirst && array_intersect($oldFiles, get_included_files())) {
        throw new \RuntimeException('Native adapters loaded historical library paths.');
    }

    require_once $admin . '/src/Legacy/LegacyAdministratorLibraryAliases.php';
    LegacyAdministratorLibraryAliases::registerModels();
    LegacyAdministratorLibraryAliases::registerTable();
    // Legacy callers may still load the wrappers after the native adapters.
    foreach ($oldFiles as $oldFile) {
        require_once $oldFile;
    }
    LegacyAdministratorLibraryAliases::registerModels();
    LegacyAdministratorLibraryAliases::registerTable();

    $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Legacy\\';
    foreach ([
        'JSMModelAdmin' => 'JSMModelAdmin',
        'JSMModelList' => 'JSMModelList',
        'JSMModelLegacy' => 'JSMModelLegacy',
        'JSMTable' => 'TableCompatibility',
    ] as $legacy => $native) {
        if (!class_exists($legacy, false)
            || (new \ReflectionClass($legacy))->getName() !== $namespace . $native) {
            throw new \RuntimeException('Incorrect historical alias: ' . $legacy);
        }
    }

    if (!is_subclass_of(MatchLegacyModel::class, 'JSMModelAdmin')
        || !is_subclass_of(SmextxmleditorCompatibilityTable::class, 'JSMTable')) {
        throw new \RuntimeException('Compatibility adapter inheritance changed.');
    }
    echo "Administrator library alias loading order passed.\n";
}
