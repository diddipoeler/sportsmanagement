<?php
/**
 * Native all-time roster layout selection regression.
 *
 * @version 5.6.0
 * @author diddipoeler, jst71
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Return the fixture language key. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    final class RosteralltimeModel
    {
        public static array $_tips = [];
        public static array $_warnings = [];
        public static array $_notes = [];

        /** Return empty fixture state or the specified default. */
        public function getState($key = null, $default = null) { return $default; }
        /** Return an empty list of players. */
        public function getItems(): array { return []; }
        /** Return the minimal pagination fixture. */
        public function getPagination(): object {
            return new class {
                /** Supply the expected limit box. */
                public function getLimitBox(): string { return ''; }
            };
        }
        /** Return an empty position list. */
        public function getPlayerPosition(int $sportTypeId): array { return []; }
        /** Return an empty statistic type list. */
        public function getPositionEventTypes(): array { return []; }
        /** Return an empty all-time roster. */
        public function getTeamPlayers($type, $eventTypes, $items): array { return []; }
        /** Return the fixture team. */
        public function getTeam(): object { return (object) ['name' => 'Fixture team']; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\View {
    abstract class SportsManagementProjectHtmlView
    {
        public array $config = [];
        public object $project;
        public array $tips = [];
        public array $warnings = [];
        public array $notes = [];
        public string $headertitle = '';

        /** Provide the isolated native model. */
        public function getModel(): \Diddipoeler\Component\SportsManagement\Site\Model\RosteralltimeModel {
            return new \Diddipoeler\Component\SportsManagement\Site\Model\RosteralltimeModel();
        }

        /** Provide a non-HTML document so the view skips web assets. */
        public function getDocument(): object {
            return new class {
                /** Accept the page title. */
                public function setTitle(string $title): void {}
            };
        }

        /** Run the actual view preparation against the supplied configuration. */
        public function prepareFixture(array $config): array {
            $this->config = $config;
            $this->project = (object) ['sports_type_id' => 1];
            $this->prepareView();

            return $this->config;
        }
    }
}

namespace {
    \define('_JEXEC', 1);

    $root = \dirname(__DIR__, 2);
    require $root . '/site/src/View/Rosteralltime/HtmlView.php';
    $view = new \Diddipoeler\Component\SportsManagement\Site\View\Rosteralltime\HtmlView();
    $cases = [
        [[], 'players_tab'],
        [['show_rosteralllayout' => null], 'players_tab'],
        [['show_rosteralllayout' => ''], 'players_tab'],
        [['show_rosteralllayout' => 'unknown'], 'players_tab'],
        [['show_rosteralllayout' => '../default'], 'players_tab'],
        [['show_rosteralllayout' => ['players']], 'players_tab'],
        [['show_rosteralllayout' => 0], 'players_tab'],
        [['show_rosteralllayout' => 'players'], 'players'],
        [['show_rosteralllayout' => 'players_tab'], 'players_tab'],
    ];

    foreach ($cases as [$config, $expected]) {
        $result = $view->prepareFixture($config);
        if ($result['show_rosteralllayout'] !== $expected
            || !is_file($root . '/site/tmpl/rosteralltime/default_' . $result['show_rosteralllayout'] . '.php')) {
            throw new \RuntimeException('Roster layout selection failed: ' . json_encode($config));
        }
    }

    $xml = file_get_contents($root . '/site/settings/default/rosteralltime.xml');
    if (!preg_match('/<field\s+name="show_rosteralllayout"[^>]*\bdefault="players_tab"/', $xml)) {
        throw new \RuntimeException('Roster XML and native fallback are inconsistent');
    }

    echo "Native roster layout defaults and explicit choices pass.\n";
}
