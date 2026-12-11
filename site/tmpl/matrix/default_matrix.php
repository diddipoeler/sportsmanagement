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

if (!$this->project) {
    return;
}
$escapeMatrix = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
            static fn ($team): bool => is_object($team)
                && (int) ($team->division_id ?? 0) === $divisionId
        );

        if ($visible !== []) {
            $sections[] = [
                'title' => is_string($division->name ?? null) ? $division->name : '',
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
            $assigned[(int) ($team->projectteamid ?? 0)] = true;
        }
    }
    $remaining = array_filter($this->teams, static fn ($team): bool =>
        is_object($team) && !isset($assigned[(int) ($team->projectteamid ?? 0)]));
    if ($remaining !== []) {
        $sections[] = ['title' => '', 'teams' => $remaining];
    }
}
if (!$showDivisions || $sections === []) {
    $sections[] = [
        'title' => '',
        'teams' => $this->teams,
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
$showMatrix = !array_key_exists('show_matrix', $this->config) || !empty($this->config['show_matrix']);
$linkTeams = !empty($this->config['link_teams']);
$projectId = max(0, (int) ($this->project->id ?? 0));
?>
    <?php if ($showMatrix) : ?>
        <?php if ($this->results === [] && $this->teams !== []) : ?>
            <p class="text-muted"><?= $escapeMatrix(Text::_('JGLOBAL_NO_MATCHING_RESULTS')) ?></p>
        <?php endif; ?>
        <?php foreach ($sections as $section) : ?>
            <?php
            $teams = MatrixPresentationHelper::teams($section['teams']);
            $matrixMatches = $section['results'] ?? $this->results;
            $scores = MatrixPresentationHelper::results($matrixMatches, $teams, !empty($matrixMirror));
/**
echo '<pre>';

echo 'Anzahl Mannschaften: ' . count($teams) . PHP_EOL;
echo 'Anzahl Spiele: ' . count($this->results) . PHP_EOL;

echo 'Mannschafts-IDs:' . PHP_EOL;
print_r(array_keys($teams));

echo 'Erster Spieldatensatz:' . PHP_EOL;
print_r(reset($this->results));

echo 'Erster Mannschaftsdatensatz:' . PHP_EOL;
print_r(reset($teams));

echo 'Scores:' . PHP_EOL;
print_r($scores);

echo '</pre>';
    */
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
            <?php if ($teams === []) : ?>
                <p class="text-muted"><?= $escapeMatrix(Text::_('JGLOBAL_NO_MATCHING_RESULTS')) ?></p>
            <?php else : ?>
                <div class="table-responsive mb-4">
                    <table class="table table-striped table-bordered table-sm jsm-native-matrix">
                        <caption><?= $escapeMatrix($section['title'] !== '' ? $section['title'] : $projectName) ?></caption>
                        <thead>
                        <tr>
                            <th scope="col"><?= $escapeMatrix(Text::_('COM_SPORTSMANAGEMENT_MATRIX_TEAM_NAME')) ?></th>
                            <?php foreach ($teams as $column) : ?>
                                <th scope="col"><?= $escapeMatrix($column['name']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($teams as $row) : ?>
                            <tr>
                                <th scope="row">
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
                                    $cell = $row['id'] === $column['id']
                                        ? '—'
                                        : implode(' / ', $scores[$row['id']][$column['id']] ?? []);
                                    ?>
                                    <td><?= $escapeMatrix($cell !== '' ? $cell : '—') ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

