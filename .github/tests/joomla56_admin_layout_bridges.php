<?php
/**
 * Verify administrator layout delegation and self-contained native partials.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\HTML {
    class HTMLHelper {
        public static array $calls = [];
        public static function _(string $name, ...$args): string {
            self::$calls[] = [$name, $args];
            return '';
        }
    }
}

namespace Joomla\CMS\Language {
    class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Router {
    class Route {
        public static function _(string $url): string { return $url; }
    }
}

namespace {
    use Joomla\CMS\HTML\HTMLHelper;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    $count = 0;
    $aliases = [
        // The historical detail subform is not the same as the full editor fieldset.
        'match/edit_matchdetails.php' => 'match/edit_matchdetails_legacy.php',
    ];

    foreach (glob($root . '/admin/views/*/tmpl/*.php') as $old) {
        $view = basename(dirname($old, 2));
        $name = $view . '/' . basename($old);
        $relative = 'tmpl/' . ($aliases[$name] ?? $name);
        $native = $root . '/admin/' . $relative;
        if (!is_file($native) || !str_contains(file_get_contents($native), '_JEXEC')) {
            throw new RuntimeException('Missing or unguarded native target: ' . $relative);
        }
        $code = '';
        foreach (token_get_all(file_get_contents($old)) as $token) {
            if (is_array($token)) {
                if (!in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $code .= $token[1];
                }
            } else {
                $code .= $token;
            }
        }
        $expected = "\\defined('_JEXEC')ordie;requireJPATH_ADMINISTRATOR.'/components/com_sportsmanagement/"
            . $relative . "';";
        if ($code !== $expected) {
            throw new RuntimeException('Nondelegating administrator layout: ' . $old);
        }
        ++$count;
    }
    if (is_file($root . '/admin/views/jlxmlimports/tmpl/form.php')
        || !is_file($root . '/admin/tmpl/jlxmlimports/form.php')) {
        throw new RuntimeException('Retired XML import layout must resolve to its native file.');
    }
    if ($count !== 81) {
        throw new RuntimeException('Unexpected administrator layout count: ' . $count);
    }

    // Exercise native data layouts directly rather than supplying hidden
    // variables from a legacy wrapper or an enclosing list template.
    $view = new class {
        public array $items = [];
        public array $contextParams = [];
        public int $personType = 1;
        public object $state;
        public object $form;
        public object $item;
        public string $tmpl = 'component';
        public array $oldMatchOptions = [];
        public array $newMatchOptions = [];
        public function __construct() {
            $this->state = new class {
                public function get(string $key, mixed $default): mixed {
                    return match ($key) {
                        'list.ordering' => 'test.sort',
                        'list.direction' => 'DESC',
                        default => $default,
                    };
                }
            };
            $this->item = (object) ['id' => 12, 'old_match_id' => 42, 'new_match_id' => 0];
            $this->form = new class {
                public function renderFieldset(string $name): string {
                    if ($name !== 'matchalternativ') {
                        throw new RuntimeException('Unexpected decision fieldset.');
                    }
                    return '<div data-showon="fixture"><input name="fixture"></div>';
                }
                public function getFieldset(string $name): array {
                    return [(object) ['type' => 'text', 'label' => '<label>fixture</label>', 'input' => '<input name="fixture">']];
                }
            };
        }
        public function getCurrentUser(): object {
            return new class {
                public function authorise(string $action, string $asset): bool { return false; }
            };
        }
        public function escape(mixed $value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        }
        public function render(string $file): string {
            ob_start();
            try {
                require $file;
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    };

    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    foreach (['eventtypes', 'extrafields', 'clubnames', 'positions', 'playgrounds',
        'seasons', 'rosterpositions', 'sportstypes', 'teams', 'leagues', 'teamplayers'] as $name) {
        HTMLHelper::$calls = [];
        $out = $view->render($root . '/admin/tmpl/' . $name . '/default_data.php');
        $sorts = array_values(array_filter(HTMLHelper::$calls, static fn (array $call): bool => $call[0] === 'searchtools.sort'));
        if ($sorts === [] || !str_contains($out, '<table')) {
            throw new RuntimeException('Missing direct list presentation: ' . $name);
        }
        foreach ($sorts as [, $args]) {
            if (($args[2] ?? null) !== 'DESC' || ($args[3] ?? null) !== 'test.sort') {
                throw new RuntimeException('Direct list lost active sorting: ' . $name);
            }
        }
    }

    foreach (['edit_matchpreview', 'edit_matchreport', 'edit_altdecision', 'edit_matchdetails'] as $name) {
        $out = $view->render($root . '/admin/tmpl/match/' . $name . '.php');
        if (!str_contains($out, '<input name="fixture">')) {
            throw new RuntimeException('Native match partial lost prepared form fields: ' . $name);
        }
    }
    $decision = $view->render($root . '/admin/tmpl/match/edit_altdecision.php');
    if (!str_contains($decision, 'data-showon="fixture"')) {
        throw new RuntimeException('Decision partial bypassed Joomla fieldset rendering.');
    }
    $relation = $view->render($root . '/admin/tmpl/match/edit_matchrelation.php');
    if (!str_contains($relation, 'jform[old_match_id]') || !str_contains($relation, 'id=42')) {
        throw new RuntimeException('Native match relation lost its prepared identifiers.');
    }

    restore_error_handler();
    echo "All {$count} administrator PHP layout entries delegate to native layouts; direct list and match rendering OK.\n";
}
