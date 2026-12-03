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

    /**
     * Allocate an exclusive, private file in the Joomla temporary directory.
     * The random name contains no request or user-controlled path segments.
     * @return string Absolute reserved file path.
     * @throws \RuntimeException When the private file cannot be allocated.
     */
    public static function allocate(): string
    {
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
        if ($size === false || $size < 1 || $size > self::MAX_BYTES || !@chmod($path, 0600)) {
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
     * Resolve a readable, bounded regular file from the current session.
     * @param object $app Joomla administrator application.
     * @return string|null Safe staged path or null when unavailable.
     */
    public static function readable(object $app): ?string
    {
        $path = self::path($app);
        if ($path === null || is_link($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $size = filesize($path);
        return $size !== false && $size > 0 && $size <= self::MAX_BYTES ? $path : null;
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
