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
namespace Joomla\CMS\MVC\Controller {
    class AdminController {}
    class FormController {}
}
namespace Joomla\CMS\MVC\View {
    class HtmlView {}
}
namespace Joomla\CMS\Table {
    class Table {}
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorLibraryAliases;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\MatchLegacyModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Table\SmextxmleditorCompatibilityTable;

    define('_JEXEC', 1);
    if (in_array('--site', $argv, true)) {
        $site = dirname(__DIR__, 2) . '/site';
        $oldFiles = [$site . '/libraries/sportsmanagement/model.php', $site . '/libraries/sportsmanagement/controller.php'];
        $oldFiles[] = $site . '/libraries/sportsmanagement/view.php';
        foreach ($oldFiles as $oldFile) {
            if (is_file($oldFile)) {
                throw new \RuntimeException('Retired site library still exists: ' . $oldFile);
            }
        }
        if (in_array('--native-first', $argv, true)) {
            foreach (['JSMJoomlaServices', 'JSMModelSite', 'JSMModelListSite', 'JSMModelLegacySite', 'SiteControllerCompatibility'] as $name) {
                require_once $site . '/src/Legacy/' . $name . '.php';
            }
        }
        require_once $site . '/src/Legacy/LegacySiteLibraryAliases.php';
        $loader = \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteLibraryAliases::class;
        $loader::registerModels();
        $loader::registerControllers();
        $loader::registerModels();
        $loader::registerControllers();
        if (array_intersect($oldFiles, get_included_files())) {
            throw new \RuntimeException('Native site aliases loaded historical library paths.');
        }
        foreach ([
            'JSMJoomlaServices' => 'JSMJoomlaServices',
            'JSMModelSite' => 'JSMModelSite',
            'JSMModelListSite' => 'JSMModelListSite',
            'JSMModelLegacySite' => 'JSMModelLegacySite',
            'JSMControllerAdmin' => 'SiteControllerCompatibility',
        ] as $legacy => $native) {
            if ((new \ReflectionClass($legacy))->getName() !== 'Diddipoeler\\Component\\SportsManagement\\Site\\Legacy\\' . $native) {
                throw new \RuntimeException('Incorrect historical site alias: ' . $legacy);
            }
        }
        echo "Site library alias loading order passed.\n";
        exit(0);
    }
    $admin = dirname(__DIR__, 2) . '/admin';
    $oldFiles = [$admin . '/libraries/sportsmanagement/model.php', $admin . '/libraries/sportsmanagement/table.php',
        $admin . '/libraries/sportsmanagement/controller.php', $admin . '/libraries/sportsmanagement/view.php',
        $admin . '/libraries/sportsmanagement/formbehavior2.php'];
    foreach ($oldFiles as $oldFile) {
        if (is_file($oldFile)) {
            throw new \RuntimeException('Retired administrator library still exists: ' . $oldFile);
        }
    }
    require_once $admin . '/src/Legacy/LegacyAdministratorLibraryAliases.php';

    if (in_array('--native-first', $argv, true)) {
        require_once $admin . '/src/Model/MatchLegacyModel.php';
        require_once $admin . '/src/Table/SmextxmleditorCompatibilityTable.php';
    }
    LegacyAdministratorLibraryAliases::registerModels();
    LegacyAdministratorLibraryAliases::registerTable();
    LegacyAdministratorLibraryAliases::registerControllers();
    LegacyAdministratorLibraryAliases::registerView();
    LegacyAdministratorLibraryAliases::registerFormBehavior();
    require_once $admin . '/src/Model/MatchLegacyModel.php';
    require_once $admin . '/src/Table/SmextxmleditorCompatibilityTable.php';
    LegacyAdministratorLibraryAliases::registerModels();
    LegacyAdministratorLibraryAliases::registerTable();
    LegacyAdministratorLibraryAliases::registerControllers();
    LegacyAdministratorLibraryAliases::registerView();
    LegacyAdministratorLibraryAliases::registerFormBehavior();
    if (array_intersect($oldFiles, get_included_files())) {
        throw new \RuntimeException('Native administrator aliases loaded historical library paths.');
    }

    $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Legacy\\';
    foreach ([
        'JSMModelAdmin' => 'JSMModelAdmin',
        'JSMModelList' => 'JSMModelList',
        'JSMModelLegacy' => 'JSMModelLegacy',
        'JSMTable' => 'TableCompatibility',
        'JSMControllerAdmin' => 'AdministratorControllerCompatibility',
        'JSMControllerForm' => 'FormControllerCompatibility',
        'sportsmanagementView' => 'sportsmanagementView',
    ] as $legacy => $native) {
        if (!class_exists($legacy, false)
            || (new \ReflectionClass($legacy))->getName() !== $namespace . $native) {
            throw new \RuntimeException('Incorrect historical alias: ' . $legacy);
        }
    }

    if ((new \ReflectionClass('JHtmlFormbehavior2'))->getName() !== \Diddipoeler\Component\SportsManagement\Administrator\Helper\Select2FormBehaviorHelper::class) {
        throw new \RuntimeException('Incorrect historical Select2 helper alias.');
    }

    if (!is_subclass_of(MatchLegacyModel::class, 'JSMModelAdmin')
        || !is_subclass_of(SmextxmleditorCompatibilityTable::class, 'JSMTable')) {
        throw new \RuntimeException('Compatibility adapter inheritance changed.');
    }
    echo "Administrator library alias loading order passed.\n";
}
