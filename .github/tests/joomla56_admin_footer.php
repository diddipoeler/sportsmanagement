<?php
/**
 * Verify the native administrator footer without loading legacy helpers.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text {
        /** Return the untranslated key for isolated rendering. */
        public static function _(string $key): string { return $key; }
        /** Return the key and formatted value for isolated rendering. */
        public static function sprintf(string $key, mixed ...$args): string { return $key . ' ' . implode(' ', $args); }
    }
}
namespace Joomla\CMS\Uri {
    final class Uri {
        /** Simulate the Joomla administrator URI. */
        public static function base(bool $pathOnly = false): string { return '/administrator'; }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Helper\InstalledVersionHelper;

    define('_JEXEC', 1);
    $root = sys_get_temp_dir() . '/jsm-footer-' . bin2hex(random_bytes(8));
    define('JPATH_ADMINISTRATOR', $root);
    $dir = $root . '/components/com_sportsmanagement';
    mkdir($dir, 0700, true);
    $manifest = $dir . '/sportsmanagement.xml';
    require dirname(__DIR__, 2) . '/admin/src/Helper/InstalledVersionHelper.php';

    /** Assert a footer regression invariant. */
    function footerAssert(bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    }

    final class FooterViewFixture {
        /** Escape HTML output as Joomla's view would. */
        public function escape(mixed $value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        /** Render the actual shared administrator layout. */
        public function render(): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/admin/tmpl/footer/default_footer.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    }

    try {
        $view = new FooterViewFixture();
        footerAssert(!class_exists('sportsmanagementHelper', false), 'Legacy helper unexpectedly loaded');
        footerAssert(InstalledVersionHelper::getVersion() === '', 'Missing manifest must be harmless');
        footerAssert(str_contains($view->render(), 'COM_SPORTSMANAGEMENT_VERSION'), 'Missing manifest broke footer');
        copy(dirname(__DIR__, 2) . '/sportsmanagement.xml', $manifest);
        $expected = (string) simplexml_load_file($manifest)->version;
        footerAssert($expected !== '' && InstalledVersionHelper::getVersion() === $expected, 'Installed manifest version mismatch');
        footerAssert(str_contains($view->render(), $expected), 'Version missing from footer');
        file_put_contents($manifest, '<broken>');
        footerAssert(InstalledVersionHelper::getVersion() === '', 'Malformed manifest accepted');
        footerAssert(str_contains($view->render(), 'COM_SPORTSMANAGEMENT_VERSION'), 'Malformed manifest broke footer');
        file_put_contents($manifest, '<extension type="component"><element>com_sportsmanagement</element><version>&lt;script&gt;</version></extension>');
        footerAssert(InstalledVersionHelper::getVersion() === '', 'Unsafe version accepted');
        footerAssert(!class_exists('sportsmanagementHelper', false), 'Footer loaded legacy helper');
    } finally {
        if (is_file($manifest)) { unlink($manifest); }
        rmdir($dir);
        rmdir($root . '/components');
        rmdir($root);
    }
    echo "Administrator footer renders without legacy helper.\n";
}
