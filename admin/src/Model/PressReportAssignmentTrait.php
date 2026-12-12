<?php
/**
 * Transitional person and match assignment methods for the press report import.
 * @version 5.6.0
 * @author diddipoeler, stony, svdoldie und donclumsy
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Model;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

trait PressReportAssignmentTrait
{

	/**
	 * sportsmanagementModelMatch::getPersonId()
	 *
	 * @param   string  $firstname
	 * @param   string  $lastname
	 *
	 * @return void
	 */
	public function getPersonId($firstname = '', $lastname = '')
	{
		// Reference global application object
		$app = $this->jsmapp;

		// Get a db connection.
		$db        = $this->jsmdb;
		$person_id = 0;

		// Create a new query object.
		$query = $db->createQuery();
		$query->select('id');

		// From the table
		$query->from('#__sportsmanagement_person');
		$query->where('firstname LIKE ' . $db->quote('' . trim($firstname) . '') );
		$query->where('lastname LIKE ' . $db->quote('' . trim($lastname) . ''));
		$db->setQuery($query);

		try
		{
			$person_id = $db->loadResult();
		}
		catch (\Exception $e)
		{
			$msg  = $e->getMessage(); // Returns "Normally you would have other code...
			$code = $e->getCode(); // Returns '500';
		}

		return $person_id;

	}

	/**
	 * Look up a season-person relationship for an administrator match editor.
	 * Validates the person, season and person-type identifiers before querying the season-person mapping table with typed bound parameters; invalid input cannot change the query scope.
	 *
	 * @param mixed $person_id Person identifier; must be positive.
	 * @param mixed $season_id Season identifier; must be positive.
	 * @param mixed $person_type Person category; must be nonnegative.
	 * @return object|null Existing assignment or null if absent or invalid.
	 */
	public function getSeasonPersonAssignment($person_id = 0, $season_id = 0, $person_type = 0)
	{
		$personId = filter_var($person_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		$seasonId = filter_var($season_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		$personType = filter_var($person_type, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

		if ($personId === false || $seasonId === false || $personType === false) {
			return null;
		}

		$db = $this->jsmdb;
		$query = $db->createQuery()
			->select('*')
			->from($db->quoteName('#__sportsmanagement_season_person_id'))
			->where($db->quoteName('person_id') . ' = :assignmentPersonId')
			->where($db->quoteName('season_id') . ' = :assignmentSeasonId')
			->where($db->quoteName('persontype') . ' = :assignmentPersonType')
			->bind(':assignmentPersonId', $personId, ParameterType::INTEGER)
			->bind(':assignmentSeasonId', $seasonId, ParameterType::INTEGER)
			->bind(':assignmentPersonType', $personType, ParameterType::INTEGER);

		$db->setQuery($query, 0, 1);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::getProjectReferee()
	 * 
	 * @param integer $person_id
	 * @param integer $project_id
	 * @return
	 */
	public function getProjectReferee($person_id = 0, $project_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_project_referee');
		$pressParam1 = filter_var($project_id, FILTER_VALIDATE_INT);
		if ($pressParam1 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_id') . ' = :pressParam1')
		    ->bind(':pressParam1', $pressParam1, ParameterType::INTEGER);
		$pressParam2 = filter_var($person_id, FILTER_VALIDATE_INT);
		if ($pressParam2 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('person_id') . ' = :pressParam2')
		    ->bind(':pressParam2', $pressParam2, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}


	/**
	 * sportsmanagementModelMatch::getSeasonTeamPersonId()
	 * 
	 * @param integer $person_id
	 * @param integer $favteam
	 * @param integer $season_id
	 * @return
	 */
	public function getSeasonTeamPersonId($person_id = 0, $favteam = 0, $season_id = 0)
	{
		// Reference global application object
		$app = $this->jsmapp;

		// Get a db connection.
		$db = $this->jsmdb;

		// Create a new query object.
		$query = $db->createQuery();
		$query->select('id,project_position_id');

		// From the table
		$query->from('#__sportsmanagement_season_team_person_id');
		$pressParam3 = filter_var($person_id, FILTER_VALIDATE_INT);
		if ($pressParam3 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('person_id') . ' = :pressParam3')
		    ->bind(':pressParam3', $pressParam3, ParameterType::INTEGER);
		$pressParam4 = filter_var($favteam, FILTER_VALIDATE_INT);
		if ($pressParam4 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('team_id') . ' = :pressParam4')
		    ->bind(':pressParam4', $pressParam4, ParameterType::INTEGER);
		$pressParam5 = filter_var($season_id, FILTER_VALIDATE_INT);
		if ($pressParam5 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('season_id') . ' = :pressParam5')
		    ->bind(':pressParam5', $pressParam5, ParameterType::INTEGER);

		$db->setQuery($query);

		try
		{
			$projectpersonid = $db->loadObject();
		}
		catch (\Exception $e)
		{
			$msg                                  = $e->getMessage(); // Returns "Normally you would have other code...
			$code                                 = $e->getCode(); // Returns '500';
			$projectpersonid                      = new \stdClass;
			$projectpersonid->id                  = 0;
			$projectpersonid->project_position_id = 0;
		}

		if (!$projectpersonid)
		{
			$projectpersonid                      = new \stdClass;
			$projectpersonid->id                  = 0;
			$projectpersonid->project_position_id = 0;
		}

		$query->clear('');
		$query->select('position_id');
		$query->from('#__sportsmanagement_project_position');
		$pressParam6 = filter_var($projectpersonid->project_position_id, FILTER_VALIDATE_INT);
		if ($pressParam6 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('id') . ' = :pressParam6')
		    ->bind(':pressParam6', $pressParam6, ParameterType::INTEGER);
		$db->setQuery($query);
		$projectpersonid->position_id = $db->loadResult();

		return $projectpersonid;

	}

	/**
	 * sportsmanagementModelMatch::getEventType()
	 *
	 * @param string $event_type_name
	 * @return
	 */
	public function getEventType($event_type_name = '')
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_eventtype');
		$query->where('name = ' . $db->quote($event_type_name));

		$db->setQuery($query);

		return $db->loadObject();
	}


	/**
	 * sportsmanagementModelMatch::getProjectPosition()
	 *
	 * @param integer $project_position_id
	 * @param int $projectId Optional owning project identifier.
	 * @return object|null
	 */
	public function getProjectPosition($project_position_id = 0, int $projectId = 0)
	{
        $positionId = filter_var($project_position_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($positionId === false || $projectId < 0) {
            return null;
        }
		$db = $this->jsmdb;

		$query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__sportsmanagement_project_position'))
            ->where($db->quoteName('id') . ' = :positionId')
            ->bind(':positionId', $positionId, ParameterType::INTEGER);
        if ($projectId > 0) {
            $query->where($db->quoteName('project_id') . ' = :positionProjectId')
                ->bind(':positionProjectId', $projectId, ParameterType::INTEGER);
        }

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createPerson()
	 *
	 * @param string $firstname
	 * @param string $lastname
	 * @param integer $position_id
	 * @return
	 */
	public function createPerson($firstname = '', $lastname = '', $position_id = 0)
	{
		$app = $this->jsmapp;
		$db  = $this->jsmdb;

		$temp              = new \stdClass;
		$temp->firstname   = $firstname;
		$temp->lastname    = $lastname;
		$temp->alias       = OutputFilter::stringURLSafe($temp->firstname . ' ' . $temp->lastname);
		$temp->position_id = $position_id;
		$temp->notes       = ' ';
		$temp->email       = ' ';
		$temp->website     = ' ';
		$temp->published   = 1;

		$temp->injury_date   = -1;
		$temp->injury_end    = -1;
		$temp->injury_detail = ' ';

		$temp->suspension_date   = -1;
		$temp->suspension_end    = -1;
		$temp->suspension_detail = ' ';

		$temp->away_date   = -1;
		$temp->away_end    = -1;
		$temp->away_detail = ' ';

		try
		{
			if (!$db->insertObject('#__sportsmanagement_person', $temp, 'id')) {
                throw new \RuntimeException('Press report person write failed.');
            }

			return $temp->id;
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}

		return null;
	}

	/**
	 * sportsmanagementModelMatch::createSeasonPersonAssignment()
	 *
	 * @param integer $person_id
	 * @param integer $season_id
	 * @param integer $person_type
	 * @param integer $position_id
	 * @return
	 */
	public function createSeasonPersonAssignment($person_id = 0, $season_id = 0, $person_type = 0, $position_id = 0)
	{
		// Zu Beginn überprüfen, ob es diesen Datensatz bereits gibt, falls ja geben wir die ID davon zurück
		$existing = $this->getSeasonPersonAssignment($person_id, $season_id, $person_type);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('person_id', 'season_id', 'persontype', 'position_id', 'modified', 'modified_by');
		$values = array((int) $person_id, (int) $season_id, (int) $person_type, (int) $position_id, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_season_person_id'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}

		return null;
	}

	/**
	 * sportsmanagementModelMatch::createProjectReferee()
	 *
	 * @param integer $project_id
	 * @param integer $season_person_id
	 * @param integer $position_id
	 * @return
	 */
	public function createProjectReferee($project_id = 0, $season_person_id = 0, $position_id = 0)
	{
		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('project_id', 'person_id', 'project_position_id', 'modified', 'modified_by');
		$values = array((int) $project_id, (int) $season_person_id, (int) $position_id, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_project_referee'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}

		return null;
	}

	/**
	 * sportsmanagementModelMatch::createMatchReferee()
	 *
	 * @param integer $match_id
	 * @param integer $project_referee_id
	 * @param integer $position_id
	 * @return
	 */
	public function createMatchReferee($match_id = 0, $project_referee_id = 0, $position_id = 0)
	{
		$existing = $this->getMatchReferee($match_id, $project_referee_id, $position_id);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('match_id', 'project_referee_id', 'project_position_id', 'modified', 'modified_by');
		$values = array((int) $match_id, (int) $project_referee_id, (int) $position_id, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_match_referee'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}

		return null;
	}

	/**
	 * sportsmanagementModelMatch::getMatchReferee()
	 *
	 * @param integer $match_id
	 * @param integer $project_referee_id
	 * @param integer $position_id
	 * @return
	 */
	public function getMatchReferee($match_id = 0, $project_referee_id = 0, $position_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_match_referee');
		$pressParam7 = filter_var($match_id, FILTER_VALIDATE_INT);
		if ($pressParam7 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('match_id') . ' = :pressParam7')
		    ->bind(':pressParam7', $pressParam7, ParameterType::INTEGER);
		$pressParam8 = filter_var($project_referee_id, FILTER_VALIDATE_INT);
		if ($pressParam8 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_referee_id') . ' = :pressParam8')
		    ->bind(':pressParam8', $pressParam8, ParameterType::INTEGER);
		$pressParam9 = filter_var($position_id, FILTER_VALIDATE_INT);
		if ($pressParam9 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_position_id') . ' = :pressParam9')
		    ->bind(':pressParam9', $pressParam9, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createPersonProjektPositionAssignment()
	 *
	 * @param integer $person_id
	 * @param integer $project_id
	 * @param integer $person_type
	 * @param integer $project_position_id
	 * @return
	 */
	public function createPersonProjektPositionAssignment($person_id = 0, $project_id = 0, $person_type = 0, $project_position_id = 0)
	{
		$existing = $this->getPersonProjektPositionAssignment($person_id, $project_id, $person_type, $project_position_id);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('person_id', 'project_id', 'persontype', 'project_position_id', 'modified', 'modified_by');
		$values = array((int) $person_id, (int) $project_id, (int) $person_type, (int) $project_position_id, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_person_project_position'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}
	}

	/**
	 * sportsmanagementModelMatch::getPersonProjektPositionAssignment()
	 *
	 * @param integer $person_id
	 * @param integer $project_id
	 * @param integer $person_type
	 * @param integer $project_position_id
	 * @return
	 */
	public function getPersonProjektPositionAssignment($person_id = 0, $project_id = 0, $person_type = 0, $project_position_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_person_project_position');
		$pressParam10 = filter_var($person_id, FILTER_VALIDATE_INT);
		if ($pressParam10 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('person_id') . ' = :pressParam10')
		    ->bind(':pressParam10', $pressParam10, ParameterType::INTEGER);
		$pressParam11 = filter_var($project_id, FILTER_VALIDATE_INT);
		if ($pressParam11 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_id') . ' = :pressParam11')
		    ->bind(':pressParam11', $pressParam11, ParameterType::INTEGER);
		$pressParam12 = filter_var($person_type, FILTER_VALIDATE_INT);
		if ($pressParam12 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('persontype') . ' = :pressParam12')
		    ->bind(':pressParam12', $pressParam12, ParameterType::INTEGER);
		$pressParam13 = filter_var($project_position_id, FILTER_VALIDATE_INT);
		if ($pressParam13 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_position_id') . ' = :pressParam13')
		    ->bind(':pressParam13', $pressParam13, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createSeasonTeamPersonAssignment()
	 *
	 * @param integer $person_id
	 * @param integer $season_id
	 * @param integer $team_id
	 * @param integer $person_type
	 * @param integer $project_position_id
	 * @param integer $jerseynumber
	 * @return
	 */
	public function createSeasonTeamPersonAssignment($person_id = 0, $season_id = 0, $team_id = 0, $person_type = 0, $project_position_id = 0, $jerseynumber = 0)
	{
		$existing = $this->getSeasonTeamPersonAssignment($person_id, $season_id, $team_id, $person_type, $project_position_id);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('person_id', 'season_id', 'team_id', 'persontype', 'project_position_id', 'jerseynumber', 'published', 'modified', 'modified_by');
		$values = array((int) $person_id, (int) $season_id, (int) $team_id, (int) $person_type, (int) $project_position_id, (int) $jerseynumber, (int) 1, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_season_team_person_id'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}
	}

	/**
	 * sportsmanagementModelMatch::getSeasonTeamPersonAssignment()
	 *
	 * @param integer $person_id
	 * @param integer $season_id
	 * @param integer $team_id
	 * @param integer $person_type
	 * @param integer $project_position_id
	 * @return
	 */
	public function getSeasonTeamPersonAssignment($person_id = 0, $season_id = 0, $team_id = 0, $person_type = 0, $project_position_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_season_team_person_id');
		$pressParam14 = filter_var($person_id, FILTER_VALIDATE_INT);
		if ($pressParam14 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('person_id') . ' = :pressParam14')
		    ->bind(':pressParam14', $pressParam14, ParameterType::INTEGER);
		$pressParam15 = filter_var($season_id, FILTER_VALIDATE_INT);
		if ($pressParam15 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('season_id') . ' = :pressParam15')
		    ->bind(':pressParam15', $pressParam15, ParameterType::INTEGER);
		$pressParam16 = filter_var($team_id, FILTER_VALIDATE_INT);
		if ($pressParam16 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('team_id') . ' = :pressParam16')
		    ->bind(':pressParam16', $pressParam16, ParameterType::INTEGER);
		$pressParam17 = filter_var($person_type, FILTER_VALIDATE_INT);
		if ($pressParam17 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('persontype') . ' = :pressParam17')
		    ->bind(':pressParam17', $pressParam17, ParameterType::INTEGER);

		if ($project_position_id > 0)
		{
			$pressParam18 = filter_var($project_position_id, FILTER_VALIDATE_INT);
			if ($pressParam18 === false) {
			    throw new \InvalidArgumentException('Invalid report identifier.', 400);
			}
			$query->where($db->quoteName('project_position_id') . ' = :pressParam18')
			    ->bind(':pressParam18', $pressParam18, ParameterType::INTEGER);
		}

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createMatchPlayer()
	 *
	 * @param integer $match_id
	 * @param integer $season_team_person_id
	 * @param integer $project_position_id
	 * @param integer $jerseynumber
	 * @param integer $captain
	 * @param integer $came_in
	 * @param integer $in_for
	 * @param integer $in_out_time
	 * @return
	 */
	public function createMatchPlayer($match_id = 0, $season_team_person_id = 0, $project_position_id = 0, $jerseynumber = 0, $captain = 0, $came_in = 0, $in_for = 0, $in_out_time = 0)
	{
		$existing = $this->getMatchPlayer($match_id, $season_team_person_id, $project_position_id);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('match_id', 'teamplayer_id', 'project_position_id', 'trikot_number', 'came_in', 'in_for', 'in_out_time', 'captain', 'modified', 'modified_by');
		$values = array((int) $match_id, (int) $season_team_person_id, (int) $project_position_id, (int) $jerseynumber, (int) $came_in, (int) $in_for, (int) $in_out_time, (int) $captain, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_match_player'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}
	}

	/**
	 * sportsmanagementModelMatch::getMatchPlayer()
	 *
	 * @param integer $match_id
	 * @param integer $season_team_person_id
	 * @param integer $project_position_id
	 * @return
	 */
	public function getMatchPlayer($match_id = 0, $season_team_person_id = 0, $project_position_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_match_player');
		$pressParam19 = filter_var($match_id, FILTER_VALIDATE_INT);
		if ($pressParam19 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('match_id') . ' = :pressParam19')
		    ->bind(':pressParam19', $pressParam19, ParameterType::INTEGER);
		$pressParam20 = filter_var($season_team_person_id, FILTER_VALIDATE_INT);
		if ($pressParam20 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('teamplayer_id') . ' = :pressParam20')
		    ->bind(':pressParam20', $pressParam20, ParameterType::INTEGER);
		$pressParam21 = filter_var($project_position_id, FILTER_VALIDATE_INT);
		if ($pressParam21 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_position_id') . ' = :pressParam21')
		    ->bind(':pressParam21', $pressParam21, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createMatchEvent()
	 *
	 * @param integer $match_id
	 * @param integer $project_team_id
	 * @param integer $season_team_person_id
	 * @param integer $event_time
	 * @param integer $event_type
	 * @param string $notice
	 * @return
	 */
	public function createMatchEvent($match_id = 0, $project_team_id = 0, $season_team_person_id = 0, $event_time = 0, $event_type = 0, $notice = '')
	{
		$existing = $this->getMatchEvent($match_id, $project_team_id, $season_team_person_id, $event_time, $event_type);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('match_id', 'projectteam_id', 'teamplayer_id', 'event_time', 'event_type_id', 'event_sum', 'notice', 'modified', 'modified_by');
		$values = array((int) $match_id, (int) $project_team_id, (int) $season_team_person_id, (int) $event_time, (int) $event_type, (int) 1, $db->quote($notice), $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_match_event'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}
	}

	/**
	 * sportsmanagementModelMatch::getMatchEvent()
	 *
	 * @param integer $match_id
	 * @param integer $project_team_id
	 * @param integer $season_team_person_id
	 * @param integer $event_time
	 * @param integer $event_type
	 * @return
	 */
	public function getMatchEvent($match_id = 0, $project_team_id = 0, $season_team_person_id = 0, $event_time = 0, $event_type = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_match_event');
		$pressParam22 = filter_var($match_id, FILTER_VALIDATE_INT);
		if ($pressParam22 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('match_id') . ' = :pressParam22')
		    ->bind(':pressParam22', $pressParam22, ParameterType::INTEGER);
		$pressParam23 = filter_var($project_team_id, FILTER_VALIDATE_INT);
		if ($pressParam23 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('projectteam_id') . ' = :pressParam23')
		    ->bind(':pressParam23', $pressParam23, ParameterType::INTEGER);
		$pressParam24 = filter_var($season_team_person_id, FILTER_VALIDATE_INT);
		if ($pressParam24 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('teamplayer_id') . ' = :pressParam24')
		    ->bind(':pressParam24', $pressParam24, ParameterType::INTEGER);
		$pressParam25 = filter_var($event_time, FILTER_VALIDATE_INT);
		if ($pressParam25 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('event_time') . ' = :pressParam25')
		    ->bind(':pressParam25', $pressParam25, ParameterType::INTEGER);
		$pressParam26 = filter_var($event_type, FILTER_VALIDATE_INT);
		if ($pressParam26 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('event_type_id') . ' = :pressParam26')
		    ->bind(':pressParam26', $pressParam26, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}

	/**
	 * sportsmanagementModelMatch::createMatchStaff()
	 *
	 * @param integer $match_id
	 * @param integer $team_staff_id
	 * @param integer $project_position_id
	 * @return
	 */
	public function createMatchStaff($match_id = 0, $team_staff_id = 0, $project_position_id = 0)
	{
		$existing = $this->getMatchStaff($match_id, $team_staff_id, $project_position_id);

		if ($existing)
		{
			return $existing->id;
		}

		$app  = $this->jsmapp;
		$db   = $this->jsmdb;
		$date = $this->jsmdate;
		$user = $app->getIdentity();

		$insertquery = $db->createQuery();
		$columns     = array('match_id', 'team_staff_id', 'project_position_id', 'modified', 'modified_by');
		$values = array((int) $match_id, (int) $team_staff_id, (int) $project_position_id, $db->quote($date->toSql()), (int) $user->id);
		$insertquery
			->insert($db->quoteName('#__sportsmanagement_match_staff'))
			->columns($db->quoteName($columns))
			->values(implode(',', $values));

		try
		{
			$db->setQuery($insertquery);
			if (!$db->execute()) {
                throw new \RuntimeException('Press report write failed.');
            }

			return $db->insertid();
		}
		catch (\Exception $e)
		{
			throw new \RuntimeException('Press report assignment failed.', 0, $e);
		}
	}

	/**
	 * sportsmanagementModelMatch::getMatchStaff()
	 *
	 * @param integer $match_id
	 * @param integer $team_staff_id
	 * @param integer $project_position_id
	 * @return
	 */
	public function getMatchStaff($match_id = 0, $team_staff_id = 0, $project_position_id = 0)
	{
		$db = $this->jsmdb;

		$query = $db->createQuery();
		$query->select('*');
		$query->from('#__sportsmanagement_match_staff');
		$pressParam27 = filter_var($match_id, FILTER_VALIDATE_INT);
		if ($pressParam27 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('match_id') . ' = :pressParam27')
		    ->bind(':pressParam27', $pressParam27, ParameterType::INTEGER);
		$pressParam28 = filter_var($team_staff_id, FILTER_VALIDATE_INT);
		if ($pressParam28 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('team_staff_id') . ' = :pressParam28')
		    ->bind(':pressParam28', $pressParam28, ParameterType::INTEGER);
		$pressParam29 = filter_var($project_position_id, FILTER_VALIDATE_INT);
		if ($pressParam29 === false) {
		    throw new \InvalidArgumentException('Invalid report identifier.', 400);
		}
		$query->where($db->quoteName('project_position_id') . ' = :pressParam29')
		    ->bind(':pressParam29', $pressParam29, ParameterType::INTEGER);

		$db->setQuery($query);

		return $db->loadObject();
	}

}
