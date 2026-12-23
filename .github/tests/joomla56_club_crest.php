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
        echo "Native crest resolution: 8 cases passed.\n";
    } finally {
        foreach ($files as $file) {
            unlink($root . '/' . $file);
        }
        rmdir($root);
    }
}
