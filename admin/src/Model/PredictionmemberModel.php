<?php
/**
 * Joomla 5/6 administrator model for prediction-game members.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\PredictionmemberTable;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Date\Date;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/** Native Joomla 5/6 administrator model for prediction-game members. */
final class PredictionmemberModel extends SportsManagementAdminModel
{
    /**
     * Load the prediction member form from the administrator form paths.
     * @param array $data Existing form data.
     * @param bool $loadData Whether to load stored form values.
     * @return mixed
     */
    public function getForm($data = [], $loadData = true)
    {
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/forms');
        Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/models/forms');

        return $this->loadForm(
            'com_sportsmanagement.predictionmember',
            'predictionmember',
            ['control' => 'jform', 'load_data' => $loadData]
        );
    }

    /**
     * Resolve the native prediction member table.
     * @param string $type Requested table type.
     * @param string $prefix Legacy table namespace.
     * @param array $config Optional table configuration.
     * @return mixed
     */
    public function getTable($type = 'predictionmember', $prefix = 'sportsmanagementTable', $config = [])
    {
        if (strcasecmp((string) $type, 'predictionmember') === 0) {
            $table = new PredictionmemberTable($this->getDatabase(), true);
            if (method_exists($this, 'shouldUseExceptions') && $this->shouldUseExceptions()) {
                $table->setUseExceptions(true);
            }
            return $table;
        }

        return parent::getTable($type, $prefix, $config);
    }

    /** Add selected Joomla users to a prediction game, preserving existing members. */
    public function save_memberlist(array $memberIds = [], int $predictionId = 0): int
    {
        $app = $this->administratorApplication();
        $input = $app->getInput();

        if (!$memberIds) {
            $memberIds = (array) $input->post->get('prediction_members', [], 'array');
        }

        if ($predictionId <= 0) {
            $predictionId = $input->post->getInt('cid');
        }

        $memberIds = $this->normaliseIds($memberIds);

        if ($predictionId <= 0 || !$memberIds) {
            // A malformed administrator write must not be reported as successful.
            return 1;
        }

        $db = $this->getDatabase();
        $date = (new Date())->toSql();
        $userId = (int) $app->getIdentity()->id;
        $errors = 0;

        foreach ($memberIds as $memberId) {
            try {
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__sportsmanagement_prediction_member'))
                    ->where($db->quoteName('prediction_id') . ' = :memberPredictionId')
                    ->where($db->quoteName('user_id') . ' = :memberUserId')
                    ->bind(':memberPredictionId', $predictionId, ParameterType::INTEGER)
                    ->bind(':memberUserId', $memberId, ParameterType::INTEGER);
                $db->setQuery($query);

                if ((int) $db->loadResult() > 0) {
                    continue;
                }

                $record = (object) [
                    'prediction_id' => $predictionId,
                    'user_id' => $memberId,
                    'registerDate' => $date,
                    'approved' => 1,
                    'fav_team' => '',
                    'champ_tipp' => '',
                    'final4_tipp' => '',
                    'modified' => $date,
                    'modified_by' => $userId,
                ];
                $db->insertObject('#__sportsmanagement_prediction_member', $record);
            } catch (\Throwable $e) {
                $app->enqueueMessage(
                    Text::sprintf(
                        'COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED',
                        $e->getCode(),
                        $e->getMessage()
                    ),
                    'error'
                );
                $errors++;
            }
        }

        return $errors;
    }

