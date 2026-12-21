<?php
/**
 * Native match-list save orchestration and post-commit notifications.
 *
 * @version    5.6.0
 * @author     diddipoeler, SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;
use Diddipoeler\Component\SportsManagement\Administrator\Model\TeamplayersModel;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\Database\DatabaseInterface;

final class MatchShortSaveCoordinator
{
    /**
     * Store the match-list updates and send notifications only after the commit.
     * The same driver is used by the writer, recipient lookup and referee notifier.
     * @param DatabaseInterface $db Resolved authorised SportsManagement database.
     * @param CMSApplicationInterface $app Active administrator client.
     * @param array $post Posted match-list form.
     * @return bool Whether database persistence completed.
     */
    public static function save(DatabaseInterface $db, CMSApplicationInterface $app, array $post): bool
    {
        try {
            $work = (new MatchShortSaveService($db))->save($post);
        } catch (\Throwable $error) {
            Log::add('SportsManagement short match save failed (' . get_class($error) . ').', Log::ERROR, 'jsmerror');
            $app->enqueueMessage(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 'error');
            return false;
        }

        if (!$work['dates'] && !$work['referees']) {
            return true;
        }

        try {
            $mailerFactory = Factory::getContainer()->get(MailerFactoryInterface::class);
            foreach ($work['dates'] as $change) {
                try {
                    self::notifyDateChange($db, $app, $mailerFactory, $change);
                } catch (\Throwable $error) {
                    Log::add('SportsManagement match date mail failed (' . get_class($error) . ').', Log::WARNING, 'jsmerror');
                }
            }
            $notifier = new MatchRefereeNotificationService($db, $mailerFactory, $app);
            foreach ($work['referees'] as $matchId => $assignments) {
                try {
                    $notifier->notifyNewAssignments((int) $matchId, $assignments);
                } catch (\Throwable $error) {
                    Log::add('SportsManagement referee mail failed (' . get_class($error) . ').', Log::WARNING, 'jsmerror');
                }
            }
        } catch (\Throwable $error) {
            Log::add('SportsManagement match notification service unavailable (' . get_class($error) . ').', Log::WARNING, 'jsmerror');
        }
        // A post-commit mail failure must not falsely report a rolled-back save.
        return true;
    }

    /**
     * Notify each configured favourite-team member about a committed date change.
     * Uses a fresh mailer per recipient to avoid accumulating addresses, and
     * reproduces the configured historical date/time placeholders.
     * @param DatabaseInterface $db Match operation driver.
     * @param CMSApplicationInterface $app Active administrator client.
     * @param MailerFactoryInterface $mailerFactory Joomla mailer factory.
     * @param array $change Committed old/new date and favourite team information.
     * @return void
     */
    private static function notifyDateChange(
        DatabaseInterface $db,
        CMSApplicationInterface $app,
        MailerFactoryInterface $mailerFactory,
        array $change
    ): void {
        $params = ComponentHelper::getParams('com_sportsmanagement');
        $body = $params->get('match_mail_text', '');
        $subject = $params->get('match_mail_header', '');
        $user = $app->getIdentity();
        if (!is_string($body) || !is_string($subject) || !is_string($user->email ?? null)
            || filter_var($user->email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        $model = AdministratorModelFactory::create($app, TeamplayersModel::class, $db);
        $players = $model->getProjectTeamplayers($change['team'], $change['season']);
        $body = strtr($body, [
            '[FROMDATE]' => SportsManagementDateHelper::convertDate(substr($change['old'], 0, 10)),
            '[FROMTIME]' => substr($change['old'], 11),
            '[TODATE]' => SportsManagementDateHelper::convertDate(substr($change['new'], 0, 10)),
            '[TOTIME]' => substr($change['new'], 11),
            '[MAILFROM]' => (string) ($user->name ?? ''),
        ]);
        $seen = [];
        foreach ($players as $player) {
            $email = is_string($player->email ?? null) ? trim($player->email) : '';
            $key = strtolower($email);
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            try {
                $mailer = $mailerFactory->createMailer();
                $mailer->setSender([$user->email, (string) ($user->name ?? '')]);
                $mailer->addRecipient($email);
                $mailer->setSubject($subject);
                $mailer->setBody($body);
                $mailer->isHTML(true);
                if ($mailer->Send() !== true) {
                    Log::add('SportsManagement match date email was not sent.', Log::WARNING, 'jsmerror');
                }
            } catch (\Throwable $error) {
                Log::add('SportsManagement match date email failed (' . get_class($error) . ').', Log::WARNING, 'jsmerror');
            }
        }
        $app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_ADMIN_MATCHES_ADMIN_CHANGE'), 'notice');
    }
}
