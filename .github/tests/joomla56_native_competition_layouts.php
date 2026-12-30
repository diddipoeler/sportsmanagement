<?php
/**
 * Verify single-source Joomla 5/6 competition layouts and read-only ranking matrix rendering.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\HTML {
    class HTMLHelper {
        public static array $prepared = [];

        /** Capture native Joomla content preparation and preserve authored HTML. */
        public static function _(string $task, string $text): string
        {
            if ($task !== 'content.prepare') {
                throw new \RuntimeException('Unexpected HTML helper: ' . $task);
            }
            self::$prepared[] = $text;
            return $text;
        }
    }
}
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = false;
        public static function checkToken(string $type): bool { return $type === 'post' && self::$valid; }
    }
}
namespace {
    define('_JEXEC', 1);
    require_once dirname(__DIR__, 2) . '/site/src/Helper/IconHelper.php';
    $root = dirname(__DIR__, 2);
    $views = ['results', 'ranking', 'matrix', 'rankingalltime', 'rankingmatrix',
        'eventsranking', 'statsranking', 'statsrankingteams', 'resultsranking', 'resultsmatrix'];
    $count = 0;
    foreach ($views as $view) {
        $files = glob($root . '/site/views/' . $view . '/tmpl/*.php');
        if (!$files) {
            throw new RuntimeException('Missing compatibility layout group: ' . $view);
        }
        foreach ($files as $old) {
            $relative = 'tmpl/' . $view . '/' . basename($old);
            $native = $root . '/site/' . $relative;
            if (!is_file($native)) {
                throw new RuntimeException('Missing native target: ' . $relative);
            }
            $source = file_get_contents($old);
            $code = '';
            foreach (token_get_all($source) as $token) {
                if (is_array($token)) {
                    if (!in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        $code .= $token[1];
                    }
                } else {
                    $code .= $token;
                }
            }
            $expected = "\\defined('_JEXEC')ordie;requireJPATH_SITE.'/components/com_sportsmanagement/"
                . $relative . "';";
            if ($code !== $expected) {
                throw new RuntimeException('Duplicate implementation or wrong compatibility path: ' . $old);
            }
            if (!str_contains(file_get_contents($native), '_JEXEC')) {
                throw new RuntimeException('Native target is missing the Joomla guard: ' . $native);
            }
            ++$count;
        }
    }

    // Retired forwarding layouts are checked against the native source instead.
    foreach (['eventsranking', 'results', 'ranking', 'statsranking', 'statsrankingteams'] as $view) {
        $old = $root . '/site/views/' . $view . '/tmpl/default.php';
        $native = $root . '/site/tmpl/' . $view . '/default.php';
        if (file_exists($old) || !is_file($native)
            || !str_contains(file_get_contents($native), '_JEXEC')) {
            throw new RuntimeException('Invalid retired competition layout: ' . $view);
        }
        ++$count;
    }

    if ($count !== 65) {
        throw new RuntimeException('Unexpected competition layout coverage: ' . $count);
    }

    $form = file_get_contents($root . '/site/tmpl/results/form.php');
    $view = file_get_contents($root . '/site/src/View/Results/HtmlView.php');
    if (!str_contains($form, 'data-jsm-results-editor') || !str_contains($form, 'data-jsm-results-select-all')
        || str_contains($form, '<script>') || !str_contains($view, 'assets/js/results-editor.js')
        || !str_contains($view, "if (!\$wa->assetExists('script', \$editorAsset))")) {
        throw new RuntimeException('Results editor must use the native Web Asset Manager.');
    }

    $nativeXml = file_get_contents($root . '/site/tmpl/rankingmatrix/default.xml');
    if (!is_string($nativeXml) || file_exists($root . '/site/views/rankingmatrix/tmpl/default.xml') || !str_contains($nativeXml, 'name="show_projectinfo" type="radio" default="1"')) {
        throw new RuntimeException('RankingMatrix project information menu options do not match.');
    }

