<?php
/**
 * Joomla 5/6 native matrix rendering and safe score regressions.
 *
 * Exercises the real matrix layout with fake team, result and division data.
 * Requires no database connection or Joomla application bootstrap.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text
    {
        /**
         * Preserve translation keys for deterministic native template checks.
         *
         * @param string $key Joomla language key.
         * @return string Untranslated key.
         */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\CMS\Uri {
    final class Uri {
        /** Return the test site root. @return string */
        public static function root(): string { return 'https://example.test/'; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class SiteRouteHelper
    {
        /**
         * Provide a deterministic Joomla route to test encoded link output.
         *
         * @param string $view Current frontend target.
         * @param array<string,mixed> $params Project and team selectors.
         * @return string URL with a deliberately escapable query ampersand.
         */
        public static function view(string $view, array $params = []): string
        {
            return '/index.php?view=' . urlencode($view) . '&p=' . urlencode((string) ($params['p'] ?? ''));
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/site/src/Helper/IconHelper.php';
    require_once dirname(__DIR__, 2) . '/site/src/Helper/MatrixPresentationHelper.php';
    require_once dirname(__DIR__, 2) . '/site/src/Helper/PersonImageHelper.php';

    $helper = \Diddipoeler\Component\SportsManagement\Site\Helper\MatrixPresentationHelper::class;
    $teams = [
        (object) ['projectteamid' => 11, 'name' => '<script>alert(1)</script>', 'team_slug' => '11:malicious'],
        (object) ['projectteamid' => '12', 'name' => 'FC Köln & Freunde', 'team_slug' => '12:fc-koeln'],
        (object) ['projectteamid' => 11, 'name' => 'Duplicate'],
        (object) ['projectteamid' => [], 'name' => 'Invalid'],
    ];
    $matches = [
        (object) ['projectteam1_id' => 11, 'projectteam2_id' => 12, 'e1' => '02', 'e2' => '0'],
        (object) ['projectteam1_id' => 11, 'projectteam2_id' => 12, 'e1' => '<img onerror=alert(2)>', 'e2' => 3],
        (object) ['projectteam1_id' => 12, 'projectteam2_id' => 11, 'decision' => 1, 'v1' => 4, 'v2' => '3'],
        (object) ['projectteam1_id' => 12, 'projectteam2_id' => 11, 'e1' => 7, 'e2' => 6, 'cancel' => 1],
        (object) ['projectteam1_id' => 11, 'projectteam2_id' => 99, 'e1' => 1, 'e2' => 9],
        [],
    ];

    set_error_handler(static function (int $severity, string $message): never {
        throw new \ErrorException($message, 0, $severity);
    });

    try {
        $normalized = $helper::teams($teams);
        if (count($normalized) !== 2 || $normalized[11]['name'] !== '<script>alert(1)</script>') {
            throw new \RuntimeException('Matrix team normalization dropped or duplicated IDs.');
        }

        $cells = $helper::results($matches, $normalized);
        if ($cells[11][12] !== ['2:0', '–:3'] || $cells[12][11] !== ['4:3', '–']) {
            throw new \RuntimeException('Matrix scores or decision/cancelled matches were changed.');
        }

        $legacyTeams = $helper::teams([
            ['projectteamid' => ' 0011 ', 'name' => 'Home'],
            ['projectteamid' => '00012', 'name' => 'Away'],
        ]);
        $legacyMatches = [
            ['projectteam1_id' => '0011', 'projectteam2_id' => ' 12 ', 'e1' => '3', 'e2' => '1'],
            ['projectteam1_id' => '11bad', 'projectteam2_id' => 12, 'e1' => 9, 'e2' => 9],
        ];
        if ($helper::results($legacyMatches, $legacyTeams) !== [11 => [12 => ['3:1']]]
            || count($helper::fixtures($legacyMatches, $legacyTeams)) !== 1) {
            throw new \RuntimeException('Legacy database row normalization lost matrix fixtures.');
        }

        // Reproduce database driver result values from an affected matrix.
        $databaseTeams = $helper::teams([
            (object) ['projectteamid' => 2722711, 'name' => 'Home'],
            (object) ['projectteamid' => 2722721, 'name' => 'Away'],
        ]);
        foreach ([[3.0, 1.0], ['3.000', '1.00'], [' 3 ', ' 1 ']] as [$homeScore, $awayScore]) {
            $databaseMatch = (object) [
                'projectteam1_id' => 2722711, 'projectteam2_id' => 2722721,
                'e1' => $homeScore, 'e2' => $awayScore, 'cancel' => '0.00', 'decision' => 0,
            ];
            if ($helper::results([$databaseMatch], $databaseTeams) !== [2722711 => [2722721 => ['3:1']]]
                || $helper::fixtures([$databaseMatch], $databaseTeams)[0]['score'] !== '3:1') {
                throw new \RuntimeException('Numeric database scores must render as 3:1.');
            }
        }

        $numericTeams = $helper::teams([
            ['projectteamid' => '2722711.000', 'name' => 'Home'],
            ['projectteamid' => 2722721.0, 'name' => 'Away'],
            ['projectteamid' => '2722722.5', 'name' => 'Invalid'],
        ]);
        $numericMatches = [
            ['projectteam1_id' => 2722711.0, 'projectteam2_id' => '2722721.00', 'e1' => 3, 'e2' => 1],
            ['projectteam1_id' => '2722711.5', 'projectteam2_id' => '2722721', 'e1' => 9, 'e2' => 9],
        ];
        if (count($numericTeams) !== 2
            || $helper::results($numericMatches, $numericTeams) !== [2722711 => [2722721 => ['3:1']]]
            || count($helper::fixtures($numericMatches, $numericTeams)) !== 1) {
            throw new \RuntimeException('Integral database identifiers must retain their exact team mapping.');
        }

        // A season can contain more than twenty fixtures between two teams.
        $manyMatches = array_fill(0, 25, ['projectteam1_id' => 11, 'projectteam2_id' => 12, 'e1' => 2, 'e2' => 1]);
        if (count($helper::results($manyMatches, $normalized)[11][12]) !== 25
            || count($helper::results($manyMatches, $normalized, true)[12][11]) !== 25) {
            throw new \RuntimeException('Matrix silently truncated repeated fixtures.');
        }
        $largeTeams = [];
        for ($i = 1; $i <= 129; $i++) {
            $largeTeams[] = ['projectteamid' => $i, 'name' => 'Team ' . $i];
        }
        if (count($helper::teams($largeTeams)) !== 129) {
            throw new \RuntimeException('Matrix silently truncated project teams.');
        }

        $mirrored = $helper::results($matches, $normalized, true);
        if ($mirrored[11][12] !== ['2:0', '–:3', '3:4', '–']
            || $mirrored[12][11] !== ['0:2', '3:–', '4:3', '–']) {
            throw new \RuntimeException('Russian matrix scores are not mirrored correctly.');
        }

        $fixture = new class {
            public ?object $project = null;
            public array $config = ['show_matrix' => true, 'link_teams' => true, 'show_help' => true];
            public array $teams = [];
            public array $results = [];
            public array $divisions = [];
            public array $favteams = [];
            public int $divisionid = 0;
            public int $databaseSelector = 1;
            public string $divclasscontainer = 'container-fluid';

            /**
             * Render the actual Joomla matrix template as a view-local include.
             *
             * @param string $file Absolute path to the native matrix layout.
             * @return string Captured HTML page fragment for assertions.
             */
            public function escape(string $value): string
            {
                return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }

            public function loadTemplate(string $name): string
            {
                return $this->render(dirname(__DIR__, 2) . '/site/tmpl/matrix/default_' . $name . '.php');
            }

            public function render(string $file): string
            {
                ob_start();
                try {
                    include $file;
                    return (string) ob_get_clean();
                } catch (\Throwable $error) {
                    ob_end_clean();
                    throw $error;
                }
            }
        };

        $fixture->project = (object) [
            'id' => 42,
            'name' => '<script>alert("project")</script>',
        ];
        $fixture->teams = $teams;
        $fixture->results = $matches;
        $path = dirname(__DIR__, 2) . '/site/tmpl/matrix/default.php';
        $html = $fixture->render($path);

        if (!str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;')
            || !str_contains($html, '&lt;script&gt;alert(&quot;project&quot;)&lt;/script&gt;')
            || str_contains($html, 'Erster Spieldatensatz:')
            || str_contains($html, 'Mannschafts-IDs:')
            || str_contains($html, '<script>')
            || str_contains($html, '<img onerror')
            || !str_contains($html, '2:0 / –:3')
            || !str_contains($html, '4:3 / –')
            || !str_contains($html, 'view=roster&amp;p=42')
            || !str_contains($html, 'COM_SPORTSMANAGEMENT_MATRIX_HINT')) {
            throw new \RuntimeException('Native matrix failed HTML escaping, scores, links or help rendering.');
        }

        // Saved table style and section heading settings must be respected.
        $fixture->config['show_sectionheader'] = 0;
        $fixture->config['table_class'] = 'table table-hover';
        $styled = $fixture->render($path);
        if (str_contains($styled, '<h2') || !str_contains($styled, 'class="table table-hover jsm-native-matrix')
            || !str_contains($styled, '2:0 / –:3')) {
            throw new \RuntimeException('Matrix lost saved heading or table style settings.');
        }
        foreach ([dirname(__DIR__, 2) . '/site/tmpl/rankingmatrix/default_matrix.php',
            dirname(__DIR__, 2) . '/site/tmpl/resultsrankingmatrix/default_matrix.php'] as $layout) {
            if (!str_contains($fixture->render($layout), 'class="table table-hover jsm-native-matrix')) {
                throw new \RuntimeException('Combined matrix ignored saved table style.');
            }
        }
        $fixture->config['table_class'] = 'table" onclick="alert(1)';
        if (str_contains($fixture->render($path), 'onclick=')) {
            throw new \RuntimeException('Invalid matrix class reached markup.');
        }
        unset($fixture->config['show_sectionheader'], $fixture->config['table_class']);

        // Individual result links and colors are preserved for repeated fixtures.
        $fixture->results = [
            (object) ['id'=>31, 'projectteam1_id'=>11, 'projectteam2_id'=>12, 'e1'=>2, 'e2'=>1, 'show_report'=>1],
            (object) ['id'=>32, 'projectteam1_id'=>11, 'projectteam2_id'=>12, 'e1'=>1, 'e2'=>1],
            (object) ['id'=>33, 'projectteam1_id'=>12, 'projectteam2_id'=>11, 'e1'=>null, 'e2'=>null],
        ];
        $fixture->config['color_win'] = '#00CC00';
        $fixture->config['color_draw'] = '#FF9933';
        $fixture->config['which_link'] = 1;
        $linked = $fixture->render($path);
        if (!str_contains($linked, 'view=matchreport') || !str_contains($linked, 'view=nextmatch')
            || !str_contains($linked, 'color:#00CC00') || !str_contains($linked, 'color:#FF9933')) {
            throw new \RuntimeException('Matrix lost match links or configured result colors.');
        }
        $fixture->config['color_win'] = 'red" onclick="alert(1)';
        if (str_contains($fixture->render($path), 'onclick=')) {
            throw new \RuntimeException('Unsafe matrix color reached markup.');
        }
        unset($fixture->config['color_win'], $fixture->config['color_draw'], $fixture->config['which_link']);
        $fixture->results = $matches;

        // Favorite IDs refer to master teams, not project-team identifiers.
        $fixture->teams = [
            (object) ['projectteamid'=>11, 'team_id'=>101, 'name'=>'Home'],
            (object) ['projectteamid'=>12, 'team_id'=>102, 'name'=>'Away'],
        ];
        $fixture->favteams = [101];
        $fixture->project->fav_team_color = '#123456';
        $fixture->project->fav_team_text_color = '#FFFFFF';
        foreach ([0, 1, 2] as $mode) {
            $fixture->config['highlight_fav_team'] = $mode;
            $favoriteHtml = $fixture->render($path);
            if (substr_count($favoriteHtml, 'class="jsm-matrix-favorite-cell"') !== ($mode === 1 ? 3 : 0)
                || substr_count($favoriteHtml, 'class="jsm-matrix-favorite-result"') !== ($mode === 2 ? 2 : 0)) {
                throw new \RuntimeException('Matrix favorite highlighting used incorrect team IDs or mode.');
            }
        }
        $fixture->project->fav_team_color = 'red" onclick="alert(1)';
        if (str_contains($fixture->render($path), 'onclick=')) {
            throw new \RuntimeException('Unsafe favorite color reached matrix markup.');
        }
        $fixture->favteams = [];
        unset($fixture->config['highlight_fav_team']);
        $fixture->teams = $teams;

        // Match type annotations must not change the text-only results contract.
        $fixture->results = [
            (object) ['projectteam1_id'=>11, 'projectteam2_id'=>12, 'e1'=>3, 'e2'=>2, 'rtype'=>1],
            (object) ['projectteam1_id'=>12, 'projectteam2_id'=>11, 'e1'=>5, 'e2'=>4, 'rtype'=>2],
        ];
        $types = $fixture->render($path);
        if (!str_contains($types, 'COM_SPORTSMANAGEMENT_RESULTS_OVERTIME')
            || !str_contains($types, 'COM_SPORTSMANAGEMENT_RESULTS_SHOOTOUT')) {
            throw new \RuntimeException('Matrix lost match result type annotations.');
        }
        $fixture->results = $matches;

        // The standalone matrix uses the existing export script's scoped controls.
        foreach (['pdf'=>'print', 'excel'=>'excel', 'mediawiki'=>'mediawiki'] as $format=>$action) {
            $key = 'show_button_download_' . $format;
            $fixture->config[$key] = 1;
            $exportHtml = $fixture->render($path);
            if (!str_contains($exportHtml, 'data-export-filename="matrix"')
                || substr_count($exportHtml, 'data-ranking-export=') !== 1
                || !str_contains($exportHtml, 'data-ranking-export="' . $action . '"')) {
                throw new \RuntimeException('Matrix export setting was ignored.');
            }
            unset($fixture->config[$key]);
        }

        // Independent horizontal and vertical logo settings must be respected.
        $fixture->teams = [
            (object) ['projectteamid'=>11, 'name'=>'Home', 'logo_small'=>'images/home.png'],
            (object) ['projectteamid'=>12, 'name'=>'Away', 'logo_small'=>'javascript:alert(1)', 'logo_middle'=>'https://example.test/away.png'],
        ];
        foreach ([[0,0,0],[1,0,2],[0,1,2],[1,1,4]] as [$horizontal,$vertical,$expected]) {
            $fixture->config['crosstable_icons_horizontal'] = $horizontal;
            $fixture->config['crosstable_icons_vertical'] = $vertical;
            foreach ([$path, dirname(__DIR__, 2) . '/site/tmpl/rankingmatrix/default_matrix.php',
                dirname(__DIR__, 2) . '/site/tmpl/resultsrankingmatrix/default_matrix.php'] as $layout) {
                $logos = $fixture->render($layout);
                if (substr_count($logos, 'class="jsm-matrix-logo') !== $expected
                    || str_contains($logos, 'javascript:')
                    || ($expected > 0 && (!str_contains($logos, 'https://example.test/images/home.png')
                        || !str_contains($logos, 'https://example.test/away.png')))) {
                    throw new \RuntimeException('Matrix logo settings or safe fallback failed.');
                }
            }
        }
        $fixture->config['crosstable_icons_horizontal'] = 1;
        $fixture->config['crosstable_icons_vertical'] = 0;
        $fixture->config['image_placeholder'] = 'images/placeholder.png#joomlaImage://local-images/placeholder.png';
        $fixture->teams = [(object) ['projectteamid'=>11, 'name'=>'Home']];
        if (!str_contains($fixture->render($path), 'https://example.test/images/placeholder.png')) {
            throw new \RuntimeException('Matrix placeholder was lost.');
        }
        // Empty legacy sentinel values must not mask a valid club logo.
        $fixture->teams = [(object) ['projectteamid'=>11, 'name'=>'Home', 'logo_small'=>'0', 'logo_middle'=>'images/medium.png']];
        if (!str_contains($fixture->render($path), 'https://example.test/images/medium.png')) {
            throw new \RuntimeException('Legacy empty logo masked an available picture.');
        }
        $fixture->config['image_placeholder'] = '';
        $fixture->config['ph_logo_small'] = 'images/default-club.png';
        $fixture->teams = [(object) ['projectteamid'=>11, 'name'=>'Home', 'logo_small'=>'-1']];
        if (!str_contains($fixture->render($path), 'https://example.test/images/default-club.png')) {
            throw new \RuntimeException('Component club placeholder was lost.');
        }
        unset($fixture->config['ph_logo_small']);
        unset($fixture->config['crosstable_icons_horizontal'], $fixture->config['crosstable_icons_vertical'], $fixture->config['image_placeholder']);

        // Compare both real matrix templates with the same large project.
        $fixture->teams = $largeTeams;
        $fixture->results = [['projectteam1_id' => 129, 'projectteam2_id' => 1, 'e1' => 7, 'e2' => 4]];
        $largeHtml = $fixture->render($path);
        $combinedHtml = $fixture->render(dirname(__DIR__, 2) . '/site/tmpl/rankingmatrix/default_matrix.php');
        if (substr_count($largeHtml, '<table') !== 2 || substr_count($combinedHtml, '<table') !== 2
            || !str_contains($largeHtml, '<td>7:4</td>') || !str_contains($combinedHtml, '<td>7:4</td>')) {
            throw new \RuntimeException('Large project matrix lost a team or fixture.');
        }
        $fixture->teams = $teams;

        // A scheduled fixture must not look like a cell with no fixture.
        $fixture->results = [(object) ['projectteam1_id' => 11, 'projectteam2_id' => 12, 'e1' => null, 'e2' => null]];
        $pendingHtml = $fixture->render($path);
        if (!str_contains($pendingHtml, '<td>–</td>') || !str_contains($pendingHtml, '<td>—</td>')) {
            throw new \RuntimeException('Scheduled and absent matrix fixtures must be distinguishable.');
        }
        $fixture->results = $matches;

        $fixture->config['show_matrix'] = false;
        if (str_contains($fixture->render($path), '<table')) {
            throw new \RuntimeException('Disabled matrix display ignored saved Joomla settings.');
        }

        $fixture->config['show_matrix'] = true;
        $fixture->divisionid = 0;
        $fixture->divisions = [
            (object) ['id' => 5, 'name' => '<svg onload=alert(3)>'],
            (object) ['id' => 6, 'name' => 'Second division', 'picture'=>'images/division.png', 'notes'=>'<b>Division notes</b><script>alert(4)</script>'],
        ];
        $fixture->teams = [
            (object) ['projectteamid' => 11, 'name' => 'Team One', 'division_id' => 5],
            (object) ['projectteamid' => 12, 'name' => 'Team Two', 'division_id' => 6],
        ];
        $fixture->teams = array_map(static fn ($team): array => (array) $team, $fixture->teams);
        $fixture->results = array_map(static fn ($match): array => (array) $match, array_filter($matches, 'is_object'));
        $fixture->config['show_division_picture'] = 1;
        $fixture->config['show_division_desc'] = 1;
        $divisionHtml = $fixture->render($path);
        if (!str_contains($divisionHtml, 'images/division.png') || !str_contains($divisionHtml, 'Division notes')
            || str_contains($divisionHtml, '<script>')) {
            throw new \RuntimeException('Division metadata was missing or unsafe.');
        }
        $fixture->config['show_division_picture'] = 0;
        $fixture->config['show_division_desc'] = 0;
        $hiddenDivision = $fixture->render($path);
        if (str_contains($hiddenDivision, 'images/division.png') || str_contains($hiddenDivision, 'Division notes')) {
            throw new \RuntimeException('Disabled division metadata was rendered.');
        }

        if (!str_contains($divisionHtml, '&lt;svg onload=alert(3)&gt;')
            || str_contains($divisionHtml, '<svg')
            || !str_contains($divisionHtml, '2:0')
            || substr_count($divisionHtml, '<table') !== 3) {
            throw new \RuntimeException('Matrix division rendering lost cross-division fixtures or leaked markup.');
        }
    } finally {
        restore_error_handler();
    }

    echo "Joomla 5/6 native matrix score, name and division rendering OK\n";
}