    /** Send prediction reminder content through Joomla's current mailer factory. */
    public function sendEmailtoMembers($cid, $prediction_id): int
    {
        $memberIds = $this->normaliseIds((array) $cid);
        $predictionId = (int) $prediction_id;

        if (!$memberIds || $predictionId <= 0) {
            return 0;
        }

        // Never send reminders for member IDs belonging to another game.
        $memberIds = $this->predictionMemberIdsForGame($memberIds, $predictionId);
        if (!$memberIds) {
            return 0;
        }

        $entryConfig = $this->getPredictionTemplateConfig($predictionId, 'predictionentry');
        $overallConfig = $this->getPredictionTemplateConfig($predictionId, 'predictionoverall');
        $configPrediction = array_merge($overallConfig, $entryConfig);
        $predictionProject = $this->getFirstPredictionProject($predictionId);
        $predictionGame = $this->getPredictionGame($predictionId);
        $projectIds = $this->getPredictionProjectIds($predictionId);

        if (!$predictionProject || !$predictionGame || !$projectIds) {
            return 0;
        }

        $app = $this->administratorApplication();
        $componentParams = ComponentHelper::getParams('com_sportsmanagement');
        $reminderText = (string) $componentParams->get('pred_reminder_mail_text', '');
        $config = Factory::getContainer()->get('config');
        $senderEmail = (string) $config->get('mailfrom');
        $senderName = (string) $config->get('fromname');
        $mailerFactory = Factory::getContainer()->get(MailerFactoryInterface::class);
        $sent = 0;

        foreach ($memberIds as $memberId) {
            $member = $this->getPredictionMemberContact($memberId);

            if (!$member || empty($member->email)) {
                continue;
            }

            $reminderFound = 0;
            $fromDate = '';
            $projectCount = 0;
            $body = '<html>';

            foreach ($projectIds as $projectId) {
                $settings = $this->getPredictionProjectSettings($predictionId, $projectId);

                if (!$settings) {
                    continue;
                }

                $matches = $this->getPredictionGamesMatches($predictionId, $projectId, (int) $member->user_id);
                $totalPoints = 0;
                $lastMatch = null;
                $body .= "<table class='table' width='100%' cellpadding='0' cellspacing='0'>";
                $body .= '<tr>';
                $body .= "<th class='sectiontableheader' style='text-align:left;'>" . Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_DATE_TIME') . '</th>';
                $body .= "<th class='sectiontableheader' style='text-align:left;' colspan='5'>" . Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_MATCH') . '</th>';
                $body .= "<th class='sectiontableheader' style='text-align:left;'>" . Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_RESULT') . '</th>';
                $body .= "<th class='sectiontableheader' style='text-align:left;'>" . Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_YOURS') . '</th>';
                $body .= "<th class='sectiontableheader' style='text-align:left;'>" . Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_POINTS') . '</th>';
                $body .= '</tr>';
                $rowIndex = 0;

                foreach ($matches as $result) {
                    $lastMatch = $result;
                    $resultHome = isset($result->team1_result) ? $result->team1_result : '-';
                    $resultAway = isset($result->team2_result) ? $result->team2_result : '-';

                    if (isset($result->team1_result_decision)) {
                        $resultHome = $result->team1_result_decision;
                    }

                    if (isset($result->team2_result_decision)) {
                        $resultAway = $result->team2_result_decision;
                    }

                    if ($resultHome !== '-' || $resultAway !== '-') {
                        continue;
                    }

                    if (
                        ((int) $predictionProject->mode === 0
                            && (isset($result->tipp_home) || isset($result->tipp_away)))
                        || ((int) $predictionProject->mode === 1 && isset($result->tipp))
                    ) {
                        continue;
                    }

                    $reminderFound++;
                    $class = $rowIndex === 0 ? 'sectiontableentry1' : 'sectiontableentry2';
                    $body .= "<tr class='" . $class . "'>";
                    $body .= "<td class='td_c'>" . HTMLHelper::date($result->match_date, 'd.m.Y H:i', false) . ' - </td>';
                    $body .= "<td nowrap='nowrap' class='td_r'>" . htmlspecialchars((string) $result->home_name) . '</td>';
                    $body .= "<td nowrap='nowrap' class='td_c'>" . $this->teamLogo((string) $result->home_logo_big, (string) $result->home_name) . '</td>';
                    $body .= "<td nowrap='nowrap' class='td_c'><b>-</b></td>";
                    $body .= "<td nowrap='nowrap' class='td_c'>" . $this->teamLogo((string) $result->away_logo_big, (string) $result->away_name) . '</td>';
                    $body .= "<td nowrap='nowrap' class='td_l'>" . htmlspecialchars((string) $result->away_name) . '</td>';
                    $body .= "<td class='td_c'>" . $resultHome . '-' . $resultAway . '</td>';
                    $body .= "<td class='td_c'>";

                    if ((int) $predictionProject->mode === 0) {
                        $body .= (string) $result->tipp_home
                            . (string) ($configPrediction['seperator'] ?? ':')
                            . (string) $result->tipp_away;
                    } else {
                        $body .= (string) $result->tipp;
                    }

                    $points = $this->calculatePredictionPoints($settings, $result);
                    $totalPoints += $points;
                    $body .= "</td><td class='td_c'>" . $points . '</td></tr>';

                    if (!empty($configPrediction['show_tipp_tendence'])) {
                        $totalCount = $this->getTippCount($predictionId, $projectId, (int) $result->id, 3);
                        $homeCount = $this->getTippCount($predictionId, $projectId, (int) $result->id, 1);
                        $awayCount = $this->getTippCount($predictionId, $projectId, (int) $result->id, 2);
                        $drawCount = $this->getTippCount($predictionId, $projectId, (int) $result->id, 0);
                        $percentageH = $totalCount > 0 ? round($homeCount * 100 / $totalCount, 2) : 0;
                        $percentageD = $totalCount > 0 ? round($drawCount * 100 / $totalCount, 2) : 0;
                        $percentageA = $totalCount > 0 ? round($awayCount * 100 / $totalCount, 2) : 0;
                        $body .= "<tr class='tipp_tendence'><td class='td_c'>&nbsp;</td><td class='td_l' colspan='8'>";
                        $body .= Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_PERCENT_HOME_WIN', $percentageH, $homeCount) . '<br />';
                        $body .= Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_PERCENT_DRAW', $percentageD, $drawCount) . '<br />';
                        $body .= Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_PERCENT_AWAY_WIN', $percentageA, $awayCount);
                        $body .= '</td></tr>';
                    }

                    $rowIndex = 1 - $rowIndex;
                }

                if ($lastMatch) {
                    if ($projectCount > 0) {
                        $fromDate .= ' und ';
                    }

                    $fromDate .= HTMLHelper::date($lastMatch->round_date_first, 'd.m.Y', false)
                        . '-' . HTMLHelper::date($lastMatch->round_date_last, 'd.m.Y', false);
                }

                $body .= "<tr><td colspan='8'>&nbsp;</td><td class='td_c'>"
                    . Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_TOTAL_POINTS_COUNT', $totalPoints)
                    . '</td></tr></table>';
                $projectCount++;
            }

            $body .= '</html><br>';

            if ($reminderFound <= 0) {
                continue;
            }

            $message = str_replace(
                ['[PREDICTIONMEMBER]', '[PREDICTIONRESULTS]', '[FROMDATE]', '[PREDICTIONENTRIES]', '[PREDICTIONADMIN]'],
                [(string) $member->username, $body, $fromDate, '', (string) $config->get('sitename')],
                $reminderText
            );

            try {
                $mailer = $mailerFactory->createMailer();

                if (method_exists($mailer, 'isHTML')) {
                    $mailer->isHTML(true);
                }

                $mailer->setSender($senderEmail, $senderName);
                $mailer->addRecipient((string) $member->email);
                $mailer->setSubject(Text::sprintf(
                    'COM_SPORTSMANAGEMENT_EMAIL_PREDICTION_REMINDER_TIPS_RESULTS',
                    (string) $predictionGame->name
                ));
                $mailer->setBody($message);
                $mailer->send();
                $app->enqueueMessage(
                    Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_MAIL_SEND_OK', (string) $member->email),
                    'notice'
                );
                $sent++;
            } catch (\Throwable $e) {
                $app->enqueueMessage($e->getMessage(), 'error');
            }
        }

        return $sent;
    }