    // No application Factory shim and no export data are provided here:
    // ordinary GET and rejected POST rendering must not depend on either.
    $fixture = new class {
        public object $app;
        public object $project;
        public object $params;
        public array $config = [];
        public array $rankingPresentation = ['hasRounds' => true];
        public string $divclasscontainer = 'container-fluid';
        public array $layouts = [];
        public function __construct() {
            $this->project = (object) ['name' => '<League>'];
            $this->app = new class {
                public ?string $postValue = null;
                public object $post;
                public object $identity;
                public function __construct() {
                    $this->post = $this;
                    $this->identity = new class {
                        public bool $guest = true;
                        public function authorise(string $action, string $asset): bool { return !$this->guest; }
                    };
                }
                public function getIdentity(): object { return $this->identity; }
                public function getInput(): object { return $this; }
                public function get(string $key, mixed $default, string $filter): mixed { return $this->postValue; }
            };
            $this->params = new class {
                public array $values = [];
                public function get(string $key, mixed $default): mixed { return $this->values[$key] ?? $default; }
            };
        }
        public function loadTemplate(string $name): string {
            $this->layouts[] = $name;
            if ($name === 'ranking') {
                return '<div id="fixture-table">Ranking</div><div id="fixture-legend">Legend</div>';
            }
            if ($name === 'matrix') {
                return '<div id="fixture-matrix">Matrix</div>';
            }
            if ($name === 'projectinfo') {
                return $this->renderPartial('rankingmatrix');
            }
            return '';
        }
        /** Render the actual shared partial in an isolated output buffer. */
        public function renderPartial(string $view): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/site/tmpl/' . $view . '/default_projectinfo.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
        public function render(string $root): string {
            ob_start();
            try {
                require $root . '/site/tmpl/rankingmatrix/default.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    };
    set_error_handler(static function ($severity, $message, $file, $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        $html = $fixture->render($root);
        if (!str_contains($html, '&lt;League&gt;') || $fixture->layouts !== ['projectnavigation', 'ranking', 'projectinfo', 'matrix']
            || str_contains($html, 'name="insertwikipage"')) {
            throw new RuntimeException('Ordinary ranking matrix rendering failed.');
        }
        if (str_contains($html, 'Staffel-ID[')) {
            throw new RuntimeException('Missing Staffel-ID must not produce an empty label.');
        }
        $fixture->project->staffel_id = 'A<&>';
        $fixture->layouts = [];
        $html = $fixture->render($root);
        if (!str_contains($html, 'Staffel-ID[A&lt;&amp;&gt;]')) {
            throw new RuntimeException('Configured Staffel-ID should be retained and escaped.');
        }
        unset($fixture->project->staffel_id);
        $fixture->rankingPresentation['hasRounds'] = false;
        $fixture->layouts = [];
        $fixture->render($root);
        if ($fixture->layouts !== ['projectnavigation', 'ranking', 'projectinfo']) {
            throw new RuntimeException('Roundless competition must not render a matrix.');
        }
        if (str_contains($fixture->render($root), 'ranking-projectinfo')) {
            throw new RuntimeException('Missing description must not display an empty information card.');
        }

        $fixture->rankingPresentation['hasRounds'] = true;
        $fixture->project->projectinfo = '<p>Season information &amp; regulations.</p>';
        $fixture->layouts = [];
        $html = $fixture->render($root);
        if (!str_contains($html, 'COM_SPORTSMANAGEMENT_RANKING_PROJECTINFO')
            || !str_contains($html, $fixture->project->projectinfo)
            || substr_count($html, 'ranking-projectinfo') !== 1
            || strpos($html, 'fixture-legend') >= strpos($html, 'ranking-projectinfo')
            || strpos($html, 'ranking-projectinfo') >= strpos($html, 'fixture-matrix')) {
            throw new RuntimeException('Project information must appear once after the ranking legend and before the matrix.');
        }
        $fixture->params->values['what_to_show_first'] = 1;
        $fixture->layouts = [];
        $html = $fixture->render($root);
        if ($fixture->layouts !== ['projectnavigation', 'matrix', 'ranking', 'projectinfo']
            || strpos($html, 'fixture-legend') >= strpos($html, 'ranking-projectinfo')) {
            throw new RuntimeException('Matrix-first ordering displaced project information.');
        }
        $fixture->params->values['show_projectinfo'] = 0;
        if (str_contains($fixture->render($root), 'ranking-projectinfo')) {
            throw new RuntimeException('Menu option failed to hide project information.');
        }
        $fixture->config['show_projectinfo'] = 1;
        if (!str_contains($fixture->renderPartial('ranking'), $fixture->project->projectinfo)) {
            throw new RuntimeException('Standalone ranking project information changed.');
        }
        $fixture->config['show_projectinfo'] = 0;
        if ($fixture->renderPartial('ranking') !== '') {
            throw new RuntimeException('Standalone ranking visibility setting changed.');
        }
        $fixture->params->values['show_projectinfo'] = 1;
        foreach (['', '  ', ['invalid']] as $invalid) {
            $fixture->project->projectinfo = $invalid;
            if (str_contains($fixture->render($root), 'ranking-projectinfo')) {
                throw new RuntimeException('Empty or malformed project information displayed.');
            }
        }
        if (\Joomla\CMS\HTML\HTMLHelper::$prepared !== array_fill(0, 3, '<p>Season information &amp; regulations.</p>')) {
            throw new RuntimeException('Project information must pass through Joomla content.prepare only when visible.');
        }

        $fixture->app->postValue = '1';
        foreach ([true, false] as $guest) {
            $fixture->app->identity->guest = $guest;
            $fixture->config = ['show_button_download_mediawiki' => 1];
            try {
                $fixture->render($root);
                throw new RuntimeException('Untrusted wiki POST accepted.');
            } catch (RuntimeException $error) {
                if ($error->getCode() !== 403) { throw $error; }
            }
        }
    } finally {
        restore_error_handler();
    }

    echo "65 layout bridges and the protected ranking matrix rendering passed.\n";
}
