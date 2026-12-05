<?php
/**
 * Native Joomla 5/6 controller for the SportsManagement JLG/XML import workflow.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\LegacyImportZipService;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportStagingFile;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportReportState;
use Joomla\Filesystem\File;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Http\HttpFactory;
use Joomla\Registry\Registry;

/** Native Joomla 5/6 controller for the SportsManagement JLG/XML import workflow. */
final class JlxmlimportController extends BaseController
{
    /**
     * Initialise the XML import controller and map legacy edit tasks.
     * @param array $config Joomla controller configuration.
     * @param mixed $factory Optional MVC factory.
     * @param mixed $app Optional Joomla application.
     * @param mixed $input Optional Joomla request input.
     */
    public function __construct($config = [], $factory = null, $app = null, $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        foreach (['edit', 'info', 'selectpage', 'update'] as $task) {
            $this->registerTask($task, 'display');
        }
    }

    /**
     * Select the XML import layout for the requested editor task.
     * @param bool $cachable Whether Joomla may cache the view.
     * @param array $urlparams Permitted URL parameters.
     * @return mixed Parent Joomla display result.
     */
    public function display($cachable = false, $urlparams = [])
    {
        $input = $this->input;

        switch ($this->getTask()) {
            case 'edit':
                $input->set('layout', 'form');
                $input->set('view', 'jlxmlimports');
                $input->set('edit', true);
                break;

            case 'info':
                $this->assertAdminAccess();
                $input->set('layout', 'info');
                $input->set('view', 'jlxmlimports');
                $input->set('edit', true);
                break;

            case 'update':
                $this->assertAdminAccess();
                $input->set('layout', 'update');
                $input->set('view', 'jlxmlimports');
                $input->set('edit', true);
                break;
        }

        return parent::display($cachable, $urlparams);
    }

    /**
     * Prepare the XML import selection page and persist form choices.
     * Requires component administrator permission.
     * @return mixed Parent controller display result.
     */
    public function select()
    {
        $this->assertAdminAccess();

        $app = $this->app;
        $input = $app->getInput();
        $option = $input->getCmd('option', 'com_sportsmanagement') ?: 'com_sportsmanagement';

        $app->setUserState($option . 'selectType', $input->getInt('type', 0));
        $app->setUserState($option . 'recordID', $input->getInt('id', 0));

        $input->set('hidemainmenu', 1);
        $input->set('layout', 'selectpage');
        $input->set('view', 'jlxmlimports');

        return parent::display();
    }

    /**
     * Start an XML import from a validated upload or remote project.
     * Checks Joomla POST token and component admin permission, records
     * selected import settings and stages a fresh source, retaining only its display
     * name rather than the upload metadata in session state. Result updates are
     * executed here before redirecting to the read-only status view.
     * @return bool Whether the import step succeeded.
     */
    public function save()
    {
        if ($this->checkToken() === false) {
            return false;
        }
        $this->assertAdminAccess();

        $app = $this->app;
        $input = $app->getInput();
        $post = $input->post->getArray();
        $projectId = $input->getInt('projektfussballineuropa', 0);
        $importUpdate = !empty($post['importupdate']);
        XmlImportReportState::clear($app, 'update');
        XmlImportReportState::clear($app, 'import');
        $app->setUserState('com_sportsmanagement.xmlImportReady', false);
        XmlImportStagingFile::discard($app);
        $app->setUserState('com_sportsmanagementprojectidimport', 0);
        $app->setUserState('com_sportsmanagementuploadArray', []);
        $staged = false;

        $app->setUserState('com_sportsmanagementimportelanska', $post['importelanska'] ?? 0);
        $app->setUserState('com_sportsmanagementcountry', $post['country'] ?? '');
        $app->setUserState('com_sportsmanagementagegroup', $post['agegroup'] ?? 0);
        $app->setUserState('com_sportsmanagementseasons', $post['seasons'] ?? 0);

        if ($projectId > 0) {
            if (!$this->downloadRemoteImport($projectId, $importUpdate)) {
                return false;
            }
            $staged = true;
        } elseif ((int) ($post['sent'] ?? 0) === 1) {
            $upload = (array) $input->files->get('import_package', []);
            if (!$this->prepareImportFile($upload)) {
                return false;
            }
            // Only the display name is needed by the selection form.
            $app->setUserState('com_sportsmanagementuploadArray', [
                'name' => File::makeSafe((string) ($upload['name'] ?? '')),
            ]);
            $staged = true;
        } elseif ($importUpdate) {
            // A result update must stage a fresh source, never reuse an old file.
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD');
        }

        if ($importUpdate) {
            // Only the authorised, token-checked save action may write results.
            try {
                $model = $this->createImportModel();
                XmlImportReportState::store($app, 'update', $model->getDataUpdate(), $this->useReportFiles());
            } catch (\Throwable $error) {
                return $this->reportImportFailure($error);
            } finally {
                XmlImportStagingFile::discard($app);
                $app->setUserState('com_sportsmanagementuploadArray', []);
            }
        }

        $app->setUserState('com_sportsmanagement.xmlImportReady', $staged && !$importUpdate);
        $task = $importUpdate ? 'update' : 'edit';
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&task=jlxmlimport.' . $task
            . '&project_id=' . $projectId
        );