    /**
     * List prediction groups for member selection.
     * @return array<int,object>
     */
    public function getPredictionGroups(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('id'),
                $db->quoteName('name', 'text'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_groups'))
            ->order($db->quoteName('name') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /** Update approval state and notify the affected prediction members. */
    public function publishpredmembers($cid = [], $publish = 1, $predictionGameID = 0): bool
    {
        $ids = $this->normaliseIds((array) $cid);

        $predictionId = (int) $predictionGameID;
        if ($predictionId <= 0 || !$ids) {
            return false;
        }

        // Reject foreign member IDs, but treat a valid no-op approval as success.
        $ids = $this->predictionMemberIdsForGame($ids, $predictionId);
        if (!$ids) {
            return false;
        }

        $app = $this->administratorApplication();
        $db = $this->getDatabase();
        $userId = (int) $app->getIdentity()->id;
        $approved = (int) $publish === 1 ? 1 : 0;

        // Only notify members whose state can actually change. Other users'
        // checkouts and already-approved members must not receive false mail.
        $ids = $this->predictionMembersEligibleForApproval($ids, $predictionId, $approved, $userId);
        if (!$ids) {
            return true;
        }
        $query = $db->createQuery()
            ->update($db->quoteName('#__sportsmanagement_prediction_member'))
            ->set($db->quoteName('approved') . ' = :approved')
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :publishPredictionId')
            ->where('(' . $db->quoteName('checked_out') . ' = 0 OR ' . $db->quoteName('checked_out') . ' = :publishUserId)')
            ->where($db->quoteName('approved') . ' <> :previousApprovalState')
            ->bind(':approved', $approved, ParameterType::INTEGER)
            ->bind(':previousApprovalState', $approved, ParameterType::INTEGER)
            ->bind(':publishPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':publishUserId', $userId, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return false;
        }

        $this->sendApprovalStateMails($ids, (int) $publish === 1, $predictionId);

        return true;
    }

    /**
     * Delete selected prediction members for one game.
     * @param array $cid Member IDs.
     * @param int $predictionId Prediction game ID.
     * @return bool
     */
    public function deletePredictionMembers($cid = [], $predictionId = 0): bool
    {
        $ids = $this->normaliseIds((array) $cid);
        $predictionId = (int) $predictionId;

        if ($predictionId <= 0 || !$ids) {
            return false;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->delete($db->quoteName('#__sportsmanagement_prediction_member'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :deletePredictionId')
            ->bind(':deletePredictionId', $predictionId, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();
            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());
            return false;
        }
    }

    /**
     * Delete stored tips belonging to selected prediction members.
     * @param array $cid Member IDs.
     * @param int $prediction_id Prediction game ID.
     * @return bool
     */
    public function deletePredictionResults($cid = [], $prediction_id = 0): bool
    {
        $memberIds = $this->normaliseIds((array) $cid);
        $predictionId = (int) $prediction_id;

        if (!$memberIds || $predictionId <= 0) {
            return true;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('user_id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_member'))
            ->whereIn($db->quoteName('id'), $memberIds, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :deleteMemberPredictionId')
            ->bind(':deleteMemberPredictionId', $predictionId, ParameterType::INTEGER);
        $db->setQuery($query);
        $userIds = $this->normaliseIds($db->loadColumn() ?: []);

        if (!$userIds) {
            return true;
        }

        $query = $db->createQuery()
            ->delete($db->quoteName('#__sportsmanagement_prediction_result'))
            ->whereIn($db->quoteName('user_id'), $userIds, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :deleteResultPredictionId')
            ->bind(':deleteResultPredictionId', $predictionId, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();

            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return false;
        }
    }

    /**
     * Send approval or rejection notices to prediction members.
     * @param array<int> $memberIds Prediction member IDs.
     * @param bool $approved Whether membership was approved.
     * @param int $predictionGameId Prediction game ID.
     * @return void
     */
    private function sendApprovalStateMails(array $memberIds, bool $approved, int $predictionGameId): void
    {
        $config = Factory::getContainer()->get('config');
        $mailerFactory = Factory::getContainer()->get(MailerFactoryInterface::class);
        $senderEmail = (string) $config->get('mailfrom');
        $senderName = (string) $config->get('fromname');
        $bcc = array_values(array_unique(array_merge(
            $this->getSystemMailRecipients(),
            $this->getPredictionAdminEmails($predictionGameId)
        )));

        foreach ($memberIds as $memberId) {
            $memberEmails = $this->getPredictionMemberEmails($memberId);

            if (!$memberEmails) {
                continue;
            }

            try {
                $mailer = $mailerFactory->createMailer();
                $mailer->setSender($senderEmail, $senderName);

                foreach ($memberEmails as $memberEmail) {
                    $mailer->addRecipient($memberEmail);
                }

                foreach ($bcc as $bccEmail) {
                    $mailer->addBcc($bccEmail);
                }

                $mailer->setSubject(Text::_($approved
                    ? 'COM_SPORTSMANAGEMENT_ADMIN_PMEMBER_MODEL_APPROVED'
                    : 'COM_SPORTSMANAGEMENT_ADMIN_PMEMBER_MODEL_REJECTED'
                ));
                $mailer->setBody(Text::_($approved
                    ? 'COM_SPORTSMANAGEMENT_ADMIN_PMEMBER_MODEL_REQ_APPROVED'
                    : 'COM_SPORTSMANAGEMENT_ADMIN_PMEMBER_MODEL_APPROVEMENT_REJECTED'
                ));
                $mailer->send();
            } catch (\Throwable $e) {
                // Mail transport details can contain personal data or credentials.
                Log::add(__METHOD__ . ': mail delivery failed (' . get_class($e) . ')', Log::ERROR, 'jsmerror');
                $this->administratorApplication()->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            }
        }
    }

    /**
     * Load user contact details for a prediction member.
     * @param int $memberId Member ID.
     * @return object|null
     */
    private function getPredictionMemberContact(int $memberId): ?object
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('pm.user_id'),
                $db->quoteName('u.email'),
                $db->quoteName('u.username'),
            ])
            ->from($db->quoteName('#__sportsmanagement_prediction_member', 'pm'))
            ->join(
                'INNER',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pm.user_id')
            )
            ->where($db->quoteName('pm.id') . ' = :contactMemberId')
            ->where($db->quoteName('u.block') . ' = 0')
            ->bind(':contactMemberId', $memberId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * Collect email addresses for a prediction member.
     * @param int $memberId Member ID.
     * @return array<int,string>
     */
    private function getPredictionMemberEmails(int $memberId): array
    {
        $member = $this->getPredictionMemberContact($memberId);

        return $member && !empty($member->email) ? [(string) $member->email] : [];
    }

    /**
     * Load Joomla accounts enabled for system mail.
     * @return array<int,string>
     */
    private function getSystemMailRecipients(): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('email'))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('sendEmail') . ' = 1')
            ->where($db->quoteName('block') . ' = 0')
            ->where($db->quoteName('email') . ' <> ' . $db->quote(''));
        $db->setQuery($query);

        return array_values(array_filter(array_map('strval', $db->loadColumn() ?: [])));
    }

    /**
     * Read administrator email addresses for a prediction game.
     * @param int $predictionGameId Game ID.
     * @return array<int,string>
     */
    private function getPredictionAdminEmails(int $predictionGameId): array
    {
        if ($predictionGameId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('u.email'))
            ->from($db->quoteName('#__sportsmanagement_prediction_admin', 'pa'))
            ->join(
                'INNER',
                $db->quoteName('#__users', 'u')
                . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('pa.user_id')
            )
            ->where($db->quoteName('pa.prediction_id') . ' = :adminEmailPredictionId')
            ->where($db->quoteName('u.block') . ' = 0')
            ->bind(':adminEmailPredictionId', $predictionGameId, ParameterType::INTEGER)
            ->where($db->quoteName('u.email') . ' <> ' . $db->quote(''));
        $db->setQuery($query);

        return array_values(array_filter(array_map('strval', $db->loadColumn() ?: [])));
    }

    /**
     * Find the first linked project of a prediction game.
     * @param int $predictionId Game ID.
     * @return object|null
     */
    private function getFirstPredictionProject(int $predictionId): ?object
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_prediction_project'))
            ->where($db->quoteName('prediction_id') . ' = :projectPredictionId')
            ->bind(':projectPredictionId', $predictionId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * Read the settings for one linked prediction project.
     * @param int $predictionId Game ID.
     * @param int $projectId Project ID.
     * @return object|null
     */
    private function getPredictionProjectSettings(int $predictionId, int $projectId): ?object
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_prediction_project'))
            ->where($db->quoteName('prediction_id') . ' = :settingsPredictionId')
            ->where($db->quoteName('project_id') . ' = :settingsProjectId')
            ->bind(':settingsPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':settingsProjectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * Load the selected prediction game record.
     * @param int $predictionId Game ID.
     * @return object|null
     */
    private function getPredictionGame(int $predictionId): ?object
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_prediction_game'))
            ->where($db->quoteName('id') . ' = :gamePredictionId')
            ->bind(':gamePredictionId', $predictionId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return $db->loadObject() ?: null;
    }

    /**
     * List project IDs attached to a prediction game.
     * @param int $predictionId Game ID.
     * @return array<int>
     */
    private function getPredictionProjectIds(int $predictionId): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('project_id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_project'))
            ->where($db->quoteName('prediction_id') . ' = :projectPredictionId')
            ->bind(':projectPredictionId', $predictionId, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');
        $db->setQuery($query);

        return $this->normaliseIds($db->loadColumn() ?: []);
    }

    /**
     * Merge template configuration values for a prediction game.
     * @param int $predictionId Game ID.
     * @param string $template Template identifier.
     * @return array
     */
    private function getPredictionTemplateConfig(int $predictionId, string $template): array
    {
        $db = $this->getDatabase();
        $loadParams = function (int $gameId) use ($db, $template): string {
            if ($gameId <= 0) {
                return '';
            }

            $query = $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__sportsmanagement_prediction_template'))
                ->where($db->quoteName('template') . ' = :templateName')
                ->where($db->quoteName('prediction_id') . ' = :templatePredictionId')
                ->bind(':templateName', $template, ParameterType::STRING)
                ->bind(':templatePredictionId', $gameId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);

            return (string) $db->loadResult();
        };

        $params = $loadParams($predictionId);

        if ($params === '') {
            $query = $db->createQuery()
                ->select($db->quoteName('master_template'))
                ->from($db->quoteName('#__sportsmanagement_prediction_game'))
                ->where($db->quoteName('id') . ' = :masterPredictionId')
                ->bind(':masterPredictionId', $predictionId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);
            $masterTemplateId = (int) $db->loadResult();
            $params = $loadParams($masterTemplateId);
        }

        if ($params === '') {
            return [];
        }

        $registry = new Registry();
        $registry->loadString($params);
        $values = $registry->toArray();

        if ($template === 'predictionoverall' && !array_key_exists('sort_order_1', $values)) {
            $values['sort_order_1'] = 'points';
            $values['sort_order_2'] = 'correct_tipps';
            $values['sort_order_3'] = 'correct_diffs';
            $values['sort_order_4'] = 'correct_tend';
            $values['sort_order_5'] = 'count_tipps_p';
        }

        return $values;
    }

    /**
     * Read game matches and user tips for a linked project.
     * @param int $predictionId Game ID.
     * @param int $projectId Project ID.
     * @param int $userId Joomla user ID.
     * @return array<int,object>
     */
    private function getPredictionGamesMatches(int $predictionId, int $projectId, int $userId): array
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('m.id'),
                $db->quoteName('m.match_date'),
                $db->quoteName('m.team1_result'),
                $db->quoteName('m.team2_result'),
                $db->quoteName('m.team1_result_decision'),
                $db->quoteName('m.team2_result_decision'),
                $db->quoteName('r.round_date_first'),
                $db->quoteName('r.round_date_last'),
                $db->quoteName('pr.tipp'),
                $db->quoteName('pr.tipp_home'),
                $db->quoteName('pr.tipp_away'),
                $db->quoteName('pr.joker'),
                $db->quoteName('t1.name', 'home_name'),
                $db->quoteName('t2.name', 'away_name'),
                $db->quoteName('c1.logo_big', 'home_logo_big'),
                $db->quoteName('c2.logo_big', 'away_logo_big'),
            ])
            ->from($db->quoteName('#__sportsmanagement_match', 'm'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_prediction_result', 'pr')
                . ' ON ' . $db->quoteName('pr.match_id') . ' = ' . $db->quoteName('m.id')
                . ' AND ' . $db->quoteName('pr.prediction_id') . ' = :matchPredictionId'
                . ' AND ' . $db->quoteName('pr.user_id') . ' = :matchUserId'
                . ' AND ' . $db->quoteName('pr.project_id') . ' = :matchResultProjectId')
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt1') . ' ON ' . $db->quoteName('m.projectteam1_id') . ' = ' . $db->quoteName('pt1.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_team', 'pt2') . ' ON ' . $db->quoteName('m.projectteam2_id') . ' = ' . $db->quoteName('pt2.id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st1') . ' ON ' . $db->quoteName('st1.id') . ' = ' . $db->quoteName('pt1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_season_team_id', 'st2') . ' ON ' . $db->quoteName('st2.id') . ' = ' . $db->quoteName('pt2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't1') . ' ON ' . $db->quoteName('t1.id') . ' = ' . $db->quoteName('st1.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_team', 't2') . ' ON ' . $db->quoteName('t2.id') . ' = ' . $db->quoteName('st2.team_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c1') . ' ON ' . $db->quoteName('c1.id') . ' = ' . $db->quoteName('t1.club_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_club', 'c2') . ' ON ' . $db->quoteName('c2.id') . ' = ' . $db->quoteName('t2.club_id'))
            ->where($db->quoteName('r.project_id') . ' = :matchRoundProjectId')
            ->where($db->quoteName('m.published') . ' = 1')
            ->where($db->quoteName('m.match_date') . ' <> ' . $db->quote('0000-00-00 00:00:00'))
            ->where('(' . $db->quoteName('m.cancel') . ' IS NULL OR ' . $db->quoteName('m.cancel') . ' = 0)')
            ->bind(':matchPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':matchUserId', $userId, ParameterType::INTEGER)
            ->bind(':matchResultProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':matchRoundProjectId', $projectId, ParameterType::INTEGER)
            ->order($db->quoteName('m.match_date') . ' ASC');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * Count matching prediction tips for a game and match.
     * @param int $predictionId Game ID.
     * @param int $projectId Project ID.
     * @param int $matchId Match ID.
     * @param int $type Tip type.
     * @return int
     */
    private function getTippCount(int $predictionId, int $projectId, int $matchId, int $type): int
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__sportsmanagement_prediction_result'))
            ->where($db->quoteName('prediction_id') . ' = :tipPredictionId')
            ->where($db->quoteName('project_id') . ' = :tipProjectId')
            ->where($db->quoteName('match_id') . ' = :tipMatchId')
            ->bind(':tipPredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':tipProjectId', $projectId, ParameterType::INTEGER)
            ->bind(':tipMatchId', $matchId, ParameterType::INTEGER);

        if ($type === 3) {
            $query->where($db->quoteName('tipp') . ' IS NOT NULL');
        } else {
            $tipType = (string) $type;
            $query->where($db->quoteName('tipp') . ' = :tipType')
                ->bind(':tipType', $tipType, ParameterType::STRING);
        }

        $db->setQuery($query);

        return (int) $db->loadResult();
    }

    /**
     * Calculate awarded points for an individual prediction result.
     * @param object $settings Scoring settings.
     * @param object $result Match and prediction result.
     * @return int
     */
    private function calculatePredictionPoints(object $settings, object $result): int
    {
        $resultHome = $result->team1_result ?? null;
        $resultAway = $result->team2_result ?? null;

        if ((int) $settings->mode === 1) {
            if ($resultHome === null || $resultAway === null || !isset($result->tipp)) {
                return 0;
            }

            if ($resultHome > $resultAway && (string) $result->tipp === '1') {
                return (int) $settings->points_tipp;
            }

            if ($resultHome < $resultAway && (string) $result->tipp === '2') {
                return (int) $settings->points_tipp;
            }

            if ($resultHome == $resultAway && (string) $result->tipp === '0') {
                return (int) $settings->points_tipp;
            }

            return 0;
        }

        $tipHome = $result->tipp_home ?? null;
        $tipAway = $result->tipp_away ?? null;

        if ($resultHome === null || $resultAway === null || $tipHome === null || $tipAway === null) {
            return 0;
        }

        $suffix = !empty($result->joker) ? '_joker' : '';

        if ($resultHome == $tipHome && $resultAway == $tipAway) {
            return (int) $settings->{'points_correct_result' . $suffix};
        }

        if ($resultHome == $resultAway && ($resultHome - $resultAway) == ($tipHome - $tipAway)) {
            return (int) $settings->{'points_correct_draw' . $suffix};
        }

        if (($resultHome - $resultAway) == ($tipHome - $tipAway)) {
            return (int) $settings->{'points_correct_diff' . $suffix};
        }

        if (
            (($resultHome - $resultAway) > 0 && ($tipHome - $tipAway) > 0)
            || (($resultHome - $resultAway) < 0 && ($tipHome - $tipAway) < 0)
        ) {
            return (int) $settings->{'points_correct_tendence' . $suffix};
        }

        return (int) $settings->{'points_tipp' . $suffix};
    }

    /**
     * Render a team logo with a safe placeholder when missing.
     * @param string $path Image path.
     * @param string $teamName Team display name.
     * @return string
     */
    private function teamLogo(string $path, string $teamName): string
    {
        if ($path === '' || !is_file(JPATH_ROOT . '/' . ltrim($path, '/'))) {
            $path = 'images/com_sportsmanagement/database/placeholders/placeholder_150.png';
        }

        $title = Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_LOGO_OF', $teamName);

        return HTMLHelper::_('image', Uri::root() . ltrim($path, '/'), $title, ['title' => $title, 'width' => 30]);
    }

    /**
     * Filter by game, desired state and checkout owner before writing and notifying.
     * Returned IDs must correspond to actual state transitions.
     */
    private function predictionMembersEligibleForApproval(
        array $ids,
        int $predictionId,
        int $approved,
        int $userId
    ): array {
        if (!$ids || $predictionId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_member'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :eligiblePredictionId')
            ->where('(' . $db->quoteName('checked_out') . ' = 0 OR ' . $db->quoteName('checked_out') . ' = :eligibleUserId)')
            ->where($db->quoteName('approved') . ' <> :eligibleState')
            ->bind(':eligiblePredictionId', $predictionId, ParameterType::INTEGER)
            ->bind(':eligibleUserId', $userId, ParameterType::INTEGER)
            ->bind(':eligibleState', $approved, ParameterType::INTEGER);

        $db->setQuery($query);

        return $this->normaliseIds($db->loadColumn() ?: []);
    }

    /** Select only members of the requested prediction game (also for outbound mail). */
    private function predictionMemberIdsForGame(array $ids, int $predictionId): array
    {
        if ($predictionId <= 0 || !$ids) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_prediction_member'))
            ->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
            ->where($db->quoteName('prediction_id') . ' = :selectedPredictionId')
            ->bind(':selectedPredictionId', $predictionId, ParameterType::INTEGER);

        $db->setQuery($query);

        return $this->normaliseIds($db->loadColumn() ?: []);
    }

    /**
     * Delete selected rows using a caller-controlled table and column.
     * @param string $table Internal database table.
     * @param string $column Internal ID column.
     * @param array<int> $ids IDs to delete.
     * @return bool
     */
    private function deleteByIds(string $table, string $column, array $ids): bool
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->delete($db->quoteName($table))
            ->whereIn($db->quoteName($column), $ids, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();

            return true;
        } catch (\Throwable $e) {
            $this->setError($e->getMessage());

            return false;
        }
    }

    /**
     * Validate and deduplicate positive prediction record identifiers.
     * @param array $ids Candidate record identifiers.
     * @return array<int>
     */
    private function normaliseIds(array $ids): array
    {
        $validIds = [];

        foreach (array_slice($ids, 0, 500) as $rawId) {
            if (!is_int($rawId) && !is_string($rawId)) {
                continue;
            }

            $value = trim((string) $rawId);

            if (strlen($value) > 20 || preg_match('/^[0-9]+$/D', $value) !== 1) {
                continue;
            }

            $digits = ltrim($value, '0');
            $id = $digits === '' ? false : filter_var($digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($id !== false) {
                $validIds[$id] = $id;
            }
        }

        return array_values($validIds);
    }
}
