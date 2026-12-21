<?php
/**
 * Native Joomla 5/6 frontend person model.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class PersonModel extends SportsManagementProjectModel
{
    public static int $projectid = 0;
    public static int $personid = 0;
    public static $person = null;
    public static $jsmdb = null;
    public static $jsmquery = null;
    public static $_inproject = null;
    public static int $cfg_which_database = 0;

    public int $teamplayerid = 0;
    public $teamplayer = null;
    public $_playerhistory = null;

    /**
     * Initialise the native person model and mirror its project, person, team-player and database context into the legacy static properties used by profile layouts.
     * @param array $config Joomla model configuration.
     * @param MVCFactoryInterface|null $factory Optional native MVC factory.
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null)
    {
        parent::__construct($config, $factory);

        $input = $this->siteApplication()->getInput();
        self::$projectid = $this->projectId;
        self::$personid = $input->getInt('pid', 0);
        self::$cfg_which_database = $input->getInt('cfg_which_database', 0);
        $this->teamplayerid = $input->getInt('pt', 0);

        self::$jsmdb = $this->getDatabase();
        self::$jsmquery = self::$jsmdb->createQuery();

        if (class_exists('sportsmanagementModelProject')) {
            \sportsmanagementModelProject::$projectid = self::$projectid;
            \sportsmanagementModelProject::$cfg_which_database = self::$cfg_which_database;
        }
    }

    /**
     * Load the published referee assignment for the active person and project, matching the season-person relation to the project season and including position and profile metadata.
     * @return object|null Referee assignment or null when absent.
     */
    public static function getReferee()
    {
        if (self::$projectid <= 0 || self::$personid <= 0) {
            return null;
        }

        $db = self::database();
        $query = $db->createQuery()
            ->select([
                'p.*',
                $db->quoteName('pr.id'),
                $db->quoteName('pr.notes', 'prnotes'),
                $db->quoteName('pr.picture'),
                $db->quoteName('pos.name', 'position_name'),
                "CONCAT_WS(':', p.id, p.alias) AS slug",
            ])
            ->from($db->quoteName('#__sportsmanagement_project_referee', 'pr'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'o') . ' ON ' . $db->quoteName('o.id') . ' = ' . $db->quoteName('pr.person_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('o.person_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'pj')
                . ' ON ' . $db->quoteName('pj.id') . ' = ' . $db->quoteName('pr.project_id')
                . ' AND ' . $db->quoteName('pj.season_id') . ' = ' . $db->quoteName('o.season_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('pr.project_position_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->where($db->quoteName('pr.project_id') . ' = ' . self::$projectid)
            ->where($db->quoteName('pr.published') . ' = 1')
            ->where($db->quoteName('p.published') . ' = 1')
            ->where($db->quoteName('pj.published') . ' = 1')
            ->where($db->quoteName('o.person_id') . ' = ' . self::$personid);

        $db->setQuery($query, 0, 1);
        self::$_inproject = $db->loadObject();

        return self::$_inproject;
    }

    /**
     * Check whether the active frontend identity may edit the current person as a project administrator or as the linked player.
     * @param mixed $config_editOwnPlayer Whether own-profile editing is enabled.
     * @return bool Whether editing is permitted.
     */
    public static function getAllowed($config_editOwnPlayer, ?int $projectId = null, ?int $selector = null)
    {
        $user = self::frontendApplication()->getIdentity();

        return self::_isAdmin($user, $projectId, $selector)
            || self::_isOwnPlayer($user, $config_editOwnPlayer, $selector);
    }

    /**
     * Check authenticated project administrator/editor privileges through the native project model, then fall back to the component person.edit permission.
     * @param object|null $user Joomla identity.
     * @return bool Whether administrative editing is permitted.
     */
    public static function _isAdmin($user, ?int $projectId = null, ?int $selector = null)
    {
        if ((int) ($user->id ?? 0) <= 0) {
            return false;
        }

        if (self::isProjectEditor((int) $user->id, $projectId, $selector)) {
            return true;
        }

        return $user->authorise('person.edit', 'com_sportsmanagement');
    }

    /**
     * Check whether own-profile editing is enabled and the authenticated user's ID matches the current person record's linked user.
     * @param object|null $user Joomla identity.
     * @param mixed $config_editOwnPlayer Own-profile edit setting.
     * @return bool Whether the current person belongs to the user.
     */
    public static function _isOwnPlayer($user, $config_editOwnPlayer, ?int $selector = null)
    {
        if (!$config_editOwnPlayer || (int) ($user->id ?? 0) <= 0) {
            return false;
        }

        $person = self::getPerson(0, $selector);

        return $person && (int) ($person->user_id ?? 0) === (int) $user->id;
    }

    /**
     * Determine whether contact details may be displayed. When restricted, allow project administrators or users whose team membership matches the current player's team context.
     * @param mixed $config_showContactDataOnlyTeamMembers Contact visibility restriction.
     * @param int|null $projectId Explicit project ID.
     * @param int|null $personId Explicit person ID.
     * @param int|null $selector Selected database.
     * @return bool Whether the contact details may be shown.
     */
    public static function isContactDataVisible($config_showContactDataOnlyTeamMembers = [], ?int $projectId = null, ?int $personId = null, ?int $selector = null)
    {
        if (!$config_showContactDataOnlyTeamMembers) {
            return true;
        }

        $userId = (int) (self::frontendApplication()->getIdentity()->id ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $projectId = self::selectedProjectId($projectId);
        $personId ??= self::$personid > 0 ? self::$personid : self::frontendApplication()->getInput()->getInt('pid', 0);
        $selector ??= self::$cfg_which_database;

        if (self::isProjectEditor($userId, $projectId, $selector)) {
            return true;
        }

        if ($projectId <= 0 || $personId <= 0) {
            return false;
        }

        // Match both published memberships against the same team AND season in the selected project.
        try {
            $db = self::database($selector);
            $query = $db->createQuery()
                ->select('1')
                ->from($db->quoteName('#__sportsmanagement_project', 'p'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt')
                    . ' ON ' . $db->quoteName('pt.project_id') . ' = ' . $db->quoteName('p.id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st')
                    . ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('pt.team_id')
                    . ' AND ' . $db->quoteName('st.season_id') . ' = ' . $db->quoteName('p.season_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'target')
                    . ' ON ' . $db->quoteName('target.team_id') . ' = ' . $db->quoteName('st.team_id')
                    . ' AND ' . $db->quoteName('target.season_id') . ' = ' . $db->quoteName('st.season_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'viewer')
                    . ' ON ' . $db->quoteName('viewer.team_id') . ' = ' . $db->quoteName('st.team_id')
                    . ' AND ' . $db->quoteName('viewer.season_id') . ' = ' . $db->quoteName('st.season_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'vp')
                    . ' ON ' . $db->quoteName('vp.id') . ' = ' . $db->quoteName('viewer.person_id'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'tp')
                    . ' ON ' . $db->quoteName('tp.id') . ' = ' . $db->quoteName('target.person_id'))
                ->where($db->quoteName('p.id') . ' = :contactProjectId')
                ->where($db->quoteName('p.published') . ' = 1')
                ->where($db->quoteName('target.person_id') . ' = :contactPersonId')
                ->where($db->quoteName('target.published') . ' = 1')
                ->where($db->quoteName('viewer.published') . ' = 1')
                ->where($db->quoteName('vp.user_id') . ' = :contactUserId')
                ->where($db->quoteName('vp.published') . ' = 1')
                ->where($db->quoteName('tp.published') . ' = 1')
                ->where($db->quoteName('viewer.persontype') . ' IN (1,2)')
                ->where($db->quoteName('target.persontype') . ' IN (1,2)')
                ->bind(':contactProjectId', $projectId, ParameterType::INTEGER)
                ->bind(':contactPersonId', $personId, ParameterType::INTEGER)
                ->bind(':contactUserId', $userId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 1);

            return (bool) $db->loadResult();
        } catch (\Throwable $e) {
            // Do not disclose contact information when the membership cannot be verified.
            return false;
        }
    }

    /**
     * Resolve an explicit project or the active person/request context.
     * @param int|null $projectId Optional explicit project identifier.
     * @return int Active project identifier.
     */
    private static function selectedProjectId(?int $projectId): int
    {
        return $projectId ?? (self::$projectid > 0
            ? self::$projectid
            : self::frontendApplication()->getInput()->getInt('p', 0));
    }

    /**
     * Check project-specific editor privileges using the selected database.
     * @param int $userId Authenticated Joomla user identifier.
     * @param int|null $projectId Optional explicit project identifier.
     * @param int|null $selector Optional database selector.
     * @return bool Whether project editing is permitted.
     */
    private static function isProjectEditor(int $userId, ?int $projectId, ?int $selector): bool
    {
        $projectId = self::selectedProjectId($projectId);
        if ($userId <= 0 || $projectId <= 0) {
            return false;
        }

        try {
            $project = SiteModelFactory::create(self::frontendApplication(), ProjectModel::class, $selector ?? self::$cfg_which_database);
            $project->setProjectId($projectId);

            return $project->isUserProjectAdminOrEditor($userId);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Read distinct season-team identifiers for published player or staff memberships linked to a Joomla user. Return an empty list when the identifier or query fails.
     * @param mixed $userId Joomla user identifier.
     * @return array<int,int> Unique season-team identifiers.
     */
    public static function _getProjectTeamIds4UserId($userId = 0)
    {
        $userId = max(0, (int) $userId);
        if ($userId <= 0) {
            return [];
        }

        $db = self::database();
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('st1.id'))
            ->from($db->quoteName('#__sportsmanagement_person', 'pr'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp') . ' ON ' . $db->quoteName('tp.person_id') . ' = ' . $db->quoteName('pr.id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st1')
                . ' ON ' . $db->quoteName('st1.team_id') . ' = ' . $db->quoteName('tp.team_id')
                . ' AND ' . $db->quoteName('st1.season_id') . ' = ' . $db->quoteName('tp.season_id'))
            ->where($db->quoteName('pr.user_id') . ' = :personProjectUserId')
            ->where($db->quoteName('pr.published') . ' = 1')
            ->where($db->quoteName('tp.published') . ' = 1')
            ->where($db->quoteName('tp.persontype') . ' IN (1,2)')
            ->bind(':personProjectUserId', $userId, ParameterType::INTEGER);

        try {
            $db->setQuery($query);
            return array_values(array_unique(array_map('intval', $db->loadColumn() ?: [])));
        } catch (\Throwable $e) {
            self::enqueueDatabaseError($e);
            return [];
        }
    }

    /**
     * Aggregate the current referee's match assignments by project, season and position, ordering the history by season, league and project.
     * @param string $order Requested ASC or DESC history order.
     * @return array<int,object> Referee history rows.
     */
    public function getRefereeHistory($order = 'ASC')
    {
        $personId = self::$personid;
        if ($personId <= 0) {
            return [];
        }

        $direction = strtoupper((string) $order) === 'DESC' ? 'DESC' : 'ASC';
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                $db->quoteName('p.id', 'person_id'),
                $db->quoteName('pr.project_id'),
                $db->quoteName('p.firstname', 'fname'),
                $db->quoteName('p.lastname', 'lname'),
                $db->quoteName('pj.name', 'pname'),
                $db->quoteName('s.name', 'sname'),
                $db->quoteName('pos.name', 'position'),
                'COUNT(' . $db->quoteName('mr.id') . ') AS matchesCount',
            ])
            ->from($db->quoteName('#__sportsmanagement_match_referee', 'mr'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project_referee', 'pr') . ' ON ' . $db->quoteName('pr.id') . ' = ' . $db->quoteName('mr.project_referee_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_person_id', 'o') . ' ON ' . $db->quoteName('o.id') . ' = ' . $db->quoteName('pr.person_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('o.person_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'pj')
                . ' ON ' . $db->quoteName('pj.id') . ' = ' . $db->quoteName('pr.project_id')
                . ' AND ' . $db->quoteName('pj.season_id') . ' = ' . $db->quoteName('o.season_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season', 's') . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('pj.season_id'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_league', 'l') . ' ON ' . $db->quoteName('l.id') . ' = ' . $db->quoteName('pj.league_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ' . $db->quoteName('ppos.id') . ' = ' . $db->quoteName('pr.project_position_id'))
            ->join('LEFT', $db->quoteName('#__sportsmanagement_position', 'pos') . ' ON ' . $db->quoteName('pos.id') . ' = ' . $db->quoteName('ppos.position_id'))
            ->where($db->quoteName('p.id') . ' = :personHistoryPersonId')
            ->where($db->quoteName('p.published') . ' = 1')
            ->where($db->quoteName('pr.published') . ' = 1')
            ->where($db->quoteName('pj.published') . ' = 1')
            ->bind(':personHistoryPersonId', $personId, ParameterType::INTEGER)
            ->group([
                $db->quoteName('p.id'),
                $db->quoteName('pr.project_id'),
                $db->quoteName('p.firstname'),
                $db->quoteName('p.lastname'),
                $db->quoteName('pj.name'),
                $db->quoteName('s.name'),
                $db->quoteName('pos.name'),
                $db->quoteName('s.ordering'),
                $db->quoteName('l.ordering'),
            ])
            ->order([
                $db->quoteName('s.ordering') . ' ' . $direction,
                $db->quoteName('l.ordering') . ' ' . $direction,
                $db->quoteName('pj.name') . ' ' . $direction,
            ]);

        $db->setQuery($query);
        return $db->loadObjectList() ?: [];
    }

    /**
     * Find the Joomla contact linked to the current person's legacy user ID in the supplied contact category.
     * @param mixed $catid Joomla contact category identifier.
     * @return int Contact identifier or zero.
     */
    public function getContactID($catid)
    {
        $person = self::getPerson();
        $categoryId = max(0, (int) $catid);
        $userId = (int) ($person->jl_user_id ?? 0);

        if ($categoryId <= 0 || $userId <= 0) {
            return 0;
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__contact_details'))
            ->where($db->quoteName('user_id') . ' = :contactUserId')
            ->where($db->quoteName('catid') . ' = :contactCategoryId')
            ->bind(':contactUserId', $userId, ParameterType::INTEGER)
            ->bind(':contactCategoryId', $categoryId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);

        return (int) $db->loadResult();
    }

    /**
     * Resolve the selected person and database context, optionally increment the profile hit counter, and load the person record with its routing slug into legacy static state.
     * @param mixed $personid Explicit person identifier or zero for current context.
     * @param mixed $cfg_which_database Database selector; null retains the current context.
     * @param mixed $inserthits Whether to increment profile hits.
     * @return object|null Person record or null.
     */
    public static function getPerson($personid = 0, $cfg_which_database = null, $inserthits = 0)
    {
        $personId = max(0, (int) $personid);
        if ($personId > 0) {
            self::$personid = $personId;
        } elseif (self::$personid <= 0) {
            self::$personid = self::frontendApplication()->getInput()->getInt('pid', 0);
        }

        $selector = $cfg_which_database === null ? self::$cfg_which_database : max(0, (int) $cfg_which_database);
        self::$cfg_which_database = $selector;

        if (self::$personid <= 0) {
            self::$person = null;
            return null;
        }

        self::updateHits(self::$personid, $inserthits, $selector);

        $db = self::database($selector);
        $query = $db->createQuery()
            ->select([
                'p.*',
                "CONCAT_WS(':', p.id, p.alias) AS slug",
            ])
            ->from($db->quoteName('#__sportsmanagement_person', 'p'))
            ->where($db->quoteName('p.id') . ' = ' . self::$personid);
        $db->setQuery($query, 0, 1);

        self::$person = $db->loadObject();
        return self::$person;
    }

    /**
     * Increment the selected person's profile hit counter using a bound identifier when hit recording is enabled.
     * @param mixed $personid Person identifier.
     * @param mixed $inserthits Whether hit recording is enabled.
     * @param mixed $cfg_which_database Optional database selector; null retains current context.
     * @return void
     */
    public static function updateHits($personid = 0, $inserthits = 0, $cfg_which_database = null)
    {
        $personId = max(0, (int) $personid);
        if (!$inserthits || $personId <= 0) {
            return;
        }

        $selector = $cfg_which_database === null
            ? self::$cfg_which_database
            : max(0, (int) $cfg_which_database);
        $db = self::database($selector);
        $query = $db->createQuery()
            ->update($db->quoteName('#__sportsmanagement_person'))
            ->set($db->quoteName('hits') . ' = ' . $db->quoteName('hits') . ' + 1')
            ->where($db->quoteName('id') . ' = :personHitId')
            ->bind(':personHitId', $personId, ParameterType::INTEGER);
        $db->setQuery($query);
        $db->execute();
    }

    /**
     * Retrieve published event definitions from the native player history in the selected database.
     * @return array<int,object> Event type records.
     */
    public function getAllEvents()
    {
        if (self::$personid <= 0) {
            return [];
        }

        $player = SiteModelFactory::create(self::frontendApplication(), PlayerModel::class, self::$cfg_which_database);
        $player->setProjectId(self::$projectid);

        return $player->getAllEvents(0, self::$personid);
    }

    /**
     * Aggregate the selected person's match events of the requested type, optionally restricted to a project-team assignment.
     * @param mixed $eventid Event type identifier.
     * @param mixed $projectid Retained compatibility argument, currently unused.
     * @param mixed $projectteamid Optional project-team identifier.
     * @param mixed $show_events_as_sum Select SUM rather than COUNT.
     * @return int Aggregated event value.
     */
    public function getPlayerEvents($eventid, $projectid = null, $projectteamid = null, $show_events_as_sum = 1)
    {
        $eventId = max(0, (int) $eventid);
        if ($eventId <= 0 || self::$personid <= 0) {
            return 0;
        }

        $personId = self::$personid;
        $db = $this->getDatabase();
        $aggregate = $show_events_as_sum ? 'SUM' : 'COUNT';
        $query = $db->createQuery()
            ->select($aggregate . '(' . $db->quoteName('me.event_sum') . ') AS total')
            ->from($db->quoteName('#__sportsmanagement_match_event', 'me'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_person_id', 'tp1') . ' ON ' . $db->quoteName('tp1.id') . ' = ' . $db->quoteName('me.teamplayer_id'))
            ->where($db->quoteName('me.event_type_id') . ' = :playerEventTypeId')
            ->where($db->quoteName('tp1.person_id') . ' = :playerEventPersonId')
            ->group($db->quoteName('tp1.person_id'))
            ->bind(':playerEventTypeId', $eventId, ParameterType::INTEGER)
            ->bind(':playerEventPersonId', $personId, ParameterType::INTEGER);

        $projectTeamId = max(0, (int) $projectteamid);
        if ($projectTeamId > 0) {
            $query->where($db->quoteName('me.projectteam_id') . ' = :playerEventProjectTeamId')
                ->bind(':playerEventProjectTeamId', $projectTeamId, ParameterType::INTEGER);
        }

        $db->setQuery($query);
        return (int) ($db->loadResult() ?: 0);
    }

    /**
     * Load distinct email addresses of unblocked Joomla users in the historical administrator group names for profile-change notifications.
     * @return array<int,string> Recipient addresses.
     */
    public function getPlayerChangedRecipients()
    {
        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select('DISTINCT ' . $db->quoteName('u.email'))
            ->from($db->quoteName('#__users', 'u'))
            ->join('INNER', $db->quoteName('#__user_usergroup_map', 'map') . ' ON ' . $db->quoteName('map.user_id') . ' = ' . $db->quoteName('u.id'))
            ->join('INNER', $db->quoteName('#__usergroups', 'g') . ' ON ' . $db->quoteName('g.id') . ' = ' . $db->quoteName('map.group_id'))
            ->where($db->quoteName('u.block') . ' = 0')
            ->where($db->quoteName('u.email') . " <> ''")
            ->where($db->quoteName('g.title') . ' IN ('
                . implode(',', array_map([$db, 'quote'], ['Administrator', 'Super Users', 'Super Administrator']))
                . ')')
            ->order($db->quoteName('u.email') . ' ASC');
        $db->setQuery($query);

        return $db->loadColumn() ?: [];
    }

    /**
     * Normalise recipient addresses, create a Joomla mailer and send the supplied message with the configured sender. Returns false when no valid recipient exists or sending fails.
     * @param mixed $listOfRecipients Recipient array or delimited string.
     * @param mixed $subject Mail subject.
     * @param mixed $message Mail body.
     * @return bool Whether the mailer completed without an exception.
     */
    public function sendMailTo($listOfRecipients, $subject, $message)
    {
        $recipients = self::normaliseRecipients($listOfRecipients);
        if (!$recipients) {
            return false;
        }

        try {
            $app = $this->siteApplication();
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $configuration = $app->getConfig();
            $mailFrom = (string) $configuration->get('mailfrom', '');
            $fromName = (string) $configuration->get('fromname', '');

            if ($mailFrom !== '') {
                $mailer->setSender($mailFrom, $fromName);
            }

            foreach ($recipients as $recipient) {
                $mailer->addRecipient($recipient);
            }

            $mailer->setSubject((string) $subject);
            $mailer->setBody((string) $message);
            $mailer->send();
            return true;
        } catch (\Throwable $e) {
            $this->siteApplication()->enqueueMessage($e->getMessage(), 'error');
            return false;
        }
    }

    /**
     * Check authenticated administrative editing or own-profile editing when the general edit setting permits it.
     * @param mixed $config_editOwnPlayer Own-profile editing setting.
     * @param mixed $config_editAllowed General editing setting.
     * @return bool Whether profile editing is allowed.
     */
    public function isEditAllowed($config_editOwnPlayer, $config_editAllowed)
    {
        $user = $this->siteApplication()->getIdentity();
        if ((int) ($user->id ?? 0) <= 0) {
            return false;
        }

        return self::_isAdmin($user)
            || ($config_editAllowed && self::_isOwnPlayer($user, $config_editOwnPlayer));
    }

    /**
     * Resolve the frontend application through the shared native site runtime service.
     * @return CMSApplicationInterface Active site application.
     */
    private static function frontendApplication(): CMSApplicationInterface
    {
        return SportsManagementSiteApplicationResolver::resolve();
    }

    /**
     * Resolve the effective component database for an explicit selector or the legacy static database context.
     * @param int|null $selector Optional database mode.
     * @return DatabaseInterface Resolved database connection.
     */
    private static function database(?int $selector = null): DatabaseInterface
    {
        return SportsManagementDatabaseResolver::resolve(
            self::joomlaDatabase(),
            max(0, $selector ?? self::$cfg_which_database)
        );
    }

    /**
     * Retrieve Joomla's primary database service from the dependency injection container.
     * @return DatabaseInterface Joomla database connection.
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        /** @var DatabaseInterface $database */
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        return $database;
    }

    /**
     * Report a database exception through the frontend application using the existing translated database error message.
     * @param \Throwable $e Database failure.
     * @return void
     */
    private static function enqueueDatabaseError(\Throwable $e): void
    {
        self::frontendApplication()->enqueueMessage(
            Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
            'notice'
        );
    }

    /**
     * Split delimited recipient strings or iterate a supplied array, validate email addresses and remove duplicates before mail delivery.
     * @param mixed $value Raw recipient selection.
     * @return array<int,string> Unique validated email addresses.
     */
    private static function normaliseRecipients($value): array
    {
        $values = is_array($value) ? $value : preg_split('/[;,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        $recipients = [];

        foreach ($values ?: [] as $recipient) {
            $email = trim((string) $recipient);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $recipients[$email] = $email;
            }
        }

        return array_values($recipients);
    }
}
