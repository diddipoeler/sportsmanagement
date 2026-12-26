<?php
/**
 * Register historical site library aliases from native source files.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

final class LegacySiteLibraryAliases
{
    private static bool $arrayHelperRegistered = false;

    /** Register a lazy fallback for historical callers of the removed Joomla array helper name. */
    public static function registerArrayHelper(): void
    {
        if (self::$arrayHelperRegistered) {
            return;
        }

        self::$arrayHelperRegistered = true;
        spl_autoload_register(static function (string $class): void {
            if (strcasecmp($class, 'JArrayHelper') === 0) {
                self::registerAlias('JArrayHelper', ArrayHelperCompatibility::class, 'ArrayHelperCompatibility.php');
            }
        });
    }

    /** Register historical site model and service trait names in dependency order. */
    public static function registerModels(): void
    {
        if (!trait_exists('JSMJoomlaServices', false)) {
            if (!trait_exists(JSMJoomlaServices::class, false)) {
                require_once __DIR__ . '/JSMJoomlaServices.php';
            }
            class_alias(JSMJoomlaServices::class, 'JSMJoomlaServices');
        }
        self::registerAlias('JSMModelSite', JSMModelSite::class, 'JSMModelSite.php');
        self::registerAlias('JSMModelListSite', JSMModelListSite::class, 'JSMModelListSite.php');
        self::registerAlias('JSMModelLegacySite', JSMModelLegacySite::class, 'JSMModelLegacySite.php');
        self::registerArrayHelper();
    }

    /** Register the historical site controller from its native compatibility class. */
    public static function registerControllers(): void
    {
        self::registerAlias('JSMControllerAdmin', SiteControllerCompatibility::class, 'SiteControllerCompatibility.php');
    }

    /** Register the historical site view only when a legacy view requests it. */
    public static function registerView(): void
    {
        self::registerAlias('sportsmanagementView', sportsmanagementView::class, 'sportsmanagementView.php');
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
