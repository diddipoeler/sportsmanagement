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
            'jformfieldacteventtype' => 'Field\\ActeventtypeField',
            'jformfieldactseason' => 'Field\\ActseasonField',
            'jformfieldagegrouplist' => 'Field\\AgegrouplistField',
            'jformfieldassociationslist' => 'Field\\AssociationslistField',
            'jformfieldcategorylistk2' => 'Field\\Categorylistk2Field',
            'jformfieldclubs' => 'Field\\ClubsField',
            'jformfieldcoefficientyears' => 'Field\\CoefficientyearsField',
            'jformfieldcountryassociation' => 'Field\\CountryassociationField',
            'jformfieldcountrylist' => 'Field\\CountrylistField',
            'jformfieldcustomcalendar' => 'Field\\CustomcalendarField',
            'jformfielddatetimechooser' => 'Field\\DatetimechooserField',
            'jformfieldeventtypelist' => 'Field\\EventtypelistField',
            'jformfieldextensionauthor' => 'Field\\ExtensionauthorField',
            'jformfieldextensionlink' => 'Field\\ExtensionlinkField',
            'jformfieldextensionmessage' => 'Field\\ExtensionmessageField',
            'jformfieldextensionsubtitle' => 'Field\\ExtensionsubtitleField',
            'jformfieldextensiontranslators' => 'Field\\ExtensiontranslatorsField',
            'jformfieldextensionversion' => 'Field\\ExtensionversionField',
            'jformfieldgeocomplete' => 'Field\\GeocompleteField',
            'jformfieldgoogleapikey' => 'Field\\GoogleapikeyField',
            'jformfieldgooglecolorchooser' => 'Field\\GooglecolorchooserField',
            'jformfieldgoogletimezones' => 'Field\\GoogletimezonesField',
            'jformfieldjlmenuitems' => 'Field\\JlmenuitemsField',
            'jformfieldjsmcolorsranking' => 'Field\\JsmcolorsrankingField',
            'jformfieldjsmlink' => 'Field\\JsmlinkField',
            'jformfieldjsmmenuitems' => 'Field\\JsmmenuitemsField',
            'jformfieldjsmmessage' => 'Field\\JsmmessageField',
            'jformfieldjsmsubtitle' => 'Field\\JsmsubtitleField',
            'jformfieldjsmtitle' => 'Field\\JsmtitleField',
            'jformfieldlanguagecharacter' => 'Field\\LanguagecharacterField',
            'jformfieldleaguelevel' => 'Field\\LeaguelevelField',
            'jformfieldmatchdaylist' => 'Field\\MatchdaylistField',
            'jformfieldnameformat' => 'Field\\NameformatField',
            'jformfieldpagetitleformat' => 'Field\\PagetitleformatField',
            'jformfieldpersonagegroup' => 'Field\\PersonagegroupField',
            'jformfieldpersonlist' => 'Field\\PersonlistField',
            'jformfieldplaygroundlist' => 'Field\\PlaygroundlistField',
            'jformfieldplaygrounds' => 'Field\\PlaygroundsField',
            'jformfieldpositionlist' => 'Field\\PositionlistField',
            'jformfieldpredictiongame' => 'Field\\PredictiongameField',
            'jformfieldpredictiongames' => 'Field\\PredictiongamesField',
            'jformfieldprojectdivisionlist' => 'Field\\ProjectdivisionField',
            'jformfieldprojectlist' => 'Field\\ProjectlistField',
            'jformfieldprojectpositionlist' => 'Field\\ProjectpositionlistField',
            'jformfieldprojectpositionreferee' => 'Field\\ProjectpositionrefereeField',
            'jformfieldprojectrounds' => 'Field\\ProjectroundsField',
            'jformfieldprojects' => 'Field\\ProjectsField',
            'jformfieldseasoncheckbox' => 'Field\\SeasoncheckboxField',
            'jformfieldseasonteamperson' => 'Field\\SeasonteampersonField',
            'jformfieldserialnumber' => 'Field\\SerialnumberField',
            'jformfieldsortorder' => 'Field\\SortorderField',
            'jformfieldsportsmanagement' => 'Field\\SportsmanagementField',
            'jformfieldsywonlinehelp' => 'Field\\SywonlinehelpField',
            'jformfieldteamlist' => 'Field\\TeamlistField',
            'jformfieldteams' => 'Field\\TeamsField',
            'jformfieldtextarea2' => 'Field\\Textarea2Field',
            'jformfielduserfields' => 'Field\\UserfieldsField',
            'jformfielduserlist' => 'Field\\UserlistField',
            'jformrulegreeting' => 'Rule\\GreetingRule',
            'jformfieldagegroups' => 'Field\\AgegroupsField',
            'jformfieldavatarfromcomponent' => 'Field\\AvatarfromcomponentField',
            'jformfieldclub' => 'Field\\ClubField',
            'jformfieldcolorpicker' => 'Field\\ColorpickerField',
            'jformfieldevent' => 'Field\\EventField',
            'jformfieldevents' => 'Field\\EventsField',
            'jformfieldjlsql' => 'Field\\DependsqlField',
            'jformfieldmultidependsql' => 'Field\\MultidependsqlField',
            'jformfieldmultilist' => 'Field\\MultilistField',
            'jformfieldpredictionmatchid' => 'Field\\PredictionmatchidField',
            'jformfieldpredictionproteamid' => 'Field\\PredictionproteamidField',
            'jformfieldpredictionroundid' => 'Field\\PredictionroundidField',
            'jformfieldproject' => 'Field\\ProjectField',
            'jformfieldrankingcolumns' => 'Field\\RankingcolumnsField',
            'jformfieldrounds' => 'Field\\RoundsField',
            'jformfieldteam' => 'Field\\TeamField',
            'jformfieldteamnameformat' => 'Field\\TeamnameformatField',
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
