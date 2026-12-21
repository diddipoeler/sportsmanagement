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
namespace Joomla\CMS\Session {
    class Session {
        public static bool $valid = false;
        public static function checkToken(string $type): bool { return $type === 'post' && self::$valid; }
    }
}
namespace {
    define('_JEXEC', 1);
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

    if ($count !== 64) {
        throw new RuntimeException('Unexpected competition layout coverage: ' . $count);
    }

    $form = file_get_contents($root . '/site/tmpl/results/form.php');
    $view = file_get_contents($root . '/site/src/View/Results/HtmlView.php');
    if (!str_contains($form, 'data-jsm-results-editor') || !str_contains($form, 'data-jsm-results-select-all')
        || str_contains($form, '<script>') || !str_contains($view, 'assets/js/results-editor.js')
        || !str_contains($view, "if (!\$wa->assetExists('script', \$editorAsset))")) {
        throw new RuntimeException('Results editor must use the native Web Asset Manager.');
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
                public function get(string $key, mixed $default): mixed { return $default; }
            };
        }
        public function loadTemplate(string $name): string {
            $this->layouts[] = $name;
            return '';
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
        if (!str_contains($html, '&lt;League&gt;') || $fixture->layouts !== ['projectnavigation', 'ranking', 'matrix']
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
        if ($fixture->layouts !== ['projectnavigation', 'ranking']) {
            throw new RuntimeException('Roundless competition must not render a matrix.');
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

    echo "64 layout bridges and the protected ranking matrix rendering passed.\n";
}
