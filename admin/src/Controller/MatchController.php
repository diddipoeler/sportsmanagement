<?php
/**
 * Native Joomla 5/6 form controller for one match.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Administrator\Controller;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Service\GoogleCalendarMatchSynchronizer;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Administrator\Service\PressReportImportService;
use Joomla\Archive\Archive;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

/** Native Joomla 5/6 form controller for one match. */
final class MatchController extends SportsManagementFormController
{
    private const MAX_PRESS_REPORT_BYTES = PressReportImportService::MAX_BYTES;

    /**
     * Save selected basketball event rows using the native match model.
     * @return void
     */
    public function saveeventbb(): void
    {
        $this->assertMatchWritePermission('core.edit');
        $post = $this->app->getInput()->post;
        $matchId = $post->getInt('id', 0);
        $model = $this->getModel('Match', 'Administrator', ['ignore_request' => true]);
        $saved = false;
        try {
            if ($model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel && $matchId > 0) {
                $saved = $model->saveBasketballEvents($matchId, $post->getArray());
            }
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ': ' . $e->getMessage(), Log::ERROR, 'jsmerror');
        }
        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=match&layout=editeventsbb&tmpl=component&id=' . $matchId,
            Text::_($saved ? 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_SAVED_EVENT' : 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_SAVED_EVENT'),
            $saved ? 'message' : 'error'
        );
    }


    /**
     * Close the match batch-add workflow and return to the match list.
     * @return void
     */
    public function cancelmassadd(): void
    {
        $this->setRedirect('index.php?option=com_sportsmanagement&view=matches&massadd=0');
    }

    /**
     * Open the historical match batch-add layout.
     * @return void
     */
    public function massadd(): void
    {
        $this->setRedirect('index.php?option=com_sportsmanagement&view=matches&layout=massadd&massadd=1');
    }

    /**
     * Delete selected matches after a valid POST token and delete permission.
     * @return bool Whether all requested match rows were deleted.
     */
    public function remove()
    {
        $this->assertMatchWritePermission('core.delete');

        $input = $this->app->getInput();
        $selected = $input->post->get('cid', [], 'array');
        $pks = [];

        foreach (array_slice(is_array($selected) ? $selected : [], 0, 500) as $raw) {
            if (!is_string($raw) && !is_int($raw)) {
                continue;
            }

            $value = trim((string) $raw);

            if (strlen($value) > 20 || preg_match('/^[0-9]+$/D', $value) !== 1) {
                continue;
            }

            $digits = ltrim($value, '0');
            $id = $digits !== ''
                ? filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;

            if ($id !== false) {
                $pks[$id] = $id;
            }
        }

        $pks = array_values($pks);
        $model = $this->getModel('Match', 'Administrator', ['ignore_request' => false]);
        $success = $model !== false && $pks !== [] && $model->delete($pks);

        if (!$success) {
            $message = $model && method_exists($model, 'getError') && $model->getError()
                ? (string) $model->getError()
                : Text::_('JLIB_APPLICATION_ERROR_DELETE_FAILED');
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=matches',
                $message,
                'error'
            );

            return false;
        }

        $this->setRedirect('index.php?option=com_sportsmanagement&view=matches');

        return true;
    }

    /**
     * Open a match-specific image folder in Joomla's media manager.
     * Requires component edit permission and validates the match identifier.
     * @return bool Whether the media folder was prepared successfully.
     */
    public function picture()
    {
        $this->assertMatchPermission('core.edit');

        $matchId = $this->app->getInput()->getInt('id', 0);
        if ($matchId <= 0) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
        }

        $destination = JPATH_ROOT . '/images/com_sportsmanagement/database/matchreport/' . $matchId;

        if (!Folder::exists($destination) && !Folder::create($destination)) {
            $this->setRedirect(
                'index.php?option=com_sportsmanagement&view=matches',
                Text::_('JLIB_FILESYSTEM_ERROR_FOLDER_CREATE'),
                'error'
            );

            return false;
        }

        $folder = 'matchreport/' . $matchId;
        $this->setRedirect(
            'index.php?option=com_media&view=images&tmpl=component&asset=com_sportsmanagement&author=&folder=com_sportsmanagement/database/' . $folder,
            Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_EDIT_MATCHPICTURE')
        );

        return true;
    }

    /**
     * Copy source fixtures into the selected project and round.
     * Checks the POST token and create permission and validates the raw
     * database selector before copying fixtures from the selected connection.
     * @return bool Whether the copy operation succeeded.
     */
    public function copyfrom()
    {
        $this->assertMatchWritePermission('core.create');

        $app = $this->app;
        $input = $app->getInput();
        $option = $input->getCmd('option', 'com_sportsmanagement');
        $post = $input->post->getArray();
        $projectId = (int) $app->getUserState($option . '.pid', 0);
        $roundId = $input->getInt('rid');
        $model = $this->getModel('Match', 'Administrator', ['ignore_request' => false]);
        $redirect = 'index.php?option=com_sportsmanagement&view=matches';

        if ($model === false) {
            $this->setRedirect($redirect, Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), 'error');

            return false;
        }

        $post['project_id'] = $projectId;
        $post['round_id'] = $roundId;
        $addType = (int) ($post['addtype'] ?? 0);
        $success = true;
        $message = '';

        try {
            /** @var DatabaseInterface $joomlaDatabase */
            $joomlaDatabase = self::joomlaDatabase();
            $databaseSelector = $this->selectedMatchDatabaseSelector();
            $db = SportsManagementDatabaseResolver::resolve($joomlaDatabase, $databaseSelector);

            if ($addType === 1) {
                $addMatchCount = max(0, (int) ($post['add_match_count'] ?? 0));
                $projectRounds = $model->getProjectRoundCodes($projectId);

                if ($addMatchCount <= 0 || !$projectRounds) {
                    $success = false;
                    $message = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_ADD_MATCH');
                } else {
                    if (!empty($post['autoPublish'])) {
                        $post['published'] = 1;
                    }

                    $convertedDate = SportsManagementDateHelper::convertDate(
                        (string) ($post['match_date'] ?? ''),
                        0
                    );
                    $post['match_date'] = trim($convertedDate . ' ' . (string) ($post['startTime'] ?? ''));
                    $matchNumber = max(1, $input->getInt('firstMatchNumber', 1));
                    $roundFound = false;
                    $saved = 0;

                    foreach ($projectRounds as $projectRound) {
                        if ((int) $projectRound->id === $roundId) {
                            $roundFound = true;
                        }

                        if (!$roundFound) {
                            continue;
                        }

                        for ($index = 0; $index < $addMatchCount; $index++) {
                            $matchData = $post;
                            $matchData['id'] = 0;
                            $matchData['round_id'] = (int) $projectRound->id;
                            $matchData['roundcode'] = (int) ($projectRound->roundcode ?? 0);

                            if (!empty($post['firstMatchNumber'])) {
                                $matchData['match_number'] = $matchNumber;
                            }

                            if (!$model->save($matchData)) {
                                $success = false;
                                $message = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_ADD_MATCH');
                                break 2;
                            }

                            $saved++;
                            $matchNumber++;
                        }

                        if (empty($post['addToRound'])) {
                            break;
                        }
                    }

                    if ($saved === 0) {
                        $success = false;
                        $message = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_ADD_MATCH');
                    } elseif ($success) {
                        $message = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ADD_MATCH');
                    }
                }
            } elseif ($addType === 2) {
                $matches = $model->getRoundMatches($roundId);

                if (!$matches) {
                    $success = false;
                    $message = Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_COPY_MATCH2');
                } else {
                    $convertedDate = SportsManagementDateHelper::convertDate(
                        (string) ($post['date'] ?? ''),
                        0
                    );
                    $matchDate = trim($convertedDate . ' ' . (string) ($post['startTime'] ?? ''));
                    $targetRoundId = $roundId;

                    if (!empty($post['create_new'])) {
                        $round = new \stdClass();
                        $round->project_id = $projectId;
                        $round->roundcode = '';
                        $round->name = (string) ($post['start_round_name'] ?? '');
                        $round->modified = Factory::getDate()->toSql();
                        $round->modified_by = (int) $app->getIdentity()->id;
                        $db->insertObject('#__sportsmanagement_round', $round);
                        $targetRoundId = (int) $db->insertid();
                    }

                    $startMatchNumber = $post['start_match_number'] ?? '';

                    foreach ($matches as $match) {
                        $matchData = [
                            'id' => 0,
                            'match_date' => $matchDate,
                            'projectteam1_id' => !empty($post['mirror'])
                                ? (int) $match->projectteam2_id
                                : (int) $match->projectteam1_id,
                            'projectteam2_id' => !empty($post['mirror'])
                                ? (int) $match->projectteam1_id
                                : (int) $match->projectteam2_id,
                            'project_id' => $projectId,
                            'round_id' => $targetRoundId,
                        ];

                        if ($startMatchNumber !== '') {
                            $matchData['match_number'] = (int) $startMatchNumber;
                            $startMatchNumber = (int) $startMatchNumber + 1;
                        }

                        if (!$model->save($matchData)) {
                            $success = false;
                        }
                    }

                    $message = Text::_($success
                        ? 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_COPY_MATCH'
                        : 'COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_COPY_MATCH');
                }
            } else {
                $success = false;
                $message = Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED');
            }
        } catch (\Throwable $exception) {
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::ERROR, 'jsmerror');
            $success = false;
            $message = Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED');
        }

        $this->setRedirect($redirect, $message, $success ? 'message' : 'error');

        return $success;
    }

    /**
     * Create a match in the currently selected project and round.
     * Validates the Joomla POST token and component create permission.
     * @return bool Whether the match was saved.
     */
    public function addmatch()
    {
        $this->assertMatchWritePermission('core.create');

        $app = $this->app;
        $input = $app->getInput();
        $option = $input->getCmd('option', 'com_sportsmanagement');
        $data = $input->post->getArray();
        $data['project_id'] = (int) $app->getUserState($option . '.pid', 0);
        $data['round_id'] = (int) $app->getUserState($option . '.rid', 0);
        $data['count_result'] = 1;
        $data['published'] = 1;
        $data['summary'] = '-';
        $data['preview'] = '-';

        $model = $this->getModel('Match', 'Administrator', ['ignore_request' => false]);
        $success = $model !== false && $model->save($data);
        $message = $success
            ? Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ADD_MATCH')
            : Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ERROR_ADD_MATCH')
                . ($model && method_exists($model, 'getError') ? (string) $model->getError() : '');

        $this->setRedirect(
            'index.php?option=com_sportsmanagement&view=matches',
            $message,
            $success ? 'message' : 'error'
        );

        return $success;
    }

    /**
     * Export selected matches to the configured Google Calendar.
     * Checks Joomla edit permission, the POST token and database selector
     * before synchronising match data to an external calendar service.
     * @return bool Whether the export operation completed.
     */
    public function insertgooglecalendar()
    {
        $this->assertMatchWritePermission('core.edit');

        $app = $this->app;
        $input = $app->getInput();
        $matchIds = (array) $input->post->get('cid', [], 'array');
        $projectId = $input->post->getInt('project_id');
        $calendarId = $input->post->getInt('calendar_id');
        $redirect = 'index.php?option=com_sportsmanagement&view=matches';

        if ($calendarId <= 0) {
            $this->setRedirect(
                $redirect,
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_NO_GOOGLECALENDAR_ID'),
                'warning'
            );

            return false;
        }

        try {
            /** @var DatabaseInterface $joomlaDatabase */
            $joomlaDatabase = self::joomlaDatabase();
            $databaseSelector = $this->selectedMatchDatabaseSelector();
            $db = SportsManagementDatabaseResolver::resolve($joomlaDatabase, $databaseSelector);
            $synchronizer = new GoogleCalendarMatchSynchronizer($db);
            $synchronizer->synchronize($matchIds, $projectId, $calendarId);

            $this->setRedirect(
                $redirect,
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCH_CTRL_ADD_GOOGLE_EVENT'),
                'message'
            );

            return true;
        } catch (\Throwable $exception) {
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::ERROR, 'jsmerror');
            $this->setRedirect($redirect, Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), 'error');

            return false;
        }
    }

    /**
     * Open the legacy press-report editor for an authorised match.
     * @return mixed Parent controller display result.
     */
    public function pressebericht()
    {
        $this->assertMatchPermission('core.edit');

        $input = $this->app->getInput();
        $input->set('hidemainmenu', 1);
        $input->set('layout', 'pressebericht');
        $input->set('view', 'match');
        $input->set('edit', true);

        return parent::display();
    }

    /**
     * Upload and validate a press-report attachment for the match.
     * Requires component edit permission and POST token, verifies upload
     * size and location and redirects to the report or an error page.
     * @return bool Whether the press report was saved.
     */
    public function savepressebericht()
    {
        $this->assertMatchWritePermission('core.edit');

        $input = $this->app->getInput();
        $matchId = $input->getInt('match_id', $input->getInt('id', 0));
        $upload = (array) $input->files->get('import_package', [], 'array');
        $failureRedirect = 'index.php?option=com_sportsmanagement&view=match&layout=pressebericht'
            . '&tmpl=component&id=' . $matchId;
        $successRedirect = 'index.php?option=com_sportsmanagement&view=match&layout=readpressebericht'
            . '&tmpl=component&match_id=' . $matchId;

        if ($matchId <= 0
            || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || empty($upload['tmp_name'])
            || !is_uploaded_file((string) $upload['tmp_name'])) {
            $this->setRedirect(
                $failureRedirect,
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD'),
                'error'
            );

            return false;
        }

        $model = $this->getModel('Match', 'Administrator', ['ignore_request' => true]);
        if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel
            || !$model->getMatchData($matchId)) {
            $this->setRedirect($failureRedirect, Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 'error');
            return false;
        }

        $originalName = basename(str_replace('\\', '/', (string) ($upload['name'] ?? '')));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($extension, ['zip', 'csv'], true)) {
            $this->setRedirect(
                $failureRedirect,
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_WRONG_EXTENSION'),
                'error'
            );

            return false;
        }

        $uploadSize = (int) ($upload['size'] ?? 0);
        $maxBytes = $this->maxPressReportBytes();

        if ($uploadSize <= 0 || $uploadSize > $maxBytes) {
            $this->setRedirect(
                $failureRedirect,
                Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD'),
                'error'
            );

            return false;
        }

        $targetDirectory = JPATH_SITE
            . DIRECTORY_SEPARATOR . 'media'
            . DIRECTORY_SEPARATOR . 'com_sportsmanagement'
            . DIRECTORY_SEPARATOR . 'pressebericht';

        if (!Folder::exists($targetDirectory) && !Folder::create($targetDirectory)) {
            $this->setRedirect(
                $failureRedirect,
                Text::_('JLIB_FILESYSTEM_ERROR_FOLDER_CREATE'),
                'error'
            );

            return false;
        }

        try {
            $token = bin2hex(random_bytes(12));
        } catch (\Throwable $exception) {
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::ERROR, 'jsmerror');
            $this->setRedirect($failureRedirect, Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), 'error');

            return false;
        }

        $temporaryDirectory = JPATH_SITE . DIRECTORY_SEPARATOR . 'tmp'
            . DIRECTORY_SEPARATOR . 'sportsmanagement-pressebericht-' . $token;

        if (!Folder::create($temporaryDirectory)) {
            $this->setRedirect(
                $failureRedirect,
                Text::_('JLIB_FILESYSTEM_ERROR_FOLDER_CREATE'),
                'error'
            );

            return false;
        }

        $stagedUpload = $temporaryDirectory . DIRECTORY_SEPARATOR . 'upload.' . $extension;
        $sourceReport = null;

        try {
            if (!File::upload((string) $upload['tmp_name'], $stagedUpload)) {
                throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD'));
            }

            if ($extension === 'csv') {
                $sourceReport = $stagedUpload;
            } else {
                $extractDirectory = $temporaryDirectory . DIRECTORY_SEPARATOR . 'extracted';

                if (!Folder::create($extractDirectory)) {
                    throw new \RuntimeException(Text::_('JLIB_FILESYSTEM_ERROR_FOLDER_CREATE'));
                }

                $archive = new Archive();

                if ($archive->extract($stagedUpload, $extractDirectory) === false) {
                    throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_EXTRACT_ERROR'));
                }

                $candidates = Folder::files($extractDirectory, '\.jlg$', true, true);

                foreach ($candidates as $candidate) {
                    if ($this->isSafePressReportPath($extractDirectory, (string) $candidate)
                        && $this->isValidPressReportFile((string) $candidate, $maxBytes)) {
                        $sourceReport = (string) $candidate;
                        break;
                    }
                }

                if ($sourceReport === null) {
                    throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_EXTRACT_NOJLG'));
                }
            }

            if (!$this->isValidPressReportFile($sourceReport, $maxBytes)) {
                throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_CANT_UPLOAD'));
            }

            $target = $targetDirectory . DIRECTORY_SEPARATOR . $matchId . '.jlg';
            $replacement = $targetDirectory . DIRECTORY_SEPARATOR . '.' . $matchId . '-' . $token . '.jlg';

            if (!File::copy($sourceReport, $replacement)) {
                throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_RENAME_FAILED'));
            }

            // Replace within the same directory without deleting the previous report first.
            if (!@rename($replacement, $target)) {
                File::delete($replacement);
                throw new \RuntimeException(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_IMPORT_CTRL_RENAME_FAILED'));
            }
        } catch (\Throwable $exception) {
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::WARNING, 'jsmerror');
            $this->setRedirect($failureRedirect, Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), 'error');

            return false;
        } finally {
            if (Folder::exists($temporaryDirectory)) {
                try {
                    Folder::delete($temporaryDirectory);
                } catch (\Throwable $cleanupException) {
                    Log::add(__METHOD__ . ': cleanup failed: ' . $cleanupException->getMessage(), Log::WARNING, 'jsmerror');
                }
            }
        }

        $this->setRedirect($successRedirect);

        return true;
    }

    /**
     * Confirm a previously prepared press report through the native controller.
     * Persistence remains delegated to the historical import model.
     */
    public function confirmpressreport(): void
    {
        $this->assertMatchWritePermission('core.edit');
        $input = $this->app->getInput();
        $matchId = $input->post->getInt('match_id', 0);
        if ($matchId <= 0) {
            throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
        }

        $input->set('match_id', $matchId);
        $redirect = 'index.php?option=com_sportsmanagement&view=match&layout=pressebericht&tmpl=component&id=' . $matchId;
        $stateKey = 'com_sportsmanagement.pressreport.' . $matchId;

        try {
            $this->selectedMatchDatabaseSelector();
            $model = $this->getModel('Match', 'Administrator', ['ignore_request' => true]);
            if (!$model instanceof \Diddipoeler\Component\SportsManagement\Administrator\Model\MatchModel
                || !$model->getMatchData($matchId)
                || !is_array($this->app->getUserState($stateKey))) {
                throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 400);
            }
            $import = PressReportImportService::legacyImportModel();
            $import->savePressebericht($input->post->getArray());
            $this->app->setUserState($stateKey, null);
            $this->setRedirect($redirect, Text::_('JSAVED'), 'message');
        } catch (\Throwable $exception) {
            $this->app->setUserState($stateKey, null);
            Log::add(__METHOD__ . ': ' . $exception->getMessage(), Log::ERROR, 'jsmerror');
            $this->setRedirect($redirect, Text::_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), 'error');
        }
    }

    /**
     * Protect legacy administrator actions which bypass FormController::save().
     */
    private function assertMatchWritePermission(string $permission): void
    {
        if (!Session::checkToken('post')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $this->assertMatchPermission($permission);
    }

    /**
     * Require a valid Joomla identity with the requested component ACL.
     * @param string $permission Required component permission.
     * @return void
     * @throws \RuntimeException If access is denied.
     */
    private function assertMatchPermission(string $permission): void
    {
        $identity = $this->app->getIdentity();

        if ($identity === null || !$identity->authorise($permission, 'com_sportsmanagement')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /**
     * Resolve a validated database choice for privileged match operations.
     *
     * Reads the unfiltered request selector, falling back to the stored
     * administrator preference only when no request choice exists. Joomla's
     * getInt() would silently convert malformed values such as "1junk" to
     * external database mode 1. Reject such values before copying fixtures
     * or synchronising Google Calendar. Only modes 0 and 1 are supported,
     * including zero-padded legacy radio-button strings.
     *
     * @return int Joomla database mode zero or external database mode one.
     * @throws \InvalidArgumentException When the selected mode is invalid.
     */
    private function selectedMatchDatabaseSelector(): int
    {
        $input = $this->app->getInput();
        $requested = $input->get('cfg_which_database', null, 'raw');
        $value = $requested ?? $this->app->getUserState(
            'com_sportsmanagement.cfg_which_database',
            0
        );

        if (is_int($value) && ($value === 0 || $value === 1)) {
            return $value;
        }

        if (is_string($value) && strlen($value) <= 64
            && preg_match('/^0*([01])$/D', $value, $matches) === 1) {
            return (int) $matches[1];
        }

        throw new \InvalidArgumentException('Invalid SportsManagement match database selector.', 400);
    }

    /**
     * Obtain Joomla's database interface through its dependency container.
     * @return DatabaseInterface Valid Joomla database service.
     * @throws \RuntimeException If the service is unavailable.
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement match database service is unavailable.', 500);
        }

        return $database;
    }

    /**
     * Return the upload size cap for match press-report attachments.
     * Honours component media settings up to the maximum supported size.
     * @return int Maximum accepted uploaded file size in bytes.
     */
    private function maxPressReportBytes(): int
    {
        $configured = (int) ComponentHelper::getParams('com_media')->get('upload_maxsize', 10);

        if ($configured <= 0) {
            return 10 * 1024 * 1024;
        }

        $bytes = $configured >= 1024 * 1024
            ? $configured
            : $configured * 1024 * 1024;

        return min($bytes, self::MAX_PRESS_REPORT_BYTES);
    }

    /**
     * Check whether a press report resolves beneath the trusted folder.
     * Uses real paths to reject traversal and links outside the base path.
     * @param string $baseDirectory Trusted destination directory.
     * @param string $candidate Candidate report file path.
     * @return bool True for an existing regular file beneath the directory.
     */
    private function isSafePressReportPath(string $baseDirectory, string $candidate): bool
    {
        $base = realpath($baseDirectory);
        $path = realpath($candidate);

        if ($base === false || $path === false || !is_file($path)) {
            return false;
        }

        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $path = str_replace('\\', '/', $path);

        return str_starts_with($path, $base);
    }

    /**
     * Check basic file size and content properties for a press report.
     * Rejects empty, oversized, unreadable and binary-like uploads.
     * @param string $path Uploaded press report filename.
     * @param int $maxBytes Configured upload size limit.
     * @return bool True for a valid report file.
     */
    private function isValidPressReportFile(string $path, int $maxBytes): bool
    {
        return PressReportImportService::isValidFile($path, $maxBytes);
    }
}
