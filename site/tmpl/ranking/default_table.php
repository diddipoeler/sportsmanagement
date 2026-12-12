<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/** Generic native ranking table renderer. */
defined('_JEXEC') or die('Restricted access');

use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\TeamLogoHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\TeamPresentationHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$rankingContext = $rankingContext ?? null;
$rankingGroups = $rankingContext['activeRanking'] ?? $this->activeRanking;
$tableIdBase = ($rankingContext['activeTableId'] ?? $this->activeTableId) !== '' ? ($rankingContext['activeTableId'] ?? $this->activeTableId) : 'ranking';
$allowSorting = !empty(($rankingContext['config'] ?? $this->config)['column_sorting']);
$showLastRank = !empty(($rankingContext['config'] ?? $this->config)['last_ranking']);
$showLogo = (string) (($rankingContext['config'] ?? $this->config)['show_logo_small_table'] ?? 'no_logo') !== 'no_logo';
$logoSetting = (string) (($rankingContext['config'] ?? $this->config)['show_logo_small_table'] ?? 'no_logo');
$logoHeight = max(1, (int) (($rankingContext['config'] ?? $this->config)['team_picture_width'] ?? 20));
$modalMode = (int) ($this->overallconfig['use_jquery_modal'] ?? 0);
$tableClass = trim((string) (($rankingContext['config'] ?? $this->config)['table_class'] ?? 'table')) . ' ranking-exportable';

$sortLink = function (string $key) use ($rankingContext): string {
    $uri = clone $this->uri;
    $nextDirection = ($rankingContext['sortOrder'] ?? $this->sortOrder) === $key && ($rankingContext['sortDirection'] ?? $this->sortDirection) === 'ASC' ? 'DESC' : 'ASC';
    $uri->setVar('order', $key);
    $uri->setVar('dir', $nextDirection);

    return $uri->toString();
};
$heading = function (string $label, string $sortKey) use ($allowSorting, $sortLink): string {
    $label = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    if (!$allowSorting || $sortKey === '') {
        return $label;
    }

    return HTMLHelper::link($sortLink($sortKey), $label);
};
$teamIcon = function (object $team, string $target) use ($logoSetting, $logoHeight, $modalMode): string {
    $flag = static fn (): string => CountryPresentationHelper::flag((string) ($team->club_country ?? $team->country ?? ''));
    $logo = function (string $property) use ($team, $target, $logoHeight, $modalMode): string {
        return TeamLogoHelper::renderVariant(
            $team,
            $property,
            $target,
            $logoHeight,
            $this->modalwidth,
            $this->modalheight,
            $modalMode
        );
    };

    return match ($logoSetting) {
        'country_flag' => $flag(),
        'logo_small_country_flag' => $logo('logo_small') . ' ' . $flag(),
        'country_flag_logo_small' => $flag() . ' ' . $logo('logo_small'),
        'logo_big_country_flag' => $logo('logo_big') . ' ' . $flag(),
        'country_flag_logo_big' => $flag() . ' ' . $logo('logo_big'),
        'projectteam_picture' => $logo('projectteam_picture'),
        'team_picture' => $logo('team_picture'),
        'logo_middle' => $logo('logo_middle'),
        'logo_big' => $logo('logo_big'),
        default => $logo('logo_small'),
    };
};
?>
<?php foreach ($rankingGroups as $divisionId => $ranking) : ?>
    <?php
    $divisionId = (int) $divisionId;
    $ranking = (array) $ranking;
    if ($ranking === []) {
        continue;
    }
    if ($divisionId > 0 && !isset(($rankingContext['divisions'] ?? $this->divisions)[$divisionId])) {
        continue;
    }
    $division = $divisionId > 0 ? ($rankingContext['divisions'] ?? $this->divisions)[$divisionId] : null;
    $colors = ($rankingContext['colorsByDivision'] ?? ($rankingContext['colors'] ?? $this->colors)ByDivision)[$divisionId] ?? ($rankingContext['colors'] ?? $this->colors);
    $tableId = $tableIdBase . ($divisionId > 0 ? '-' . $divisionId : '-all');
    ?>

    <?php if ($division) : ?>
        <h3 class="h5 mt-3 mb-2"><?php echo $this->escape((string) ($division->name ?? '')); ?></h3>
    <?php endif; ?>

    <div class="table-responsive mb-3">
        <table class="<?php echo $this->escape($tableClass); ?>" id="<?php echo $this->escape($tableId); ?>">
            <?php require __DIR__ . '/default_rankingheading.php'; ?>
            <?php require __DIR__ . '/default_rankingrows.php'; ?>
        </table>
    </div>
<?php endforeach; ?>
