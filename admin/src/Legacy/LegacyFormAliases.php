<?php
/**
 * Lazy compatibility aliases for native administrator form fields and rules.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

final class LegacyFormAliases
{
    private static bool $registered = false;

    /**
     * Resolve reviewed historical form class names through native PSR-4 classes.
     * @return void
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        $aliases = [
            'jformfieldcountry' => 'Field\\CountryField',
            'jformfieldsportstypelist' => 'Field\\SportstypelistField',
            'jformfieldparentdivision' => 'Field\\ParentdivisionField',
            'jformfieldextensionradiobutton' => 'Field\\ExtensionradiobuttonField',
            'jformfieldparentposition' => 'Field\\ParentpositionField',
            'jformfieldleaguelist' => 'Field\\LeaguelistField',
            'jformfieldseasonlist' => 'Field\\SeasonlistField',
            'jformfieldtemplatelist' => 'Field\\TemplatelistField',
            'jformfieldkunenacategorylist' => 'Field\\KunenaCategoryListField',
            'jformfieldextensionlist' => 'Field\\ExtensionlistField',
            'jformfieldgcalendar' => 'Field\\GcalendarField',
            'jformfieldcurrentround' => 'Field\\CurrentroundField',
            'jformfieldfavteam' => 'Field\\FavteamField',
            'jformfieldjlgcolor' => 'Field\\JlgcolorField',
            'jformfielddependsql' => 'Field\\DependsqlField',
            'jformfieldstatstypelist' => 'Field\\StatstypelistField',
            'jformfieldfederationslist' => 'Field\\FederationslistField',
            'jformfieldplaygroundlist2' => 'Field\\Playgroundlist2Field',
            'jformfieldclublist' => 'Field\\ClublistField',
            'jformfieldprojectteamlist' => 'Field\\ProjectteamlistField',
            'jformfieldfinaltablerank' => 'Field\\FinaltablerankField',
            'jformrulesuperiorzero' => 'Rule\\SuperiorzeroRule',
            'jformruletime' => 'Rule\\TimeRule',
        ];
        spl_autoload_register(static function (string $class) use ($aliases): void {
            $target = $aliases[strtolower($class)] ?? null;
            if ($target === null || class_exists($class, false)) {
                return;
            }
            $native = 'Diddipoeler\\Component\\SportsManagement\\Administrator\\' . $target;
            if (class_exists($native)) {
                class_alias($native, $class);
            }
        });
        self::$registered = true;
    }
}
