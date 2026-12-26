<?php
/**
 * Register historical administrator library aliases from native source files.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyAdministratorLibraryAliases
{
    /** Register the historical model names without loading old library entry points. */
    public static function registerModels(): void
    {
        self::registerAlias('JSMModelAdmin', JSMModelAdmin::class, 'JSMModelAdmin.php');
        self::registerAlias('JSMModelList', JSMModelList::class, 'JSMModelList.php');
        self::registerAlias('JSMModelLegacy', JSMModelLegacy::class, 'JSMModelLegacy.php');
    }

    /** Register the historical table name from the native table compatibility class. */
    public static function registerTable(): void
    {
        self::registerAlias('JSMTable', TableCompatibility::class, 'TableCompatibility.php');
    }

    /** Register historical administrator controller names from native classes. */
    public static function registerControllers(): void
    {
        self::registerAlias('JSMControllerAdmin', AdministratorControllerCompatibility::class, 'AdministratorControllerCompatibility.php');
        self::registerAlias('JSMControllerForm', FormControllerCompatibility::class, 'FormControllerCompatibility.php');
    }

    /** Register the administrator view base from its native compatibility class. */
    public static function registerView(): void
    {
        self::registerAlias('sportsmanagementView', sportsmanagementView::class, 'sportsmanagementView.php');
    }

    /** Register the historical Select2 form behaviour from the native helper. */
    public static function registerFormBehavior(): void
    {
        self::registerAlias('JHtmlFormbehavior2', \Diddipoeler\Component\SportsManagement\Administrator\Helper\Select2FormBehaviorHelper::class, '../Helper/Select2FormBehaviorHelper.php');
    }

    /** Resolve a fixed native class and register its global alias once. */
    private static function registerAlias(string $legacy, string $native, string $filename): void
    {
        if (class_exists($legacy, false)) {
            return;
        }

        if (!class_exists($native, false)) {
            require_once __DIR__ . '/' . $filename;
        }

        class_alias($native, $legacy);
    }
}
