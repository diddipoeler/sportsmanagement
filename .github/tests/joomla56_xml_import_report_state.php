<?php
/**
 * Regression checks for private XML report storage and session transitions.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportFile;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportState;

defined('_JEXEC') || define('_JEXEC', 1);
$site = sys_get_temp_dir() . '/jsm-report-test-' . bin2hex(random_bytes(12));
if (!mkdir($site, 0700)) {
    throw new RuntimeException('Cannot create isolated test site');
}
define('JPATH_SITE', $site);
define('JPATH_ROOT', $site);
require_once __DIR__ . '/../../admin/src/Service/XmlImportReportFile.php';
require_once __DIR__ . '/../../admin/src/Service/XmlImportReportState.php';

/** In-memory stand-in for Joomla administrator user state. */
final class ReportTestApplication
{
    public array $state = [];
    public ?string $failKey = null;

    /**
     * Return a saved session value or its supplied default.
     * @param string $key State key.
     * @param mixed $default Fallback value.
     * @return mixed Stored value.
     */
    public function getUserState(string $key, mixed $default = null): mixed
    {
        return $this->state[$key] ?? $default;
    }

    /**
     * Simulate a successful state update or failure before publication.
     * @param string $key State key.
     * @param mixed $value New value.
     * @return void
     */
    public function setUserState(string $key, mixed $value): void
    {
        if ($key === $this->failKey) {
            throw new RuntimeException('Simulated state failure');
        }
        $this->state[$key] = $value;
    }
}

/**
 * Assert a storage invariant independently of PHP assertion configuration.
 * @param bool $condition Expected condition.
 * @param string $message Diagnostic for a failed check.
 * @return void
 */
function reportCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "OK: $message\n";
}

$prefix = sys_get_temp_dir() . '/jsm-report-' . hash('sha256', realpath($site)) . '-';
$key = 'com_sportsmanagement.xmlImportReport';
$report = ['messages' => ['Grüße', '<b>Import</b>'], 'duration' => 1.25];
$app = new ReportTestApplication();
$other = new ReportTestApplication();

try {
    XmlImportReportState::store($app, 'import', $report);
    reportCheck($app->state[$key] === $report, 'Inline storage remains the default');
    reportCheck(XmlImportReportState::read($app, 'import') === $report, 'Inline report round trip');
    XmlImportReportState::store($app, 'update', ['messages' => ['update']]);
    XmlImportReportState::store($app, 'import', $report, true);
    $reference = $app->state[$key]['__jsm_report_file'];
    $path = $prefix . $reference . '.json';
    reportCheck(preg_match('/^[a-f0-9]{48}$/D', $reference) === 1, 'Opaque file reference');
    reportCheck((fileperms($path) & 0777) === 0600, 'Private file permissions');
    reportCheck(XmlImportReportState::read($app, 'import') === $report, 'File report round trip');
    reportCheck(XmlImportReportState::read($other, 'import') === [], 'Separate session cannot read report');
    reportCheck(XmlImportReportFile::read('../invalid') === null, 'Traversal rejected');

    $app->failKey = $key;
    $failed = false;
    try {
        XmlImportReportState::store($app, 'import', ['messages' => ['replacement']], true);
    } catch (RuntimeException $error) {
        $failed = $error->getMessage() === 'Simulated state failure';
    }
    $app->failKey = null;
    reportCheck($failed, 'Publication failure propagated');
    reportCheck(XmlImportReportState::read($app, 'import') === $report, 'Previous report survives failed publication');
    reportCheck(count(glob($prefix . '*.json') ?: []) === 1, 'Failed publication removes new file');

    XmlImportReportState::store($app, 'import', $report, true);
    reportCheck(!file_exists($path), 'Replacement removes previous file');
    $path = $prefix . $app->state[$key]['__jsm_report_file'] . '.json';
    $invalid = ['messages' => ["\xFF"]];
    XmlImportReportState::store($app, 'import', $invalid, true);
    reportCheck(XmlImportReportState::read($app, 'import') === $invalid, 'Invalid JSON encoding falls back to inline state');
    reportCheck(!file_exists($path), 'Inline fallback removes previous file');

    XmlImportReportState::store($app, 'import', $report, true);
    $path = $prefix . $app->state[$key]['__jsm_report_file'] . '.json';
    touch($path, time() - 49 * 3600);
    reportCheck(XmlImportReportState::read($app, 'import') === null, 'Expired report is unavailable');
    reportCheck(XmlImportReportFile::purgeExpired() === 1 && !file_exists($path), 'Expired file removed');
    XmlImportReportState::clear($app, 'import');
    reportCheck(XmlImportReportState::read($app, 'import') === [], 'Cleared report is empty');
    reportCheck(XmlImportReportState::read($app, 'update') === ['messages' => ['update']], 'Other report category preserved');

    // Simulate Joomla running below a broader HTTP document root.
    $originalDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
    try {
        $_SERVER['DOCUMENT_ROOT'] = realpath(sys_get_temp_dir());
        reportCheck(XmlImportReportFile::store($report) === null, 'HTTP document root storage rejected');
        XmlImportReportState::store($app, 'import', $report, true);
        reportCheck($app->state[$key] === $report, 'Unsafe HTTP directory falls back to inline state');
        reportCheck(count(glob($prefix . '*.json') ?: []) === 0, 'Unsafe directory receives no report file');

        $_SERVER['DOCUMENT_ROOT'] = $site . '/missing-web-root';
        reportCheck(XmlImportReportFile::store($report) === null, 'Unresolvable HTTP root rejected');

        $_SERVER['DOCUMENT_ROOT'] = $site;
        XmlImportReportState::store($app, 'import', $report, true);
        reportCheck(isset($app->state[$key]['__jsm_report_file']), 'Private directory outside HTTP root accepted');
        reportCheck(XmlImportReportState::read($app, 'import') === $report, 'Private report remains readable');
        XmlImportReportState::clear($app, 'import');
    } finally {
        if ($originalDocumentRoot === null) {
            unset($_SERVER['DOCUMENT_ROOT']);
        } else {
            $_SERVER['DOCUMENT_ROOT'] = $originalDocumentRoot;
        }
    }

    $legacy = XmlImportReportFile::store($report);
    $app->state[$key] = [];
    $app->state[$key . '.file'] = $legacy;
    reportCheck(XmlImportReportState::read($app, 'import') === $report, 'Legacy file reference supported');
    $app->failKey = $key . '.file';
    XmlImportReportState::clear($app, 'import');
    reportCheck(XmlImportReportState::read($app, 'import') === [], 'Clear ignores stale legacy reference');
    reportCheck(!file_exists($prefix . $legacy . '.json'), 'Legacy file removed');
} finally {
    foreach (glob($prefix . '*.json') ?: [] as $file) {
        unlink($file);
    }
    rmdir($site);
}
