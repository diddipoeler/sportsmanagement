<?php
/**
 * Isolated rendering test for the match report main layout.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);

namespace Joomla\CMS {
    final class Factory {
        public static function getApplication() {
            return new class {
                public function getTemplate(): string { return 'cassiopeia'; }
            };
        }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        public static function _(...$args): void {}
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace {
    define('_JEXEC', 1);
    define('JPATH_SITE', dirname(__DIR__) . '/site');
    error_reporting(E_ALL);
    set_error_handler(static function ($severity, $message, $file, $line): bool {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    final class ReportFixture {
        public ?object $match;
        public ?object $project;
        public ?object $team1;
        public ?object $team2;
        public ?object $match_article = null;
        public array $config = [];
        public array $output = [];
        public array $matchplayerpositions = [];
        public array $matchstaffpositions = [];
        public array $matchevents = [];
        public array $eventtypes = [];
        public array $stats = [];
        public array $matchcommentary = [];
        public array $matchimages = [];
        public array $layouts = [];
        public string $youtube = '';
        public bool $extended = false;
        public bool $extended2 = false;
        public string $divclasscontainer = 'container-fluid';
        public function __construct(string $sport) {
            $this->project = (object) ['sport_type_name' => $sport];
            $this->match = (object) ['summary' => 'Match summary'];
            $this->team1 = (object) ['id' => 1];
            $this->team2 = (object) ['id' => 2];
        }
        public function addTemplatePath(string $path): void {}
        public function loadTemplate(string $name): string {
            $this->layouts[] = $name;
            return '<span data-layout="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '"></span>';
        }
        public function render(): string {
            ob_start();
            try {
                require dirname(__DIR__) . '/site/tmpl/matchreport/default.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    }
    function check(bool $ok, string $message): void {
        if (!$ok) { throw new RuntimeException($message); }
    }
    foreach (['TENNIS' => 'sporttype_tennis', 'TABLETENNIS' => 'sporttype_tabletennis',
        'GOLF_BILLARD' => 'sporttype_golf_billard', 'SOCCER' => 'projectheading'] as $sport => $layout) {
        $fixture = new ReportFixture('COM_SPORTSMANAGEMENT_ST_' . $sport);
        $html = $fixture->render();
        check(substr_count($html, 'id="matchreport"') === 1, 'Missing or duplicate container: ' . $sport);
        check(substr_count($html, '<div') === substr_count($html, '</div>'), 'Unbalanced markup: ' . $sport);
        check(in_array($layout, $fixture->layouts, true), 'Sport layout missing: ' . $sport);
        check(!in_array('show_tabs', $fixture->layouts, true), 'Unexpected empty tabs');
    }
    foreach (['show_tabs', 'show_slider', 'no_tabs', 'invalid'] as $mode) {
        $fixture = new ReportFixture('SOCCER');
        $fixture->config = ['show_result_tabs' => $mode, 'show_summary' => 1, 'show_article' => 1,
            'show_youtube' => 1, 'show_pictures' => 1];
        $fixture->render();
        check($fixture->output === ['COM_SPORTSMANAGEMENT_MATCHREPORT_MATCH_SUMMARY' => 'summary'], 'Optional layout selection failed');
        $expected = in_array($mode, ['show_tabs', 'show_slider'], true) ? $mode : 'summary';
        check(in_array($expected, $fixture->layouts, true), 'Wrong presentation mode: ' . $mode);
    }
    $fixture = new ReportFixture('SOCCER');
    $fixture->team2 = null;
    check(str_contains($fixture->render(), 'alert-warning') && $fixture->layouts === [], 'Missing team guard failed');
    echo "Match report main template rendering checks passed.\n";
}
