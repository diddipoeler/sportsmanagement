<?php
/** Native administrator crest regression test.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Return the fixture site URL. @return string */
        public static function root(): string { return 'https://example.test/sub/'; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        public static function _(string $key, mixed ...$args): string { return ''; }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Router {
    final class Route {
        public static function _(string $url): string { return $url; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\ClubCrestHelper;
    define('_JEXEC', 1);
    $root = sys_get_temp_dir() . '/jsm-crest-' . bin2hex(random_bytes(8));
    mkdir($root);
    define('JPATH_ROOT', $root);
    require dirname(__DIR__, 2) . '/admin/src/Helper/ClubCrestHelper.php';
    $files = ['small crest.png', 'middle.png', 'large.png', 'placeholder.png'];
    try {
        foreach ($files as $file) {
            file_put_contents($root . '/' . $file, 'fixture');
        }
        $cases = [
            [(object) ['logo_small' => 'small crest.png', 'logo_big' => 'large.png'], 'small%20crest.png'],
            [(object) ['logo_small' => 'missing.png', 'logo_middle' => 'middle.png'], 'middle.png'],
            [(object) ['logo_small' => 'placeholder.png', 'logo_big' => 'large.png'], 'large.png'],
            [(object) ['logo_small' => 'https://example.test/logo.png'], ''],
            [(object) ['logo_small' => '../large.png'], ''],
            [(object) ['logo_small' => './large.png'], ''],
            [(object) ['logo_small' => 'missing.png'], ''],
            [(object) [], ''],
        ];
        foreach ($cases as $index => [$club, $expected]) {
            $expected = $expected === '' ? '' : 'https://example.test/sub/' . $expected;
            if (ClubCrestHelper::url($club) !== $expected) {
                throw new \RuntimeException('Crest case failed: ' . $index);
            }
        }
        // Render the actual clubs table, including an unknown and an unsafe year.
        $view = new class {
            public array $items = [];
            public array $teamsByClub = [];
            public array $countryPresentation = [];
            public object $state;
            public function render(): string {
                ob_start();
                require dirname(__DIR__, 2) . '/admin/tmpl/clubs/default_data.php';
                return (string) ob_get_clean();
            }
        };
        $view->state = new class {
            public function get(string $key, mixed $default = null): mixed {
                return ['list.ordering' => 'a.founded_year', 'list.direction' => 'ASC'][$key] ?? $default;
            }
        };
        $base = ['name' => 'Club', 'country' => 'DEU', 'zipcode' => '', 'location' => '', 'published' => 1];
        foreach (['1909', null, '0000', '<x>'] as $index => $year) {
            $view->items[] = (object) ($base + ['id' => $index + 1, 'founded_year' => $year]);
        }
        $html = $view->render();
        if (!str_contains($html, 'COM_SPORTSMANAGEMENT_ADMIN_CLUB_FOUNDED_YEAR')
            || !str_contains($html, 'aria-sort="ascending"')
            || !str_contains($html, '>1909</td>')
            || substr_count($html, '>–</td>') !== 2
            || !str_contains($html, '>&lt;x&gt;</td>')) {
            throw new \RuntimeException('Club list founding year rendering failed.');
        }
        $view->items = [];
        if (!str_contains($view->render(), 'colspan="7"')) {
            throw new \RuntimeException('Club list empty-row column count is incorrect.');
        }
        echo "Native crest resolution and founding year table checks passed.\n";
    } finally {
        foreach ($files as $file) {
            unlink($root . '/' . $file);
        }
        rmdir($root);
    }
}
