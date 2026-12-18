<?php
/**
 * Shared loader for historical administrator list model aliases.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyModelAliases
{
    /**
     * Load the native list base and model for a historical direct include.
     * @param string $target Native model class basename.
     * @param string $legacy Historical model class name.
     * @return void
     */
    public static function loadListBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, 'SportsManagementListModel');
    }

    /**
     * Load the native edit model and its administrator base class.
     * @param string $target Native model class basename.
     * @param string $legacy Historical model class name.
     * @return void
     */
    public static function loadAdminBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, 'SportsManagementAdminModel');
    }

    /**
     * Resolve a standalone native model without a component-specific base.
     * @param string $target Native model class basename.
     * @param string $legacy Historical model class name.
     * @return void
     */
    public static function loadNativeBridge(string $target, string $legacy): void
    {
        self::loadBridge($target, $legacy, '');
    }

    /**
     * Resolve reviewed models with extra services, traits or table dependencies.
     * The dependency list is fixed rather than derived from request data.
     * @param string $target Native target class basename.
     * @param string $legacy Historical model class name.
     * @return void
     */
    public static function loadSpecialBridge(string $target, string $legacy): void
    {
        $targets = [
            'MatchLegacyModel' => [
                'sportsmanagementModelMatch',
                ['Model/MatchLegacyModel.php'],
            ],
            'JlxmlexportsModel' => [
                'sportsmanagementModelJLXMLExports',
                [
                    'Model/XmlExportModelTrait.php',
                    'Model/JlxmlexportsModel.php',
                ],
            ],
            'JlxmlimportModel' => [
                'sportsmanagementModelJLXMLImport',
                [
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Model/JlxmlimportModel.php',
                ],
            ],
            'JoomleagueimportModel' => [
                'sportsmanagementModeljoomleagueimport',
                [
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Model/JoomleagueimportModel.php',
                ],
            ],
            'JoomLeagueConversionEngine' => [
                'sportsmanagementModeljoomleagueimports',
                [
                    'Service/JoomLeagueConversionEngine.php',
                ],
            ],
            'JsmgcalendarModel' => [
                'sportsmanagementModeljsmGCalendar',
                [
                    'Helper/ActionLogHelper.php',
                    'Helper/SportsManagementDatabaseResolver.php',
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Table/SportsManagementTable.php',
                    'Table/JsmgcalendarTable.php',
                    'Model/SportsManagementAdminModel.php',
                    'Model/JsmgcalendarModel.php',
                ],
            ],
            'PredictionprojectModel' => [
                'sportsmanagementModelpredictionproject',
                [
                    'Helper/ActionLogHelper.php',
                    'Helper/SportsManagementDatabaseResolver.php',
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Table/SportsManagementTable.php',
                    'Table/PredictionprojectTable.php',
                    'Model/SportsManagementAdminModel.php',
                    'Model/PredictionprojectModel.php',
                ],
            ],
            'PredictionroundModel' => [
                'sportsmanagementModelPredictionRound',
                [
                    'Helper/ActionLogHelper.php',
                    'Helper/SportsManagementDatabaseResolver.php',
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Table/SportsManagementTable.php',
                    'Table/PredictionroundTable.php',
                    'Model/SportsManagementAdminModel.php',
                    'Model/PredictionroundModel.php',
                ],
            ],
            'PredictiontemplateModel' => [
                'sportsmanagementModelPredictionTemplate',
                [
                    'Helper/ActionLogHelper.php',
                    'Helper/SportsManagementDatabaseResolver.php',
                    'Service/SportsManagementAdministratorApplicationResolver.php',
                    'Table/SportsManagementTable.php',
                    'Table/PredictiontemplateTable.php',
                    'Model/SportsManagementAdminModel.php',
                    'Model/PredictiontemplateModel.php',
                ],
            ],
            'ProjectteamsModel' => [
                'sportsmanagementModelProjectteams',
                [
                    'Model/SportsManagementListModel.php',
                    'Service/ProjectRelationService.php',
                    'Model/ProjectteamsModel.php',
                ],
            ],
        ];
        if (!isset($targets[$target]) || strcasecmp($targets[$target][0], $legacy) !== 0) {
            throw new \InvalidArgumentException('Invalid special administrator model bridge.');
        }

        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\';
        $files = $targets[$target][1];
        $native = $namespace . str_replace('/', '\\', substr(end($files), 0, -4));

        if (!class_exists($native) || $target === 'ProjectteamsModel') {
            foreach ($files as $dependency) {
                $class = $namespace . str_replace('/', '\\', substr($dependency, 0, -4));
                if (class_exists($class, false) || trait_exists($class, false)) {
                    continue;
                }
                $file = dirname(__DIR__) . '/' . $dependency;
                if (!is_file($file)) {
                    throw new \RuntimeException('SportsManagement administrator model dependency is missing: ' . basename($file), 500);
                }
                require_once $file;
            }
        }

        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native model could not be loaded: ' . $target, 500);
        }
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }

    /**
     * Resolve a fixed native model dependency chain and register its alias.
     * @param string $target Native model class basename.
     * @param string $legacy Historical model class name.
     * @param string $base Native base model class basename.
     * @return void
     */
    private static function loadBridge(string $target, string $legacy, string $base): void
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]*Model$/D', $target)
            || !preg_match('/^sportsmanagementModel[A-Za-z0-9]+$/iD', $legacy)) {
            throw new \InvalidArgumentException('Invalid administrator model bridge name.');
        }

        $namespace = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\Model\\';
        foreach (array_filter([$base, $target]) as $dependency) {
            if (class_exists($namespace . $dependency, false)) {
                continue;
            }

            $file = dirname(__DIR__) . '/Model/' . $dependency . '.php';
            if (!is_file($file)) {
                throw new \RuntimeException('SportsManagement administrator model dependency is missing: ' . basename($file), 500);
            }
            require_once $file;
        }

        $native = $namespace . $target;
        if (!class_exists($native)) {
            throw new \RuntimeException('SportsManagement native model could not be loaded: ' . $target, 500);
        }
        if (!class_exists($legacy, false)) {
            class_alias($native, $legacy);
        }
    }
}
