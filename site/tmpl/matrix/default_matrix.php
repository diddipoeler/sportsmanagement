<?php
/**
 * Native matrix table renderer for ordinary and division-based projects.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\MatrixPresentationHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\SiteRouteHelper;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Helper\PersonImageHelper;

if (!$this->project) {
    return;
}
$escapeMatrix = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$matrixConfig = $this->matrixConfig ?? $this->config;
$sections = [];
$showDivisions = $this->divisionid === 0 && count($this->divisions) > 1;
if ($showDivisions) {
    foreach ($this->divisions as $division) {
        if (!is_object($division)) {
            continue;
        }

        $divisionId = (int) ($division->id ?? 0);
        if ($divisionId <= 0) {
            continue;
        }

        $visible = array_filter(
            $this->teams,
            static fn ($team): bool => (is_object($team) || is_array($team))
                && (int) (((object) $team)->division_id ?? 0) === $divisionId
        );

        if ($visible !== []) {
            $sections[] = [
                'title' => is_string($division->name ?? null) ? $division->name : '',
                'division' => $division,
                'teams' => $visible,
            ];
        }
    }
}
if ($showDivisions && $sections !== []) {
    // Teams without a current published division must not silently disappear.
    $assigned = [];
    foreach ($sections as $section) {
        foreach ($section['teams'] as $team) {
            $assigned[(int) (((object) $team)->projectteamid ?? 0)] = true;
        }
    }
    $remaining = array_filter($this->teams, static fn ($team): bool =>
        (is_object($team) || is_array($team)) && !isset($assigned[(int) (((object) $team)->projectteamid ?? 0)]));
    if ($remaining !== []) {
        $sections[] = ['title' => '', 'teams' => $remaining];
    }
}
if (!$showDivisions || $sections === []) {
    $sections[] = [
        'title' => '',
        'teams' => $this->teams,
        'division' => $this->divisionid > 0 ? ($this->division ?? null) : null,
    ];
}

// Preserve division tables, but render cross-division fixtures separately.
$sectionByTeam = [];
foreach ($sections as $index => $section) {
    foreach (MatrixPresentationHelper::teams($section['teams']) as $id => $team) {
        $sectionByTeam[$id] = $index;
    }
}
$crossFixtures = [];
foreach ($this->results as $match) {
    if (is_array($match)) {
        $match = (object) $match;
    }
    if (!is_object($match)) {
        continue;
    }
    $home = (int) ($match->projectteam1_id ?? 0);
    $away = (int) ($match->projectteam2_id ?? 0);
    if (isset($sectionByTeam[$home], $sectionByTeam[$away]) && $sectionByTeam[$home] !== $sectionByTeam[$away]) {
        $crossFixtures[] = $match;
    }
}
if ($crossFixtures !== []) {
    $sections[] = ['title' => '', 'teams' => $this->teams, 'results' => $crossFixtures];
}

$projectName = $this->project->name ?? '';
$projectName = is_string($projectName) ? $projectName : '';
$showMatrix = !array_key_exists('show_matrix', $matrixConfig) || !empty($matrixConfig['show_matrix']);
$linkTeams = !empty($matrixConfig['link_teams']);
$allowedTableClasses = ['table', 'table table-striped', 'table table-bordered', 'table table-hover', 'table table-sm'];
$tableClass = $matrixConfig['table_class'] ?? 'table table-striped table-bordered table-sm';
if (!is_string($tableClass) || (!in_array($tableClass, $allowedTableClasses, true)
    && $tableClass !== 'table table-striped table-bordered table-sm')) {
    $tableClass = 'table';
}
$projectId = max(0, (int) ($this->project->id ?? 0));
$favoriteMode = (int) ($matrixConfig['highlight_fav_team'] ?? 0);
$favoriteIds = array_map('intval', $this->favteams ?? $this->rankingPresentation['favteams'] ?? []);
$favoriteStyle = '';
foreach (['fav_team_text_color' => 'color', 'fav_team_color' => 'background-color'] as $property => $css) {
    $value = $this->project->{$property} ?? '';
    if (is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value)) {
        $favoriteStyle .= $css . ':' . $value . ';';
    }
}
$renderEntry = function (array $entry) use ($matrixConfig, $escapeMatrix, $projectId): string {
    $label = $escapeMatrix($entry['label']);
    $color = $matrixConfig['color_' . $entry['outcome']] ?? '';
    if ($entry['outcome'] !== '' && is_string($color) && preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
        $label = '<span style="color:' . $escapeMatrix($color) . '">' . $label . '</span>';
    }
    $typeLabel = match ($entry['resultType']) {
        1 => 'COM_SPORTSMANAGEMENT_RESULTS_OVERTIME',
        2 => 'COM_SPORTSMANAGEMENT_RESULTS_SHOOTOUT',
        default => '',
    };
    if ($typeLabel !== '') {
        $label .= ' <small>(' . $escapeMatrix(Text::_($typeLabel)) . ')</small>';
    }
    $target = '';
    if (!$entry['cancelled'] && $entry['id'] > 0) {
        if ($entry['report'] || !empty($matrixConfig['force_link_report'])) {
            $target = 'matchreport';
        } elseif ($entry['pending']) {
            $target = match ((int) ($matrixConfig['which_link'] ?? 0)) {
                1 => 'nextmatch', 2 => 'matchreport', default => '',
            };
        }
    }
    if ($target !== '' && $projectId > 0) {
        $url = SiteRouteHelper::view($target, [
            'cfg_which_database' => $this->databaseSelector === 1 ? 1 : 0,
            'p' => $projectId, 'mid' => $entry['id'],
        ]);
        return '<a href="' . $escapeMatrix($url) . '">' . $label . '</a>';
    }
    return $label;
};
$horizontalLogos = !empty($matrixConfig['crosstable_icons_horizontal']);
$verticalLogos = !empty($matrixConfig['crosstable_icons_vertical']);
$logoMarkup = static function (array $team) use ($matrixConfig, $escapeMatrix): string {
    $candidates = $team['logos'] ?? [];
    $candidates[] = $matrixConfig['image_placeholder'] ?? '';
    $candidates[] = $matrixConfig['ph_logo_small'] ?? '';
    $candidates[] = $matrixConfig['ph_logo_medium'] ?? '';
    $candidates[] = $matrixConfig['ph_logo_big'] ?? '';
    foreach ($candidates as $picture) {
        if (!is_string($picture) || trim($picture) === '' || in_array(strtolower(trim($picture)), ['0', '-1', 'none', 'null'], true)) {
            continue;
        }
        // Joomla media fields can append image metadata after the path.
        $picture = explode('#joomlaImage://', $picture, 2)[0];
        $url = PersonImageHelper::url($picture);
        if ($url !== '') {
            return '<img class="jsm-matrix-logo me-1" src="' . $escapeMatrix($url)
                . '" alt="" width="24" height="24" loading="lazy" style="object-fit:contain"> ';
        }
    }
    return '';
};
?>
    <?php if ($showMatrix) : ?>
        <?php if ($this->results === [] && $this->teams !== []) : ?>
            <p class="text-muted"><?= $escapeMatrix(Text::_('JGLOBAL_NO_MATCHING_RESULTS')) ?></p>
        <?php endif; ?>
        <?php foreach ($sections as $section) : ?>
            <?php
            $teams = MatrixPresentationHelper::teams($section['teams']);
            $matrixMatches = $section['results'] ?? $this->results;
            $teamLogos = ($horizontalLogos || $verticalLogos) ? array_map($logoMarkup, $teams) : [];
            $scores = MatrixPresentationHelper::entries($matrixMatches, $teams, !empty($matrixMirror));

            // Log only counts when valid fixture rows cannot be mapped to visible teams.
            if ($scores === [] && $matrixMatches !== [] && $teams !== [] && defined('JDEBUG') && JDEBUG) {
                \Joomla\CMS\Log\Log::add(
                    'Matrix mapping empty: project=' . $projectId . ', teams=' . count($teams)
                    . ', matches=' . count($matrixMatches),
                    \Joomla\CMS\Log\Log::WARNING, 'com_sportsmanagement'
                );
            }
            ?>
            <?php if ($section['title'] !== '') : ?>
                <h3 class="h5"><?= $escapeMatrix($section['title']) ?></h3>
            <?php endif; ?>
            <?php
            $division = $section['division'] ?? null;
            if (is_object($division)) :
                $divisionPicture = $division->picture ?? '';
                $divisionUrl = is_string($divisionPicture) && !in_array(trim($divisionPicture), ['', '0', '-1'], true)
                    ? PersonImageHelper::url(explode('#joomlaImage://', $divisionPicture, 2)[0]) : '';
                $divisionNotes = $division->notes ?? '';
                ?>
                <?php if (!empty($matrixConfig['show_division_picture']) && $divisionUrl !== '') : ?>
                    <img class="jsm-matrix-division-picture img-fluid mb-2" src="<?= $escapeMatrix($divisionUrl) ?>" alt="<?= $escapeMatrix((string) ($division->name ?? '')) ?>" loading="lazy" style="max-height:120px;object-fit:contain">
                <?php endif; ?>
                <?php if (!empty($matrixConfig['show_division_desc']) && is_string($divisionNotes) && trim($divisionNotes) !== '') : ?>
                    <p class="jsm-matrix-division-description"><?= $escapeMatrix(html_entity_decode(strip_tags($divisionNotes), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($teams === []) : ?>
                <p class="text-muted"><?= $escapeMatrix(Text::_('JGLOBAL_NO_MATCHING_RESULTS')) ?></p>
            <?php else : ?>
                <?php foreach (array_chunk($teams, 128, true) as $matrixRows) : ?>
                <div class="table-responsive mb-4">
                    <table class="<?= $escapeMatrix($tableClass) ?> jsm-native-matrix ranking-exportable">
                        <caption><?= $escapeMatrix($section['title'] !== '' ? $section['title'] : $projectName) ?></caption>
                        <thead>
                        <tr>
                            <th scope="col"><?= $escapeMatrix(Text::_('COM_SPORTSMANAGEMENT_MATRIX_TEAM_NAME')) ?></th>
                            <?php foreach ($teams as $column) : ?>
                                <th scope="col"><?= $horizontalLogos ? $teamLogos[$column['id']] : '' ?><?= $escapeMatrix($column['name']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($matrixRows as $row) : ?>
                            <tr>
                                <th scope="row">
                                    <?= $verticalLogos ? $teamLogos[$row['id']] : '' ?>
                                    <?php if ($linkTeams && $row['teamSlug'] !== '' && $projectId > 0) : ?>
                                        <?php
                                        $href = SiteRouteHelper::view('roster', [
                                            'cfg_which_database' => $this->databaseSelector === 1 ? 1 : 0,
                                            'p' => $projectId,
                                            'tid' => $row['teamSlug'],
                                            'ptid' => 0,
                                        ]);
                                        ?>
                                        <a href="<?= $escapeMatrix($href) ?>"><?= $escapeMatrix($row['name']) ?></a>
                                    <?php else : ?>
                                        <?= $escapeMatrix($row['name']) ?>
                                    <?php endif; ?>
                                </th>
                                <?php foreach ($teams as $column) : ?>
                                    <?php
                                    $favorite = in_array($row['teamId'], $favoriteIds, true)
                                        || in_array($column['teamId'], $favoriteIds, true);
                                    $cell = $row['id'] === $column['id']
                                        ? '—'
                                        : implode(' / ', array_map($renderEntry, $scores[$row['id']][$column['id']] ?? []));
                                    if ($favorite && $favoriteMode === 2 && $cell !== '' && $row['id'] !== $column['id']) {
                                        $cell = '<span class="jsm-matrix-favorite-result" style="' . $escapeMatrix($favoriteStyle) . '">' . $cell . '</span>';
                                    }
                                    ?>
                                    <td<?php if ($favorite && $favoriteMode === 1) : ?> class="jsm-matrix-favorite-cell" style="<?= $escapeMatrix($favoriteStyle) ?>"<?php endif; ?>><?= $cell !== '' ? $cell : '—' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

