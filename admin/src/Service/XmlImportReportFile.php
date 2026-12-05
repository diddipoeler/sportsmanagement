<?php
/**
 * Private temporary XML import report storage for Joomla 5 and 6.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Store reports outside the site directory using opaque session-owned references. */
final class XmlImportReportFile
{
    private const MAX_BYTES = 32 * 1024 * 1024;
    private const MAX_AGE = 48 * 3600;
    private const MAX_PURGE_FILES = 50;

    /**
     * Resolve the system temporary directory outside Joomla and the known HTTP document root.
     * Refuse storage if the deployment paths cannot be verified. Web aliases and shared
     * hosting access must still be checked by the administrator before opting in.
     * @return string|null Canonical private temporary directory.
     */
    private static function directory(): ?string
    {
        $directory = realpath(sys_get_temp_dir());
        $site = realpath(JPATH_SITE);
        $root = \defined('JPATH_ROOT') ? realpath(JPATH_ROOT) : $site;
        if ($directory === false || $site === false || $root === false) {
            return null;
        }
        $bases = [$site, $root];
        // Joomla may be installed below the actual HTTP document root.
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
        if (is_string($documentRoot) && $documentRoot !== '') {
            $webRoot = realpath($documentRoot);
            if ($webRoot === false) {
                return null;
            }
            $bases[] = $webRoot;
        }
        foreach ($bases as $base) {
            if ($directory === $base || str_starts_with($directory, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                return null;
            }
        }
        return $directory;
    }

    /**
     * Scope generated filenames to this Joomla installation.
     * @return string Trusted filename prefix.
     */
    private static function prefix(): string
    {
        return 'jsm-report-' . hash('sha256', (string) realpath(JPATH_SITE)) . '-';
    }

    /**
     * Resolve a server-generated report reference without accepting path segments.
     * @param string $reference Opaque reference retained in the administrator session.
     * @return string|null Validated report path.
     */
    private static function path(string $reference): ?string
    {
        $directory = self::directory();
        if ($directory === null || preg_match('/^[a-f0-9]{48}$/D', $reference) !== 1) {
            return null;
        }
        return $directory . DIRECTORY_SEPARATOR . self::prefix() . $reference . '.json';
    }

    /**
     * Write a complete report exclusively to a private file and return its reference.
     * Return null on storage or encoding failure so callers can retain the original
     * session report instead of losing information after database writes.
     * @param array $report Complete report payload.
     * @return string|null Opaque report reference or null on failure.
     */
    public static function store(array $report): ?string
    {
        $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > self::MAX_BYTES) {
            return null;
        }
        try {
            $reference = bin2hex(random_bytes(24));
        } catch (\Throwable) {
            return null;
        }
        $path = self::path($reference);
        if ($path === null) {
            return null;
        }
        self::purgeExpired();
        $mask = umask(0077);
        try {
            $handle = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            return null;
        }
        $success = false;
        try {
            $success = @chmod($path, 0600) && flock($handle, LOCK_EX)
                && fwrite($handle, $json) === strlen($json) && fflush($handle);
        } finally {
            fclose($handle);
            if (!$success) {
                @unlink($path);
            }
        }
        return $success ? $reference : null;
    }

    /**
     * Read a bounded, unexpired report using the reference from the current session.
     * Reject symlinks, replaced files and invalid JSON without exposing file contents.
     * @param string $reference Server-side session reference.
     * @return array|null Decoded report or null when unavailable.
     */
    public static function read(string $reference): ?array
    {
        $path = self::path($reference);
        if ($path === null || is_link($path) || !is_file($path)) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            if (!flock($handle, LOCK_SH)) {
                return null;
            }
            $stat = fstat($handle);
            clearstatcache(true, $path);
            $entry = @lstat($path);
            if ($stat === false || $entry === false || ($entry['mode'] & 0170000) !== 0100000
                || $stat['dev'] !== $entry['dev'] || $stat['ino'] !== $entry['ino']
                || $stat['mtime'] <= time() - self::MAX_AGE
                || $stat['size'] < 1 || $stat['size'] > self::MAX_BYTES) {
                return null;
            }
            $json = stream_get_contents($handle, self::MAX_BYTES + 1);
            if ($json === false || strlen($json) !== $stat['size']) {
                return null;
            }
            $report = json_decode($json, true);
            return is_array($report) ? $report : null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Delete only the file matching a trusted session report reference.
     * Never follow a symbolic link or remove an arbitrary supplied path.
     * @param string $reference Server-side session reference.
     * @return void
     */
    public static function remove(string $reference): void
    {
        $path = self::path($reference);
        if ($path !== null && !is_link($path) && is_file($path)) {
            @unlink($path);
        }
    }
    /**
     * Reclaim at most fifty expired report files belonging to this installation.
     * Skip active readers, symlinks and entries replaced after opening.
     * @return int Number of expired reports removed.
     */
    public static function purgeExpired(): int
    {
        $directory = self::directory();
        if ($directory === null) {
            return 0;
        }
        $prefix = self::prefix();
        $cutoff = time() - self::MAX_AGE;
        $removed = 0;
        foreach (glob($directory . DIRECTORY_SEPARATOR . $prefix . '*.json', GLOB_NOSORT) ?: [] as $path) {
            if ($removed >= self::MAX_PURGE_FILES) {
                break;
            }
            $name = basename($path);
            if (preg_match('/^' . preg_quote($prefix, '/') . '[a-f0-9]{48}\\.json$/D', $name) !== 1) {
                continue;
            }
            clearstatcache(true, $path);
            $entry = @lstat($path);
            if ($entry === false || ($entry['mode'] & 0170000) !== 0100000 || $entry['mtime'] > $cutoff) {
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
                clearstatcache(true, $path);
                $entry = @lstat($path);
                if ($stat !== false && $entry !== false && ($entry['mode'] & 0170000) === 0100000
                    && $stat['dev'] === $entry['dev'] && $stat['ino'] === $entry['ino']
                    && $stat['mtime'] <= $cutoff && @unlink($path)) {
                    ++$removed;
                }
            } finally {
                fclose($handle);
            }
        }
        return $removed;
    }

}