        return true;
    }

    /**
     * Execute the submitted project or standalone import after token and ACL
     * validation. Verify that the form belongs to the current staged source.
     * Consume the session's staged-source flag before writing so a
     * repeated form submission cannot reuse that import. Redirect to a report
     * page that performs no writes; clear source display metadata and do not retain raw form data in the session.
     * @return bool Whether an import report was produced successfully.
     */
    public function insert(): bool
    {
        if ($this->checkToken() === false) {
            return false;
        }
        $this->assertAdminAccess();
        $app = $this->app;

        if (!$app->getUserState('com_sportsmanagement.xmlImportReady', false)) {
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD');
        }

        $post = $app->getInput()->post->getArray();
        if (!XmlImportStagingFile::matchesForm($app, $post['xmlImportToken'] ?? null)) {
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_STALE_FORM');
        }

        $app->setUserState('com_sportsmanagement.xmlImportReady', false);
        XmlImportReportState::clear($app, 'import');
        $started = microtime(true);
        try {
            $model = $this->createImportModel();
            $report = $model->importData($post);
        } catch (\Throwable $error) {
            return $this->reportImportFailure($error);
        } finally {
            XmlImportStagingFile::discard($app);
            $app->setUserState('com_sportsmanagementuploadArray', []);
        }
        if ($report === false) {
            $this->setRedirect('index.php?option=com_sportsmanagement&task=jlxmlimport.display');
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_EXECUTION_FAILED');
        }
        XmlImportReportState::store($app, 'import', [
            'messages' => is_array($report) ? $report : [],
            'duration' => microtime(true) - $started,
        ], $this->useReportFiles());
        $this->setRedirect('index.php?option=com_sportsmanagement&task=jlxmlimport.info');

        return true;
    }

    /**
     * Resolve the administrator's opt-in setting for private XML report storage.
     * Keep reports in Joomla user state unless file storage is explicitly enabled.
     * If component configuration cannot be read, preserve the session fallback.
     * @return bool Whether private report storage is enabled.
     */
    private function useReportFiles(): bool
    {
        try {
            return (string) ComponentHelper::getParams('com_sportsmanagement')
                ->get('backend_xmlimport_report_files', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Exit the XML import workflow after validating the Joomla form token.
     * Reject forged requests and stale forms before discarding the staged source
     * and clearing its display metadata.
     * @return bool True after redirecting, false when token or source validation fails.
     */
    public function cancel()
    {
        if ($this->checkToken() === false) {
            return false;
        }
        $this->assertAdminAccess();
        $post = $this->app->getInput()->post->getArray();
        if (!XmlImportStagingFile::matchesForm($this->app, $post['xmlImportToken'] ?? null)) {
            $this->setRedirect('index.php?option=com_sportsmanagement&task=jlxmlimport.display');
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_STALE_FORM');
        }
        $this->app->setUserState('com_sportsmanagement.xmlImportReady', false);
        XmlImportStagingFile::discard($this->app);
        $this->app->setUserState('com_sportsmanagementuploadArray', []);
        $this->setRedirect('index.php?option=com_sportsmanagement&task=jlxmlimport.display');

        return true;
    }

    /**
     * Resolve the native XML import model within the protected execution block.
     * Reject an unavailable or unexpected model before invoking a writer.
     * @return \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel Native import model.
     * @throws \RuntimeException When the MVC factory cannot supply the model.
     */
    private function createImportModel(): \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel
    {
        $model = $this->app->bootComponent('com_sportsmanagement')->getMVCFactory()
            ->createModel('Jlxmlimport', 'Administrator', ['ignore_request' => true]);
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlimportModel) {
            throw new \RuntimeException('XML import model unavailable.', 500);
        }

        return $model;
    }

    /**
     * Redirect a failed import to the overview with a safe translated message.
     * Log only the exception type, without SQL, credentials or uploaded data.
     * Do not retry automatically because earlier database writes may exist.
     * @param \Throwable $error Failure raised by the model or MVC factory.
     * @return bool False to signal that the import did not complete.
     */
    private function reportImportFailure(\Throwable $error): bool
    {
        Log::add(__METHOD__ . ' failed (' . get_class($error) . ').', Log::WARNING, 'jsmerror');
        $this->setRedirect('index.php?option=com_sportsmanagement&task=jlxmlimport.display');

        return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_EXECUTION_FAILED');
    }

    /**
     * Require component administration permission before import actions.
     * @return void
     * @throws \RuntimeException When access is denied.
     */
    private function assertAdminAccess(): void
    {
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise('core.admin', 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Fetch project XML export from the configured trusted endpoint.
     * Supports PSR-style and legacy Joomla HTTP responses. Rejects empty,
     * oversized or unsuccessful responses and symbolic-link destinations.
     * Handles filesystem exceptions without disclosing private diagnostics.
     * @param int $projectId Remote project identifier.
     * @param bool $update Whether the source requests an update export.
     * @return bool Whether the remote document was staged.
     */
    private function downloadRemoteImport(int $projectId, bool $update): bool
    {
        $app = $this->app;
        $remoteUrl = 'https://www.fussballineuropa.de/index.php?option=com_sportsmanagement'
            . '&view=jlxmlexports&p=' . $projectId
            . '&update=' . ($update ? '1' : '0');
        $importFile = null;

        $app->enqueueMessage(Text::_('hole daten von -> ' . $remoteUrl), 'notice');

        try {
            $http = HttpFactory::getHttp(new Registry(), ['curl', 'stream']);
            $response = $http->get($remoteUrl);
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');
            $app->enqueueMessage(
                Text::_('daten -> ' . $remoteUrl . ' konnten nicht kopiert werden!'),
                'error'
            );

            return false;
        }

        // Do not persist unexpectedly large remote import responses.
        // Network transfer itself is handled by Joomla's HTTP client.
        try {
            $status = method_exists($response, 'getStatusCode')
                ? (int) $response->getStatusCode()
                : (int) ($response->code ?? 0);
            $remoteBody = method_exists($response, 'getBody')
                ? (string) $response->getBody()
                : (string) ($response->body ?? '');
            $staged = false;
            if ($status >= 200 && $status < 300 && trim($remoteBody) !== ''
                && strlen($remoteBody) <= 25 * 1024 * 1024) {
                $importFile = XmlImportStagingFile::allocate();
                $staged = File::write($importFile, $remoteBody)
                    && XmlImportStagingFile::remember($app, $importFile);
            }
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');
            $staged = false;
        }

        if (!$staged) {
            if ($importFile !== null) {
                XmlImportStagingFile::remove($importFile);
            }
            $app->enqueueMessage(
                Text::_('daten -> ' . $remoteUrl . ' konnten nicht kopiert werden!'),
                'error'
            );

            return false;
        }

        $app->setUserState('com_sportsmanagementuploadArray', ['name' => $remoteUrl]);
        $app->setUserState('com_sportsmanagementprojectidimport', $projectId);
        $app->enqueueMessage(Text::_('daten -> ' . $remoteUrl . ' sind kopiert worden!'), 'notice');

        return true;
    }

    /**
     * Validate and stage an uploaded XML or JLG document.
     * Uses bounded uploads and session-owned temporary paths; ZIP files are staged
     * with a single supported entry instead of arbitrary extraction.
     * @param array $upload Joomla upload metadata.
     * @return bool Whether the source was staged.
     */
    private function prepareImportFile(array $upload): bool
    {
        $temporaryPath = (string) ($upload['tmp_name'] ?? '');
        $originalName = File::makeSafe((string) ($upload['name'] ?? ''));

        $extension = strtolower(File::getExt($originalName));
        $size = $temporaryPath !== '' && is_file($temporaryPath) ? filesize($temporaryPath) : false;
        $maxBytes = $extension === 'zip' ? 32 * 1024 * 1024 : 25 * 1024 * 1024;

        if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK
            || $temporaryPath === ''
            || $originalName === ''
            || $size === false
            || $size < 1
            || $size > $maxBytes
            || is_link($temporaryPath)) {
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD');
        }

        if (!in_array($extension, ['jlg', 'xml', 'zip'], true)) {
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_WRONG_EXTENSION');
        }

        $temporaryDirectory = JPATH_SITE . '/tmp';
        $destination = $temporaryDirectory . '/jsm-upload-' . bin2hex(random_bytes(12)) . '.' . $extension;
        $importFile = null;
        $staged = false;

        try {
            if (!File::upload($temporaryPath, $destination)) {
                return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD');
            }
            $importFile = XmlImportStagingFile::allocate();
            $written = $extension === 'zip'
                ? $this->prepareArchive($destination, $importFile)
                : @rename($destination, $importFile);
            $staged = $written && XmlImportStagingFile::remember($this->app, $importFile);
            if (!$staged) {
                return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_RENAME_FAILED');
            }

            return true;
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD');
        } finally {
            if (is_file($destination) || is_link($destination)) {
                @unlink($destination);
            }
            if (!$staged && $importFile !== null) {
                XmlImportStagingFile::remove($importFile);
            }
        }
    }

    /**
     * Extract one supported JLG/XML entry from a ZIP import.
     * Removes the temporary archive regardless of extraction result.
     * @param string $archiveFile Uploaded archive path.
     * @param string $importFile Destination import path.
     * @return bool Whether the import entry was staged.
     */
    private function prepareArchive(string $archiveFile, string $importFile): bool
    {
        // Read a single supported ZIP entry directly. Never extract into
        // Joomla's shared tmp folder or pick up a stale file left there.
        try {
            $staged = LegacyImportZipService::stage(
                $archiveFile,
                $importFile,
                ['jlg', 'xml']
            );
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ' failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');
            $staged = false;
        } finally {
            File::delete($archiveFile);
        }

        if (!$staged) {
            return $this->reportUploadError('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_EXTRACT_ERROR');
        }

        return true;
    }

    /**
     * Report a translated import failure through Joomla messaging.
     * @param string $languageKey Joomla translation message key.
     * @return bool False for failed imports.
     */
    private function reportUploadError(string $languageKey): bool
    {
        $message = Text::_($languageKey);
        Log::add($message, Log::WARNING, 'jsmerror');
        $this->app->enqueueMessage($message, 'error');

        return false;
    }
}
