<?php
/**
 * Regression test for native administrator model inheritance and the prediction alias.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Model {
    /** Minimal parent fixture; the actual SportsManagement base is loaded below. */
    class ListModel {}
}

namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Model\PredictiongamesModel;
    use Diddipoeler\Component\SportsManagement\Administrator\Model\SportsManagementListModel;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\';
        if (str_starts_with($class, $prefix)) {
            $path = $root . '/admin/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) {
                require_once $path;
            }
        }
    });
    require_once $root . '/admin/src/Legacy/LegacyAdministratorMvcAliases.php';
    \Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorMvcAliases::register();
    if (!class_exists('sportsmanagementModelPredictionGames')) {
        throw new RuntimeException('Prediction game lazy alias is missing.');
    }

    $accessor = new ReflectionMethod(PredictiongamesModel::class, 'getSportsManagementDatabase');
    if ($accessor->isStatic() || !$accessor->isPublic()
        || $accessor->getDeclaringClass()->getName() !== SportsManagementListModel::class) {
        throw new RuntimeException('PredictiongamesModel must inherit the public instance database accessor.');
    }

    if (!is_a('sportsmanagementModelPredictionGames', PredictiongamesModel::class, true)
        || PredictiongamesModel::getAdmins(0) !== false) {
        throw new RuntimeException('Prediction game legacy compatibility regressed.');
    }

    // Reject static declarations that would conflict with the shared native base.
    $base = new ReflectionClass(SportsManagementListModel::class);
    $instanceMethods = [];
    foreach ($base->getMethods(ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_PROTECTED) as $method) {
        if (!$method->isStatic()) {
            $instanceMethods[] = strtolower($method->getName());
        }
    }

    foreach (glob($root . '/admin/src/Model/*.php') as $file) {
        $source = file_get_contents($file);
        if (!preg_match('/\bclass\s+\w+\s+extends\s+SportsManagementListModel\b/i', $source)) {
            continue;
        }
        preg_match_all('/\bstatic\s+function\s+(\w+)\s*\(/i', $source, $matches);
        foreach ($matches[1] as $name) {
            if (in_array(strtolower($name), $instanceMethods, true)) {
                throw new RuntimeException(basename($file) . ': incompatible static method ' . $name);
            }
        }
    }

    echo "Prediction game model inheritance and legacy alias: OK\n";
}
