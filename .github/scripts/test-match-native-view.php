<?php
/**
 * Check native match report preparation and prevent premature public activation.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Dispatcher {
    class ComponentDispatcher {}
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Return the requested language key in the isolated view fixture. */
        public static function _($key) { return $key; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\View {
    abstract class SportsManagementProjectHtmlView {
        public $input;
        public ?object $project = null;
        public array $config = [];
        public string $headertitle = '';
        public $fixture;
        public $document;
        /** Return the assigned native model fixture for view preparation. */
        public function getModel() { return $this->fixture; }
        /** Return the active document fixture for title updates. */
        public function getDocument() { return $this->document; }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    final class MatchreportModel {
        public array $calls = [];
        /** Supply the selected fixture identifier to the shared service. */
        public function getMatchId(): int { return 42; }
        /** Capture optional report data calls and supply representative values. */
        public function __call($name, $args) {
            $this->calls[] = [$name, $args];
            return match ($name) {
                'getMatchData' => (object) ['id' => 42, 'projectteam1_id' => 1, 'projectteam2_id' => 2],
                'getProjectTeamById' => (object) ['name' => 'Team ' . $args[0], 'club_id' => $args[0]],
                'getClubinfo', 'getMatchArticle', 'getRound', 'getPlayground' => null,
                'getMatchPictures' => ['picture.png'],
                default => [],
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Helper {
    final class ExtendedFormHelper {
        /** Simulate an absent optional extended form without Joomla startup. */
        public static function load($data, $name) { return false; }
    }
}
namespace {
    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    foreach (['Service/MatchReportDataService.php', 'Service/MatchReportExtendedService.php',
        'View/Matchreport/MatchReportPresentationTrait.php', 'View/Matchreport/HtmlView.php',
        'Dispatcher/Dispatcher.php'] as $file) {
        require $root . '/site/src/' . $file;
    }
    $view = new \Diddipoeler\Component\SportsManagement\Site\View\Matchreport\HtmlView();
    $model = new \Diddipoeler\Component\SportsManagement\Site\Model\MatchreportModel();
    $view->fixture = $model;
    $view->input = new \stdClass();
    $view->document = new class {
        public string $title = '';
        /** Record the title passed to the non-HTML document fixture. */
        public function setTitle($title) { $this->title = $title; }
    };
    $prepare = new ReflectionMethod($view, 'prepareView');
    $prepare->invoke($view);
    if ($view->match !== null || $model->calls !== [] || $view->jinput !== $view->input) {
        throw new RuntimeException('Missing project must not load match data.');
    }
    $view->project = (object) ['id' => 4];
    $view->config = ['show_pictures' => 1];
    $prepare->invoke($view);
    if ($view->match->id !== 42 || $view->team1->name !== 'Team 1'
        || $view->team2->name !== 'Team 2' || $view->formation1 !== '4231'
        || $view->matchimages !== ['picture.png'] || $view->document->title !== $view->headertitle
        || !str_contains($view->headertitle, 'Team 1') || !str_contains($view->headertitle, 'Team 2')) {
        throw new RuntimeException('Unexpected native view data preparation.');
    }
    $dispatcher = new \Diddipoeler\Component\SportsManagement\Site\Dispatcher\Dispatcher();
    $selector = new ReflectionMethod($dispatcher, 'isModernDisplayRequest');
    if ($selector->invoke($dispatcher, 'display', 'matchreport', '', 'default', 'html') !== false) {
        throw new RuntimeException('Native match report was activated prematurely.');
    }
    echo "Native match report preparation and dispatcher guard passed.\n";
}
