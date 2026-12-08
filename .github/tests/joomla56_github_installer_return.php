<?php
/**
 * Render the GitHub folder installer and verify its local return destination.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Diddipoeler\Component\SportsManagement\Administrator\Service {
    final class SportsManagementAdministratorApplicationResolver
    {
        public static object $app;
        /** Return the isolated administrator fixture for rendering the update form. */
        public static function resolve(): object { return self::$app; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Render the fixture CSRF input without needing a Joomla session. */
        public static function _(string $key): string { return '<input type="hidden" name="fixture_token" value="1">'; }
    }
}
namespace Joomla\CMS\Language {
    final class Text {
        /** Preserve the original language key in validation exceptions. */
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\Router {
    final class Route {
        /** Reproduce the escaped internal Joomla administrator form action. */
        public static function _(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
    }
}
namespace {
    use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver as Resolver;
    define('_JEXEC', 1);
    $tmp = realpath(sys_get_temp_dir());
    $stage = $tmp . '/jsm-github-' . bin2hex(random_bytes(16));
    $directory = $stage . '/sportsmanagement-joomla5-6';
    mkdir($directory, 0700, true);
    file_put_contents($directory . '/sportsmanagement.xml', '<extension/>');
    Resolver::$app = new class($tmp, $directory) {
        public bool $allowed = true;
        public function __construct(private string $tmp, private string $directory) {}
        /** Return an authenticated fixture with configurable component administration permission. */
        public function getIdentity(): object {
            return new class($this->allowed) {
                public int $id = 1;
                public function __construct(private bool $allowed) {}
                /** Authorize only the expected component administrator permission. */
                public function authorise(string $action, string $asset): bool {
                    return $this->allowed && $action === 'core.admin' && $asset === 'com_sportsmanagement';
                }
            };
        }
        /** Return the fixture itself as the document and asset manager facade. */
        public function getDocument(): object { return $this; }
        /** Return the fixture asset manager without touching actual web assets. */
        public function getWebAssetManager(): object { return $this; }
        /** Accept registration of the native Joomla folder installer script. */
        public function registerAndUseScript(...$args): object { return $this; }
        /** Return the canonical test temporary directory. */
        public function get(string $key): string { return $this->tmp; }
        /** Supply the staged archive directory from the simulated session. */
        public function getUserState(string $key, mixed $default = null): mixed { return $this->directory; }
        /** Clear a rejected staging directory without modifying other session data. */
        public function setUserState(string $key, mixed $value): void { $this->directory = (string) $value; }
    };
    $file = dirname(__DIR__, 2) . '/admin/assets/updates/jsm_update_github.php';
    try {
        ob_start();
        try { include $file; } finally { $html = ob_get_clean(); }
        if (!preg_match('/name="return" value="([^"]+)"/', $html, $match)
            || base64_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true) !== 'index.php?option=com_sportsmanagement&view=cpanel') {
            throw new RuntimeException('Missing or incorrect internal JSM installer return URL.');
        }
        foreach (['name="task" value="install.install"', 'name="installtype" value="folder"', 'name="fixture_token" value="1"', 'option=com_installer&amp;view=install'] as $required) {
            if (!str_contains($html, $required)) { throw new RuntimeException('Missing installer form contract: ' . $required); }
        }
        Resolver::$app->allowed = false;
        ob_start();
        try {
            include $file;
            throw new RuntimeException('Unauthorized installer form was rendered.');
        } catch (RuntimeException $e) {
            if ($e->getCode() !== 403) { throw $e; }
        } finally { ob_end_clean(); }
        echo "GitHub installer return form and ACL regression passed.\n";
    } finally {
        unlink($directory . '/sportsmanagement.xml');
        rmdir($directory);
        rmdir($stage);
    }
}
