<?php
/**
 * Verify the native Joomla 5/6 description partials and content preparation.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    /** Translation double to verify labels and escape handling. */
    final class Text
    {
        /** Return the requested language key for an inspectable fixture. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\CMS\HTML {
    /** Isolated Joomla content preparation command with an inspectable call log. */
    final class HTMLHelper
    {
        public static array $calls = [];

        /** Capture one content preparation and emulate a content plugin replacement. */
        public static function _(string $key, string $text): string
        {
            if ($key !== 'content.prepare') {
                throw new \RuntimeException('Unexpected HTML helper command.');
            }
            self::$calls[] = $text;
            return str_replace('{fixture}', '<strong>plugin output</strong>', $text);
        }
    }
}

namespace {
    use Joomla\CMS\HTML\HTMLHelper;
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Helper/DescriptionPresentationHelper.php';

    /** Fail with the violated fixture contract rather than hiding rendering errors. */
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $view = new class {
        public ?object $teamPlayer = null;
        public ?object $person = null;
        public ?object $inprojectinfo = null;
        public ?object $referee = null;
        public ?object $projectteam = null;
        public ?object $team = null;
        public ?object $project = null;
        public ?object $playground = null;
        public string $divclassrow = 'row" data-unwanted="value';
        public array $notes = ['preexisting note'];

        /** Render one actual native layout with this independent fixture context. */
        public function render(string $view): string
        {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/site/tmpl/' . $view . '/default_description.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    };

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });

    try {
        foreach (['player','staff','referee','roster','teaminfo','playground'] as $name) {
            check($view->render($name) === '', 'Missing description rendered a section: ' . $name);
        }
        check(HTMLHelper::$calls === [], 'Content plugins must not run for empty descriptions.');

        $view->person = (object) ['notes' => 'Personal {fixture}'];
        $view->teamPlayer = (object) ['notes' => '<p>Project note</p>'];
        $html = $view->render('player');
        check(str_contains($html, '<p>Project note</p><br />Personal <strong>plugin output</strong>'), 'Player notes not combined in historical order.');
        check(str_contains($html,'id="defaultplayerdescription"') && !str_contains($html,'data-unwanted="'), 'Player anchor or escaped class changed.');

        $view->inprojectinfo = (object) ['notes'=>'Staff project note'];
        check(str_contains($view->render('staff'),'Staff project note') && !str_contains($view->render('staff'),'Personal'), 'Staff project note must take precedence.');
        $view->inprojectinfo->notes = ['malformed'];
        check(str_contains($view->render('staff'),'Personal'), 'Invalid staff note must fall back to person data.');

        $view->referee = (object) ['prnotes'=>'Referee project note','notes'=>'Master referee note'];
        check(str_contains($view->render('referee'),'Referee project note'), 'Referee project note missing.');
        unset($view->referee->prnotes);
        check(str_contains($view->render('referee'),'Master referee note'), 'Referee fallback missing.');

        $view->projectteam = (object) ['notes'=>'<em>Roster notes</em>'];
        $html = $view->render('roster');
        check(str_contains($html,'<em>Roster notes</em>') && !str_contains($html,'<table'), 'Roster notes should use semantic content rather than layout tables.');
        $view->projectteam->notes = ' ';
        check($view->render('roster') === '', 'Whitespace-only note rendered a heading.');

        $view->playground = (object) ['notes'=>'<p>Venue notes</p>'];
        check(str_contains($view->render('playground'),'COM_SPORTSMANAGEMENT_PLAYGROUND_NOTES'), 'Venue title missing.');

        $view->project = (object) ['id'=>1];
        $view->team = (object) ['projectteamnotes'=>'Project team note','teamnotes'=>'Team master note'];
        $html = $view->render('teaminfo');
        check(strpos($html,'Project team note') < strpos($html,'Team master note'), 'Team descriptions are not in historical order.');
        check(str_contains($html,'COM_SPORTSMANAGEMENT_TEAMINFO_PROJECT_DESCRIPTION') && str_contains($html,'COM_SPORTSMANAGEMENT_TEAMINFO_MASTER_DESCRIPTION'), 'Team headings are not translated.');
        check($view->notes === ['preexisting note'], 'Description layout mutated unrelated view notes.');
        $view->team->projectteamnotes = null;
        check(!str_contains($view->render('teaminfo'),'id="team_description"'), 'Missing project-team description must not display an empty section.');
        $view->project = null;
        check($view->render('teaminfo') === '', 'No team description should render without a valid project.');
    } finally {
        restore_error_handler();
    }

    echo "Six native description layouts, fallback order, content plugins and safe empty rendering passed.\n";
}
