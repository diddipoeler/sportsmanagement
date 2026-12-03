<?php
/**
 * Session-owned temporary XML import files for Joomla 5 and 6.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Isolate staged XML files by an opaque, server-generated session identifier. */
final class XmlImportStagingFile
{
    private const STATE = 'com_sportsmanagement.xmlImportFile';
    private const MAX_BYTES = 25 * 1024 * 1024;
    private const MAX_AGE_SECONDS = 48 * 60 * 60;
    private const MAX_PURGE_FILES = 50;

    /**
     * Allocate an exclusive, private file in the Joomla temporary directory.
     * Reclaim expired staging files first. The random name contains no request
     * or user-controlled path segments.
     * @return string Absolute reserved file path.
     * @throws \RuntimeException When the private file cannot be allocated.
     */
    public static function allocate(): string
    {
        self::purgeExpired();
        $path = JPATH_SITE . '/tmp/jsm-xml-' . bin2hex(random_bytes(24)) . '.jlg';
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            throw new \RuntimeException('Unable to allocate XML import file.', 500);
        }
        fclose($handle);
        if (!@chmod($path, 0600)) {
            @unlink($path);
            throw new \RuntimeException('Unable to secure XML import file.', 500);
        }
        return $path;
    }

    /**
     * Resolve only the validated basename recorded in the current administrator
     * session. Never fall back to the historical shared import filename.
     * @param object $app Joomla application with session user-state access.
     * @return string|null Validated path, or null if no import is staged.
     */
    public static function path(object $app): ?string
    {
        $name = $app->getUserState(self::STATE, '');
        if (!is_string($name) || preg_match('/^jsm-xml-[a-f0-9]{48}\.jlg$/D', $name) !== 1) {
            return null;
        }
        return JPATH_SITE . '/tmp/' . $name;
    }

    /**
     * Register a fully written regular file in this session, then remove the
     * previous file owned by the same session. Reject empty, oversized and
     * symbolic-link files before registering them.
     * @param object $app Joomla administrator application.
     * @param string $path Newly allocated and populated import path.
     * @return bool Whether the new file was accepted.
     */
    public static function remember(object $app, string $path): bool
    {
        clearstatcache(true, $path);
        if (!self::validPath($path) || is_link($path) || !is_file($path)) {
            return false;
        }
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES || !@chmod($path, 0600) || !@touch($path)) {
            return false;
        }
        $previous = self::path($app);
        $app->setUserState(self::STATE, basename($path));
        if ($previous !== null && $previous !== $path) {
            self::remove($previous);
        }
        return true;
    }

    /**
     * Resolve a readable, bounded, unexpired regular file from the current session.
     * @param object $app Joomla administrator application.
     * @return string|null Safe staged path or null when unavailable.
     */
    public static function readable(object $app): ?string
    {
        $path = self::path($app);
        if ($path === null || is_link($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }
        clearstatcache(true, $path);
        $size = filesize($path);
        $modified = filemtime($path);
        return $size !== false && $size > 0 && $size <= self::MAX_BYTES
            && $modified !== false && $modified > time() - self::MAX_AGE_SECONDS ? $path : null;
    }

    /**
     * Derive an opaque form identifier from the current valid staged filename.
     * Each new source receives a different identifier without exposing its path.
     * @param object $app Joomla administrator application.
     * @return string|null Current form identifier or null for missing staging.
     */
    public static function formToken(object $app): ?string
    {
        $path = self::readable($app);
        return $path === null ? null : hash('sha256', basename($path));
    }

    /**
     * Compare a submitted form identifier with the active staged import.
     * Missing, malformed and stale identifiers never consume the newer import.
     * @param object $app Joomla administrator application.
     * @param mixed $submitted Raw submitted form identifier.
     * @return bool Whether the form belongs to the current source.
     */
    public static function matchesForm(object $app, mixed $submitted): bool
    {
        $current = self::formToken($app);
        return $current !== null && is_string($submitted) && strlen($submitted) === 64
            && hash_equals($current, $submitted);
    }

    /**
     * Parse the current session's staged XML under an exclusive advisory lock.
     * Renew its inactivity deadline only when it is still valid. Hold the lock
     * during parsing so concurrent cleanup cannot remove the source.
     * @param object $app Joomla administrator application.
     * @return \SimpleXMLElement|false Parsed XML or false when unavailable.
     */
    public static function loadXml(object $app): \SimpleXMLElement|false
    {
        $path = self::readable($app);
        if ($path === null || !function_exists('simplexml_load_file')) {
            return false;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return false;
            }
            $stat = fstat($handle);
            if (!self::sameFile($path, $stat) || $stat['mtime'] <= time() - self::MAX_AGE_SECONDS
                || $stat['size'] < 1 || $stat['size'] > self::MAX_BYTES || !@touch($path)) {
                return false;
            }

            return @simplexml_load_file($path, \SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Opportunistically reclaim at most fifty expired regular XML staging
     * files per invocation. Ignore unrelated files, symlinks, active locks
     * and files replaced or refreshed while the scan was in progress.
     * @return int Number of files successfully removed.
     */
    public static function purgeExpired(): int
    {
        $cutoff = time() - self::MAX_AGE_SECONDS;
        $removed = 0;
        foreach (glob(JPATH_SITE . '/tmp/jsm-xml-*.jlg', GLOB_NOSORT) ?: [] as $path) {
            if ($removed >= self::MAX_PURGE_FILES) {
                break;
            }
            clearstatcache(true, $path);
            if (!self::validPath($path) || is_link($path) || !is_file($path)) {
                continue;
            }
            $modified = @filemtime($path);
            if ($modified === false || $modified > $cutoff) {
                continue;
            }
            $handle = @fopen($path, 'rb');
            if ($handle === false) {
                continue;
            }

            try {
                if (!flock($handle, LOCK_EX | LOCK_NB)) {
                    continue;
                }
                $stat = fstat($handle);
                if (self::sameFile($path, $stat) && $stat['mtime'] <= $cutoff && @unlink($path)) {
                    ++$removed;
                }
            } finally {
                fclose($handle);
            }
        }
        return $removed;
    }

    /**
     * Verify the locked handle still identifies the same regular directory
     * entry, not a symlink or a file replaced during cleanup.
     * @param string $path Expected staging filename.
     * @param array|false $stat Metadata from the open handle.
     * @return bool Whether device, inode and regular file type match.
     */
    private static function sameFile(string $path, array|false $stat): bool
    {
        clearstatcache(true, $path);
        $entry = @lstat($path);
        return $stat !== false && $entry !== false
            && ($entry['mode'] & 0170000) === 0100000
            && $entry['dev'] === $stat['dev'] && $entry['ino'] === $stat['ino'];
    }

    /**
     * Forget and remove only the import registered in the current session.
     * Other administrators' pending imports and legacy files are untouched.
     * @param object $app Joomla administrator application.
     * @return void
     */
    public static function discard(object $app): void
    {
        $path = self::path($app);
        $app->setUserState(self::STATE, '');
        if ($path !== null) {
            self::remove($path);
        }
    }

    /**
     * Remove a reserved import file or its link without following the link.
     * Refuse paths outside the dedicated filename pattern and directory.
     * @param string $path Allocated import path.
     * @return void
     */
    public static function remove(string $path): void
    {
        if (self::validPath($path) && (is_file($path) || is_link($path))) {
            @unlink($path);
        }
    }

    /**
     * Check the complete server-generated path against the fixed tmp directory.
     * @param string $path Candidate temporary file path.
     * @return bool Whether the path is in the dedicated XML staging namespace.
     */
    private static function validPath(string $path): bool
    {
        return dirname($path) === JPATH_SITE . '/tmp'
            && preg_match('/^jsm-xml-[a-f0-9]{48}\.jlg$/D', basename($path)) === 1;
    }
}
