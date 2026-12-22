<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\MatchEventPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\MatchResultHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\MatchTimeHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\ModalImageHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Service\MatchPresentationReader;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * Temporary global-call surface for the historical team-plan layouts.
 *
 * Every implementation delegates to Joomla 5/6-safe helpers or database APIs;
 * no historical site/helpers/html.php code is loaded.
 */
final class TeamplanPresentationFacade
{
    public static ?object $project = null;
    public static array $teams = [];
    public static int $databaseSelector = 0;
    public static int $seasonId = 0;

    /**
     * Delegate match events and substitutions to the native presentation helper when a match object is available.
     * @param mixed $matchInfo Match record.
     * @param mixed $projectevents Project event definitions.
     * @param mixed $matchevents Recorded match events.
     * @param mixed $substitutions Match substitutions.
     * @param mixed $config Display settings.
     * @param mixed $project Retained compatibility argument, unused.
     * @return string Event markup.
     */
    public static function showEventsContainerInResults(
        $matchInfo = [],
        $projectevents = [],
        $matchevents = [],
        $substitutions = null,
        $config = [],
        $project = []
    ): string {
        if (!is_object($matchInfo)) {
            return '';
        }

        return MatchEventPresentationHelper::render(
            $matchInfo,
            (array) $projectevents,
            (array) $matchevents,
            (array) $substitutions,
            (array) $config
        );
    }

    /**
     * Delegate the historical modal-image call to the native renderer, normalising the thumbnail height to at least one pixel.
     * @param mixed $target Modal target identifier.
     * @param mixed $picture Image path.
     * @param mixed $text Image label.
     * @param mixed $pictureheight Thumbnail height.
     * @param mixed $url Optional image link.
     * @param mixed $width Modal width.
     * @param mixed $height Modal height.
     * @param mixed $useJqueryModal Modal mode.
     * @param mixed $schemaorg Structured-data attribute.
     * @param mixed $schemaorgvalue Structured-data value.
     * @return string Modal image markup.
     */
    public static function getBootstrapModalImage(
        $target = '',
        $picture = '',
        $text = '',
        $pictureheight = '20',
        $url = '',
        $width = '100',
        $height = '200',
        $useJqueryModal = 0,
        $schemaorg = 'itemprop',
        $schemaorgvalue = 'logo'
    ): string {
        return ModalImageHelper::render(
            (string) $target,
            (string) $picture,
            (string) $text,
            max(1, (int) $pictureheight),
            (string) $url,
            (string) $width,
            (string) $height,
            (int) $useJqueryModal,
            (string) $schemaorg,
            (string) $schemaorgvalue
        );
    }

    /**
     * Delegate formatting of the match time to the native time helper with the template, overall and project settings.
     * @param mixed $game Match data.
     * @param mixed $config Template options.
     * @param mixed $overallconfig Overall options.
     * @param mixed $project Project context.
     * @return string Formatted match time.
     */
    public static function showMatchTime(&$game, &$config, &$overallconfig, &$project): string
    {
        return MatchTimeHelper::format(
            is_object($game) ? $game : (object) [],
            (array) $config,
            (array) $overallconfig,
            is_object($project) ? $project : null
        );
    }

    /**
     * Render the native outcome icon for a selected project team when a match record is available.
     * @param mixed $game Match data.
     * @param mixed $projectteamId Project-team identifier.
     * @param mixed $attributes Retained compatibility argument, unused.
     * @return string Outcome icon markup.
     */
    public static function getThumbUpDownImg($game, $projectteamId, $attributes = null): string
    {
        if (!is_object($game)) {
            return '';
        }

        return MatchResultHelper::renderOutcomeIcon($game, (int) $projectteamId);
    }

    /**
     * Render the home and away division labels with optional ranking links. Applies reversed home/away display and updates the supplied team objects when an explicit division is resolved.
     * @param mixed $hometeam Home team.
     * @param mixed $guestteam Away team.
     * @param mixed $config Division presentation options.
     * @param mixed $divisionId Optional division ID or slug.
     * @return string Division markup or nonbreaking space.
     */
    public static function showDivisonRemark(&$hometeam, &$guestteam, &$config, $divisionId = 0): string
    {
        if (!is_object($hometeam) || !is_object($guestteam)) {
            return '&nbsp;';
        }

        $home = $hometeam;
        $away = $guestteam;
        if (!empty($config['switch_home_guest'])) {
            [$home, $away] = [$away, $home];
        }

        $explicitDivisionId = MatchPresentationReader::id($divisionId, true);
        if ($explicitDivisionId > 0) {
            $projectId = MatchPresentationReader::id(self::$project->id ?? self::$project->slug ?? null, true);
            $division = self::reader()->division($projectId, $explicitDivisionId);
            if (!$division) {
                return '&nbsp;';
            }
            foreach ([$home, $away] as $team) {
                $team->division_id = $explicitDivisionId;
                $team->division_slug = MatchPresentationReader::slug($explicitDivisionId, $division->alias ?? null);
                $team->division_name = (string) ($division->name ?? '');
                $team->division_shortname = (string) ($division->shortname ?? '');
            }
        } elseif (!in_array($divisionId, [0, '0', '0:', '', null], true)) {
            return '&nbsp;';
        }

        if ((int) ($home->division_id ?? 0) <= 0 || (int) ($away->division_id ?? 0) <= 0) {
            return '&nbsp;';
        }

        $property = 'division_' . (string) ($config['show_division_name'] ?? 'name');
        $spacer = (string) ($config['spacer'] ?? '/');
        $output = self::divisionLabel($home, $property, (array) $config);

        if ((int) $home->division_id !== (int) $away->division_id) {
            $output .= $spacer . self::divisionLabel($away, $property, (array) $config);
        }

        return $output !== '' ? $output : '&nbsp;';
    }

