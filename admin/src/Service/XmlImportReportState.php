<?php
/**
 * Session-bound XML import report management for Joomla 5 and 6.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Keep report references in administrator user state with an inline fallback. */
final class XmlImportReportState
{
    private const FILE_KEY = '__jsm_report_file';
    private const EMPTY_KEY = '__jsm_report_empty';

    private const KEYS = [
        'import' => 'com_sportsmanagement.xmlImportReport',
        'update' => 'com_sportsmanagement.xmlResultUpdateReport',
    ];

    /**
     * Resolve a supported report category to its existing Joomla session key.
     * Reject arbitrary categories to avoid accessing unrelated user state.
     * @param string $kind Import or result-update report category.
     * @return string Joomla user-state key.
     * @throws \InvalidArgumentException When the category is unsupported.
     */
    private static function key(string $kind): string
    {
        if (!isset(self::KEYS[$kind])) {
            throw new \InvalidArgumentException('Unsupported XML report category.');
        }
        return self::KEYS[$kind];
    }

    /**
     * Save a complete report in a private temporary file when explicitly enabled.
     * Keep the original inline report when disabled or when file storage fails.
     * Replace the prior reference only after publishing the new session state.
     * @param object $app Joomla administrator application.
     * @param string $kind Supported report category.
     * @param array $report Complete report payload.
     * @param bool $useFiles Whether the deployment supports private local report files.
     * @return void
     */
    public static function store(object $app, string $kind, array $report, bool $useFiles = false): void
    {
        $key = self::key($kind);
        $previous = $app->getUserState($key, []);
        $previousReference = is_array($previous) ? ($previous[self::FILE_KEY] ?? null) : null;
        $legacyReference = $app->getUserState($key . '.file', '');
        $reference = null;
        if ($useFiles && $report !== []) {
            try {
                $reference = XmlImportReportFile::store($report);
            } catch (\Throwable) {
                // A report storage failure must not discard an already completed import.
            }
        }

        try {
            $app->setUserState($key, $reference === null ? ($report === [] ? [self::EMPTY_KEY => true] : $report) : [self::FILE_KEY => $reference]);
        } catch (\Throwable $error) {
            if ($reference !== null) {
                XmlImportReportFile::remove($reference);
            }
            throw $error;
        }

        // The primary state is committed; legacy cleanup must not invalidate it.
        try {
            $app->setUserState($key . '.file', '');
        } catch (\Throwable) {
            // Legacy state is ignored whenever the primary state contains a report.
        }
        foreach ([$previousReference, $legacyReference] as $oldReference) {
            if (is_string($oldReference) && $oldReference !== $reference) {
                XmlImportReportFile::remove($oldReference);
            }
        }
    }

    /**
     * Read the current session's report without consuming it or executing import writes.
     * Support existing inline session reports and return null for an unavailable file,
     * so the caller can distinguish an expired report from an empty successful result.
     * @param object $app Joomla administrator application.
     * @param string $kind Supported report category.
     * @return array|null Current report or null if its referenced file is unavailable.
     */
    public static function read(object $app, string $kind): ?array
    {
        $key = self::key($kind);
        $report = $app->getUserState($key, []);
        if (is_array($report) && array_key_exists(self::FILE_KEY, $report)) {
            $reference = $report[self::FILE_KEY];
            return is_string($reference) ? XmlImportReportFile::read($reference) : null;
        }
        if (is_array($report) && ($report[self::EMPTY_KEY] ?? false) === true) {
            return [];
        }
        if ($report === []) {
            $reference = $app->getUserState($key . '.file', '');
            if (is_string($reference) && $reference !== '') {
                return XmlImportReportFile::read($reference);
            }
        }
        return is_array($report) ? $report : [];
    }

    /**
     * Clear the selected report and remove only its session-owned temporary file.
     * Leave the other report category and other sessions untouched.
     * @param object $app Joomla administrator application.
     * @param string $kind Supported report category.
     * @return void
     */
    public static function clear(object $app, string $kind): void
    {
        self::store($app, $kind, []);
    }
}
