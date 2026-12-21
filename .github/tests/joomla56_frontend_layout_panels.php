<?php
/**
 * Verify shared frontend panel dispatch, ordering and accessibility contracts.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Return the fixture language key without a Joomla application. */
        public static function _(string $key): string { return $key; }
    }
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\LayoutPanelHelper;

    define('_JEXEC', 1);
    define('COM_SPORTSMANAGEMENT_SHOW_DEBUG_INFO', false);
    require dirname(__DIR__, 2) . '/site/src/Helper/LayoutPanelHelper.php';

    /** Report an exact violated native layout contract. */
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    $view = new class {
        public array $output = [];
        public array $config = [];
        public array $loaded = [];
        public mixed $divclassrow = 'row" data-unwanted="value';
        public mixed $divclasscontainer = 'container-fluid';
        public object $person;
        public bool $hasExtendedData = true;
        public bool $hasStatus = true;
        public bool $hasDescription = true;
        public array $games = [1];
        public array $historyPlayer = [1];
        public array $historyPlayerStaff = [1];

        /** Load a real display-mode layout or return a marker for a data partial. */
        public function loadTemplate(string $name): string
        {
            $this->loaded[] = $name;
            if (in_array($name, ['no_tabs', 'show_tabs', 'show_slider'], true)) {
                return $this->render('globalviews/default_' . $name . '.php');
            }
            return '<span>' . $this->escape($name) . '</span>';
        }

        /** Simulate the native view escaping for the player entry layout. */
        public function escape(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        /** Render an actual native template while maintaining an isolated buffer. */
        public function render(string $path): string
        {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/site/tmpl/' . $path;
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
        foreach (['no_tabs','show_tabs','show_slider'] as $mode) {
            check(LayoutPanelHelper::layout($mode) === $mode, 'Valid mode changed.');
        }
        foreach (['../admin','description',null,[],123] as $mode) {
            check(LayoutPanelHelper::layout($mode) === 'no_tabs', 'Invalid display mode not rejected.');
        }

        $view->output = [
            'First label' => 'description',
            ['template'=>'history','text'=>'<History>'],
            ['template'=>'history','text'=>'<History>'],
            'bad path'=>'../secret',
            'bad type'=>['template'=>['nested']],
            'bad label'=>['template'=>'private','text'=>[]],
            'blank'=>'',
        ];
        $view->config['extended_cols'] = 999;
        foreach (['no_tabs','show_tabs','show_slider'] as $mode) {
            $view->loaded = [];
            $html = $view->render('globalviews/default_' . $mode . '.php');
            check($view->loaded === ['description','history','history'],'Panel validation or ordering changed: ' . $mode);
            check(!str_contains($html,'data-unwanted="'),'Class attribute was not escaped.');
            if ($mode === 'no_tabs') {
                check(str_contains($html,'col-12'),'Plain layout did not constrain width.');
            } else {
                check(str_contains($html,'&lt;History&gt;'),'Panel label was not escaped.');
                preg_match_all('/\sid="([^"]+)"/',$html,$matches);
                check(count($matches[1]) === count(array_unique($matches[1])),'Duplicate tab or accordion ID.');
            }
        }

        $view->person = (object) ['id'=>1];
        $view->config = [
            'show_extra_fields'=>1,'show_extended'=>1,'show_plstatus'=>1,'show_description'=>1,
            'show_gameshistory'=>1,'show_plstats'=>1,'show_plcareer'=>1,'show_stcareer'=>1,
            'show_order_description'=>-1,'show_order_stcareer'=>5,'show_players_layout'=>'../invalid',
        ];
        $view->loaded = [];
        $view->render('player/default.php');
        check($view->loaded === [
            'projectheading','info','no_tabs','description','extrafields','extended','status',
            'gameshistory','playerstats','playercareer','playerstaffcareer','jsminfo',
        ],'Equal player sort positions lost sections or the fallback layout was not used.');
        check(count($view->output) === 8,'All eight enabled player sections must survive ordering.');
        $view->config['show_players_layout'] = 'show_tabs';
        $view->loaded = [];
        $html = $view->render('player/default.php');
        check(str_contains($html,'role="tablist"') && count($view->output) === 8,'Tabbed player output lost sections.');

        $view->output = [];
        $view->loaded = [];
        $view->divclassrow = ['invalid'];
        $view->render('globalviews/default_no_tabs.php');
        check($view->loaded === [],'Empty panel collection loaded a template.');
    } finally {
        restore_error_handler();
    }

    echo "Native panel normalization, validated layout modes and eight stable player sections passed.\n";
}