    /**
     * Resolve the match venue from the match, home team or club default. Echo the venue link, alternative-venue warning or dash according to the display settings.
     * @param mixed $game Match data.
     * @param mixed $config Venue presentation settings.
     * @return string Empty string; markup is emitted directly.
     */
    public static function showMatchPlayground(&$game, $config = []): string
    {
        if (!is_object($game) || (empty($config['show_playground']) && empty($config['show_playground_alert']))) {
            return '';
        }

        $projectId = MatchPresentationReader::id(
            $game->project_id ?? $game->project_slug ?? self::$project->id ?? self::$project->slug ?? null, true
        );
        $projectTeamId = MatchPresentationReader::id($game->projectteam1_id ?? null);
        $rawPlayground = $game->playground_id ?? 0;
        $playgroundId = MatchPresentationReader::id($rawPlayground);
        if (!$playgroundId && !in_array($rawPlayground, [0, '', null], true)
            && !(is_string($rawPlayground) && preg_match('/^0{1,64}$/D', $rawPlayground))) {
            echo '-';
            return '';
        }

        $reader = self::reader();
        $standardPlayground = (!$playgroundId || !empty($config['show_playground_alert']))
            ? $reader->standardPlayground($projectId, $projectTeamId) : 0;
        if ($playgroundId <= 0) {
            $playgroundId = $standardPlayground;
        }
        if ($playgroundId <= 0) {
            echo '-';
            return '';
        }

        if (empty($config['show_playground']) && !empty($config['show_playground_alert'])
            && $standardPlayground > 0 && $standardPlayground === $playgroundId) {
            echo '-';
            return '';
        }

        $playground = $reader->playground($playgroundId);
        if (!$playground) {
            echo '-';
            return '';
        }

        $isAlternative = $standardPlayground > 0 && $standardPlayground !== $playgroundId;
        $name = (($config['show_playground_name'] ?? 'name') === 'name')
            ? (string) ($playground->name ?? '')
            : (string) ($playground->short_name ?? $playground->name ?? '');
        $label = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        if ($isAlternative && (int) ($config['show_playground_alert'] ?? 0) === 1) {
            $label = '<strong class="text-danger">' . $label . '</strong>';
        } elseif ($isAlternative && (int) ($config['show_playground_alert'] ?? 0) === 2) {
            $label = '<strong class="text-danger">'
                . htmlspecialchars(Text::_('COM_SPORTSMANAGEMENT_PLAYGROUND_NEWS'), ENT_QUOTES, 'UTF-8')
                . ':</strong> ' . $label;
        }

        $slug = MatchPresentationReader::slug($playgroundId, $playground->alias ?? null);
        $preferredProject = $game->project_slug ?? self::$project->slug ?? null;
        $projectSlug = $projectId > 0 && MatchPresentationReader::id($preferredProject, true) === $projectId
            ? (string) $preferredProject : MatchPresentationReader::slug($projectId, null);
        $link = SiteRouteHelper::view('playground', [
            'cfg_which_database' => self::$databaseSelector,
            's' => self::$seasonId,
            'p' => $projectSlug,
            'pgid' => $slug,
        ]);
        $title = trim(
            (string) ($playground->name ?? '') . ' — '
            . (string) ($playground->address ?? '') . ' '
            . (string) ($playground->zipcode ?? '') . ' '
            . (string) ($playground->city ?? '')
        );

        echo HTMLHelper::link(
            $link,
            $label,
            ['title' => htmlspecialchars($title, ENT_QUOTES, 'UTF-8')]
        );

        return '';
    }

    /**
     * Escape a division label and optionally link it to the project ranking using the shared route context.
     * @param object $team Team with division metadata.
     * @param string $property Preferred label field.
     * @param array $config Division display options.
     * @return string Division label markup.
     */
    private static function divisionLabel(object $team, string $property, array $config): string
    {
        $label = (string) ($team->{$property} ?? $team->division_name ?? '');
        if ($label === '') {
            return '';
        }
        $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');

        if (empty($config['show_division_link'])) {
            return $label;
        }

        $project = self::$project;
        $link = SiteRouteHelper::view('ranking', [
            'cfg_which_database' => self::$databaseSelector,
            's' => self::$seasonId,
            'p' => (string) ($project->slug ?? ''),
            'type' => 0,
            'r' => (string) ($project->round_slug ?? ''),
            'from' => 0,
            'to' => 0,
            'division' => (string) ($team->division_slug ?? $team->division_id ?? ''),
        ]);

        return HTMLHelper::link($link, $label);
    }

    /**
     * Resolve the authorised connection using the explicit teamplan view mode.
     * @return MatchPresentationReader Shared native presentation reader.
     */
    private static function reader(): MatchPresentationReader
    {
        return MatchPresentationReader::forApplication(
            SportsManagementSiteApplicationResolver::resolve(), self::$databaseSelector
        );
    }
}
