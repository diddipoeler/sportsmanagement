<?php
/**
 * Verify direct edit links in the native projectteams list layout.
 *
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Component {
    final class ComponentHelper
    {
        /** Supply fixture component parameters. */
        public static function getParams($component): object
        {
            return new class {
                /** Return the default parameter value. */
                public function get($name, $default = null) { return $default; }
            };
        }
    }
}

namespace Joomla\CMS\HTML {
    final class HTMLHelper
    {
        /** Supply the option objects or stub markup requested by the layout. */
        public static function _($name, ...$args)
        {
            return $name === 'select.option' ? (object) ['value' => $args[0], 'text' => $args[1]] : '';
        }
    }
}

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Return the language key. */
        public static function _($key): string { return $key; }
        /** Return the language key and formatted arguments. */
        public static function sprintf($key, ...$args): string { return $key . implode(' ', $args); }
    }
}

namespace Joomla\CMS\Router {
    final class Route
    {
        /** Reproduce the escaped Joomla administrator route. */
        public static function _($url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
    }
}

namespace Diddipoeler\Component\SportsManagement\Administrator\Helper {
    final class ClubCrestHelper
    {
        /** Supply the fixture crest URL. */
        public static function url($club): string { return ''; }
    }
}

namespace {
    define('_JEXEC', 1);

    final class ProjectTeamsEditLinkFixture
    {
        public int $project_id = 17;
        public int $season_id = 23;
        public bool $individualProject;
        public object $user;
        public object $state;
        public object $project;
        public object $model;
        public array $items;
        public array $divisionOptions = [];
        public array $quickAddTeams = [];
        public array $projectsbyleagueseason = [];
        public array $countryPresentation = [];
        public $filterForm = null;
        public $pagination = null;
        public string $assignModal = '';
        public string $changeTeamsModal = '';

        /** Construct an isolated fixture with distinct club, team and assignment IDs. */
        public function __construct(bool $allowed, int $checkedOut, bool $individual = false)
        {
            $this->individualProject = $individual;
            $this->user = new class($allowed) {
                public int $id = 5;
                /** Store the fixture permission. */
                public function __construct(private bool $allowed) {}
                /** Authorise exactly the component edit permission. */
                public function authorise($action, $asset): bool
                {
                    return $this->allowed && $action === 'core.edit' && $asset === 'com_sportsmanagement';
                }
            };
            $this->state = new class {
                /** Supply the default list state. */
                public function get($name, $default = null) { return $default; }
            };
            $this->project = (object) ['project_type' => 'SIMPLE_LEAGUE', 'name' => 'Fixture'];
            $this->model = new class {
                /** Provide the fixture match count. */
                public function getMatchesCount($pid, $id): int { return 0; }
            };
            $this->items = [(object) [
                'id' => 42, 'club_id' => 500, 'team_id' => 600, 'season_team_id' => 700,
                'checked_out' => $checkedOut, 'name' => 'Team & Test', 'clubname' => 'Club <Test>',
                'playercount' => 0, 'staffcount' => 0, 'published' => 1,
            ]];
        }

        /** Escape all visible names consistently with the native view. */
        public function escape($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

        /** Render the actual production layout. */
        public function render(): string
        {
            ob_start();
            require dirname(__DIR__, 2) . '/admin/tmpl/projectteams/default.php';
            return (string) ob_get_clean();
        }
    }

    $url = 'index.php?option=com_sportsmanagement&amp;task=projectteam.edit&amp;id=42&amp;pid=17';
    foreach ([[true, 0, false, 2], [true, 5, false, 2], [true, 9, false, 0], [false, 0, false, 0], [true, 0, true, 0]] as [$allowed, $lockedBy, $individual, $expected]) {
        $html = (new ProjectTeamsEditLinkFixture($allowed, $lockedBy, $individual))->render();
        if (substr_count($html, 'href="' . $url . '"') !== $expected
            || substr_count($html, 'task=projectteam.edit') !== $expected) {
            throw new \RuntimeException('Incorrect direct edit link count for ' . json_encode([$allowed, $lockedBy, $individual]));
        }
        if (!str_contains($html, 'Team &amp; Test') || (!$individual && !str_contains($html, 'Club &lt;Test&gt;'))) {
            throw new \RuntimeException('Visible project-team or club names not safely rendered.');
        }
    }
    echo "Project-team and club edit links use the assignment ID; edit ACL and checkout respected.\n";
}
