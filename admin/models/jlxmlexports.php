<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       jlxmlexports.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Filesystem\Folder;
use Joomla\Utilities\ArrayHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Log\Log;
use Joomla\Database\ParameterType;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlImportIdentifier;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportSerializer;
use Diddipoeler\Component\SportsManagement\Administrator\Service\XmlExportReferenceValidator;

/**
 * sportsmanagementModelJLXMLExports
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2016
 * @version   $Id$
 * @access    public
 */
class sportsmanagementModelJLXMLExports extends BaseDatabaseModel
{
	/**
	 * @var integer
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_project_id = 0;

	/**
	 * @var integer
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_update = 0;

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_project = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_projectteam = array();

	/** @var array Exported project divisions. */
	private $_division = array();

	/** @var array Exported project rounds. */
	private $_round = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5253
	 */
	private $_projectreferee = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5253
	 */
	private $_projectposition = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_team = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_teamplayer = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_teamstaff = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_teamtrainingdata = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_match = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_club = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_playground = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_matchplayer = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_matchstaff = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_matchreferee = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_person = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_matchevent = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_eventtype = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.0a
	 */
	private $_position = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5262
	 */
	private $_parentposition = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5283
	 */
	private $_matchstaffstatistic = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5283
	 */
	private $_matchstatistic = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5283
	 */
	private $_positionstatistic = array();

	/**
	 * @var array
	 *
	 * @access private
	 * @since  1.5.5283
	 */
	private $_statistic = array();


	/**
	 * sportsmanagementModelJLXMLExports::__construct()
	 *
	 * @param   mixed  $config
	 *
	 * @return void
	 */
	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		parent::__construct($config, $factory);

		$database = sportsmanagementHelper::getDBConnection();
		$this->setDatabase($database);
		$this->app = Factory::getApplication();
		$this->user = $this->app->getIdentity();
		$this->jinput = $this->app->getInput();
		$this->option = $this->jinput->getCmd('option', 'com_sportsmanagement');
		$this->jsmdb = $this->getDatabase();
		$this->query = $this->jsmdb->createQuery();
	}

	/**
	 * exportData
	 *
	 * Export the active project data to xml
	 *
	 * @access public
	 * @return null
	 * @since  1.5.0a
	 *
	 */
	public function exportData()
	{
		$projectId = $this->jinput->getInt('pid', 0);
		if ($projectId <= 0)
		{
			Log::add(Text::_('COM_SPORTSMANAGEMENT_ADMIN_XML_EXPORT_MODEL_SELECT_PROJECT'));
			return;
		}

		$output = $this->buildProjectXml($projectId, (bool) $this->jinput->getInt('update', 0));
		$this->downloadXml($output, '');
		$this->app->close();
	}

	/**
	 * Generate project XML without sending HTTP headers or closing Joomla.
	 * Reset all collected records before each build to prevent stale data
	 * from a previous project entering the new document.
	 * @param int $projectId Positive project identifier.
	 * @param bool $updateOnly Whether to export only match updates.
	 * @return string Complete historical JLG XML document.
	 * @throws \RuntimeException When the project or required references are invalid.
	 */
	protected function buildProjectXml(int $projectId, bool $updateOnly = false): string
	{
		if ($projectId <= 0)
		{
			throw new \RuntimeException('Invalid XML export project ID.', 400);
		}

		$this->resetExportCollections();
		$this->_project_id = $projectId;
		$this->_update = $updateOnly ? 1 : 0;

		// Reset the shared query before checking the requested project.
		$this->query->clear();
		if (!$this->_getProjectData())
		{
			throw new \RuntimeException('Export project was not found.', 404);
		}

		$this->query->clear();

		$output = '<?xml version="1.0" encoding="utf-8"?>' . "\n";

		// Open the project
		$output .= "<project>\n";

		if ($this->_update)
		{
			// Get the matches data
			$output .= $this->_addToXml($this->_getMatchData());
		}
		else
		{
			// Get the version of SportsManagement
			$this->query->clear();
			$output .= $this->_addToXml($this->_getSportsManagementVersion());

			// Reuse the validated project snapshot instead of querying it twice.
			$output .= $this->_addToXml($this->_project);

			// Get sportstype data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getSportsTypeData());

			// Get league data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getLeagueData());

			// Get season data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getSeasonData());

			// Get the template data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getTemplateData());

			// Get divisions data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getDivisionData());

			// Get the projectteams data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getProjectTeamData());

			// Get referee data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getProjectRefereeData());

			// Get position data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getProjectPositionData());

			// Get the teams data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getTeamData());

			// Get the clubs data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getClubData());

			// Get the rounds data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getRoundData());

			// Get the matches data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchData());

			// Get the playground data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getPlaygroundData());

			// Get the team player data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getTeamPlayerData());

			// Get the team staff data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getTeamStaffData());

			// Get the team training data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getTeamTrainingData());

			// get the match player data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchPlayerData());

			// get the match staff data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchStaffData());

			// get the match referee data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchRefereeData());

			// Get the positions data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getPositionData());

			// Get the positions parent data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getParentPositionData());

			// Get ALL persons data for Export
			$this->query->clear();
			$output .= $this->_addToXml($this->_getPersonData());

			// Get the match events data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchEvent());

			// Get the event types data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getEventType());

			// Get the position eventtypes data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getPositionEventType());

			// Get the match_statistic data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchStatistic());

			// Get the match_staff_statistic data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getMatchStaffStatistic());

			// Get the position_statistic data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getPositionStatistic());

			// Get the statistic data
			$this->query->clear();
			$output .= $this->_addToXml($this->_getStatistic());
		}

		// Close the project
		$output .= '</project>';

		return $output;
	}

	/**
	 * Clear project-specific record collections before building another export.
	 * Keep the selected SQL connection and application configuration intact.
	 * @return void
	 */
	private function resetExportCollections(): void
	{
		$this->_project = [];
		$this->_projectteam = [];
		$this->_division = [];
		$this->_round = [];
		$this->_projectreferee = [];
		$this->_projectposition = [];
		$this->_team = [];
		$this->_teamplayer = [];
		$this->_teamstaff = [];
		$this->_teamtrainingdata = [];
		$this->_match = [];
		$this->_club = [];
		$this->_playground = [];
		$this->_matchplayer = [];
		$this->_matchstaff = [];
		$this->_matchreferee = [];
		$this->_person = [];
		$this->_matchevent = [];
		$this->_eventtype = [];
		$this->_position = [];
		$this->_parentposition = [];
		$this->_matchstaffstatistic = [];
		$this->_matchstatistic = [];
		$this->_positionstatistic = [];
		$this->_statistic = [];
	}

	/**
	 * _getIdFromData
	 *
	 * Get only the ids array from the full array
	 *
	 * @param   string  $id     field name what we find in the array
	 * @param   array   $array  the array where we find the field
	 *
	 * @access private
	 * @return void
	 * @since  1.5.0a
	 *
	 */
	private function _getIdFromData($id, $array)
	{
		if ($id !== 'name')
		{
			return XmlExportReferenceValidator::identifiers((string) $id, (array) $array);
		}
		$values = [];

		foreach ((array) $array as $row)
		{
			if (!is_array($row) || !isset($row[$id]))
			{
				continue;
			}

			if ($id === 'name')
			{
				if (is_string($row[$id]) && $row[$id] !== '')
				{
					$values[] = $row[$id];
				}
				continue;
			}

			$value = XmlImportIdentifier::positiveId($row[$id]);
			if ($value > 0)
			{
				$values[] = $value;
			}
		}

		return array_values(array_unique($values));
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getProjectData()
	 *
	 * @return
	 */
	private function _getProjectData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_project');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('id') . ' = :id')->bind(':id', $referenceId, ParameterType::INTEGER);

		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			$result[0]['object'] = 'SportsManagement';
			$this->_project      = $result;

			return $result;
		}

		return false;
	}

	/**
	 * Delegate record encoding to the native XML serializer while preserving
	 * the historical export collection interface.
	 * @param mixed $data Export record collection or empty result.
	 * @return string Serialized XML record fragments.
	 */
	private function _addToXml($data)
	{
		return XmlExportSerializer::serialize($data);
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchData()
	 *
	 * @return
	 */
	private function _getMatchData()
	{
		$this->query->select('m.*');
		$this->query->from('#__sportsmanagement_match as m');
		$this->query->join('INNER', '#__sportsmanagement_round as r ON r.id = m.round_id');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('r.project_id') . ' = :r_project_id')->bind(':r_project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			if (!$this->_update)
			{
				$this->validateExportReference($result, 'round_id', $this->_round, false, 'Match');
				$this->validateExportReference($result, 'division_id', $this->_division, true, 'Match');
				foreach ([1, 2] as $side)
				{
					$field = 'projectteam' . $side . '_id';
					$legacy = 'matchpart' . $side;
					$references = [];
					foreach ($result as $row)
					{
						$references[] = [$field => array_key_exists($legacy, $row) ? $row[$legacy] : ($row[$field] ?? null)];
					}
					$this->validateExportReference($references, $field, $this->_projectteam, true, 'Match');
				}
			}
			$result[0]['object'] = 'Match';
			$this->_match        = $result;

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getSportsManagementVersion()
	 *
	 * @return
	 */
	private function _getSportsManagementVersion()
	{
		$exportRoutine = '2010-09-23 15:00:00';
		$this->query->select('manifest_cache');
		$this->query->from('#__extensions');
		$this->query->where('name LIKE ' . $this->jsmdb->Quote('' . 'com_sportsmanagement' . ''));
		$this->jsmdb->setQuery($this->query);
		$manifest_cache = json_decode((string) $this->jsmdb->loadResult(), true);

		if (!empty($manifest_cache['version']))
		{
			$result[0]['version']       = $manifest_cache['version'];
			$result[0]['exportversion'] = $manifest_cache['version'];
			$result[0]['exportRoutine'] = $exportRoutine;
			$result[0]['exportDate']    = date('Y-m-d');
			$result[0]['exportTime']    = date('H:i:s');

			$result[0]['exportSystem'] = $this->app->get('sitename', '');

			$result[0]['object'] = 'SportsManagementVersion';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getSportsTypeData()
	 *
	 * @return
	 */
	private function _getSportsTypeData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_sports_type');
		$referenceId = XmlImportIdentifier::positiveId($this->_project[0]['sports_type_id'] ?? null);
		if (!$referenceId)
		{
			throw new \RuntimeException('Invalid XML export project reference: sports_type_id', 500);
		}
		$this->query->where($this->jsmdb->quoteName('id') . ' = :id')->bind(':id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		$this->validateExportReference($this->_project, 'sports_type_id', $result, false, 'SportsManagement');

		if (!empty($result))
		{
			$result[0]['object'] = 'SportsType';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getLeagueData()
	 *
	 * @return
	 */
	private function _getLeagueData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_league');
		$referenceId = XmlImportIdentifier::positiveId($this->_project[0]['league_id'] ?? null);
		if (!$referenceId)
		{
			throw new \RuntimeException('Invalid XML export project reference: league_id', 500);
		}
		$this->query->where($this->jsmdb->quoteName('id') . ' = :id')->bind(':id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		$this->validateExportReference($this->_project, 'league_id', $result, false, 'SportsManagement');

		if (!empty($result))
		{
			$result[0]['object'] = 'League';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getSeasonData()
	 *
	 * @return
	 */
	private function _getSeasonData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_season');
		$referenceId = XmlImportIdentifier::positiveId($this->_project[0]['season_id'] ?? null);
		if (!$referenceId)
		{
			throw new \RuntimeException('Invalid XML export project reference: season_id', 500);
		}
		$this->query->where($this->jsmdb->quoteName('id') . ' = :id')->bind(':id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		$this->validateExportReference($this->_project, 'season_id', $result, false, 'SportsManagement');

		if (!empty($result))
		{
			$result[0]['object'] = 'Season';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getTemplateData()
	 *
	 * @return
	 */
	private function _getTemplateData()
	{
		// This is the master template
		if ($this->_project[0]['master_template'] == 0)
		{
			$master_template_id = $this->_project_id;
		}
		else
		{
			$master_template_id = $this->_project[0]['master_template'];
		}

		$this->query->select('*');
		$this->query->from('#__sportsmanagement_template_config');
		$referenceId = XmlImportIdentifier::positiveId($master_template_id);
		 $this->query->where($this->jsmdb->quoteName('project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			$result[0]['object'] = 'Template';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getDivisionData()
	 *
	 * @return
	 */
	private function _getDivisionData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_division');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		$this->_division = $result;
		$this->validateExportReference($result, 'parent_id', $result, true, 'LeagueDivision');

		if (!empty($result))
		{
			$result[0]['object'] = 'LeagueDivision';

			return $result;
		}

		return false;
	}


	/**
	 * sportsmanagementModelJLXMLExports::_getProjectTeamData()
	 *
	 * @return
	 */
	private function _getProjectTeamData()
	{
		$this->query->select(
			'pt.id,
        pt.project_id,
        st.team_id,
        st.id as season_team_id,
        pt.division_id,
        pt.standard_playground,
        pt.start_points,
        pt.points_finally,
        pt.neg_points_finally,
        pt.matches_finally,
        pt.won_finally,
  pt.draws_finally,
  pt.lost_finally,
  pt.homegoals_finally,
  pt.guestgoals_finally,
  pt.diffgoals_finally,
  pt.is_in_score,
  pt.use_finally,
  pt.admin,
  pt.info,
  pt.notes,
  pt.reason,
  pt.checked_out,
  pt.checked_out_time'
		);
		$this->query->from('#__sportsmanagement_project_team as pt');
		$this->query->join('INNER', '#__sportsmanagement_season_team_id AS st on st.id = pt.team_id');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('pt.project_id') . ' = :pt_project_id')->bind(':pt_project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			$this->validateExportReference($result, 'division_id', $this->_division, true, 'ProjectTeam');
			$result[0]['object'] = 'ProjectTeam';
			$this->_projectteam  =& $result;

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getProjectRefereeData()
	 *
	 * @return
	 */
	private function _getProjectRefereeData()
	{
		$this->query->select('pr.*');
		$this->query->select('sp.person_id AS export_person_id');
		$this->query->from('#__sportsmanagement_project_referee AS pr');
		$this->query->join('LEFT', '#__sportsmanagement_season_person_id AS sp ON sp.id = pr.person_id AND sp.season_id = :refereeSeason');
		$seasonId = XmlImportIdentifier::positiveId($this->_project[0]['season_id'] ?? null);
		if ($seasonId <= 0)
		{
			throw new \RuntimeException('Export project has no valid season.', 500);
		}
		$this->query->bind(':refereeSeason', $seasonId, ParameterType::INTEGER);
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('pr.project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			foreach ($result as &$row)
			{
				$personId = XmlImportIdentifier::positiveId($row['export_person_id'] ?? null);
				if ($personId <= 0)
				{
					throw new \RuntimeException('Invalid seasonal referee reference.', 500);
				}
				$row['person_id'] = $personId;
				unset($row['export_person_id']);
			}
			unset($row);

			$result[0]['object']   = 'ProjectReferee';
			$this->_projectreferee =& $result;

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getProjectPositionData()
	 *
	 * @return
	 */
	private function _getProjectPositionData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_project_position');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			$result[0]['object']    = 'ProjectPosition';
			$this->_projectposition =& $result;

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getTeamData()
	 *
	 * @return
	 */
	private function _getTeamData()
	{
		$team_ids = $this->_getIdFromData('season_team_id', $this->_projectteam);

		if (is_array($team_ids) && count($team_ids) > 0)
		{
			$ids = array_values(array_unique($team_ids));
			$this->query->select('t.*');
			$this->query->from('#__sportsmanagement_team as t');
			$this->query->join('LEFT', '#__sportsmanagement_season_team_id AS st on st.team_id = t.id');
			$this->query->join('LEFT', '#__sportsmanagement_project_team AS pt ON pt.team_id = st.id');
			$this->query->whereIn($this->jsmdb->quoteName('st.id'), $ids, ParameterType::INTEGER);
			$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('pt.project_id') . ' = :pt_project_id')->bind(':pt_project_id', $referenceId, ParameterType::INTEGER);
			$this->query->order('name');
			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_projectteam, 'team_id', $result, false, 'ProjectTeam');

			if (!empty($result))
			{
				$result[0]['object'] = 'JL_Team';
				$this->_team         =& $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_projectteam, 'team_id', [], false, 'ProjectTeam');

		return false;
	}


	/**
	 * sportsmanagementModelJLXMLExports::_getClubData()
	 *
	 * @return
	 */
	private function _getClubData()
	{
		$cIDs         = array();
		$teamClub_ids = $this->_getIdFromData('club_id', $this->_team);

		if (is_array($teamClub_ids))
		{
			$cIDs = array_merge($cIDs, $teamClub_ids);
		}

		if (is_array($cIDs) && count($cIDs) > 0)
		{
			$ids = array_values(array_unique($cIDs));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_club');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);
			$this->query->order('name');
			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_team, 'club_id', $result, true, 'JL_Team');

			if (!empty($result))
			{
				$result[0]['object'] = 'Club';
				$this->_club         = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_team, 'club_id', [], true, 'JL_Team');

		return false;
	}


	/**
	 * sportsmanagementModelJLXMLExports::_getRoundData()
	 *
	 * @return
	 */
	private function _getRoundData()
	{
		$this->query->select('*');
		$this->query->from('#__sportsmanagement_round');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		 $this->query->where($this->jsmdb->quoteName('project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		$this->_round = $result;

		if (!empty($result))
		{
			$result[0]['object'] = 'Round';

			return $result;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getPlaygroundData()
	 *
	 * @return
	 */
	private function _getPlaygroundData()
	{
		$pgIDs               = array();
		$clubsPlayground_ids = $this->_getIdFromData('standard_playground', $this->_club);

		if (is_array($clubsPlayground_ids))
		{
			$pgIDs = array_merge($pgIDs, $clubsPlayground_ids);
		}

		$projectTeamsPlayground_ids = $this->_getIdFromData('standard_playground', $this->_projectteam);

		if (is_array($projectTeamsPlayground_ids))
		{
			$pgIDs = array_merge($pgIDs, $projectTeamsPlayground_ids);
		}

		$matchPlayground_ids = $this->_getIdFromData('playground_id', $this->_match);

		if (is_array($matchPlayground_ids))
		{
			$pgIDs = array_merge($pgIDs, $matchPlayground_ids);
		}

		if (is_array($pgIDs) && count($pgIDs) > 0)
		{
			$ids = array_values(array_unique($pgIDs));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_playground');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);
			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_club, 'standard_playground', $result, true, 'Club');
			$this->validateExportReference($this->_projectteam, 'standard_playground', $result, true, 'ProjectTeam');
			$this->validateExportReference($this->_match, 'playground_id', $result, true, 'Match');

			if (!empty($result))
			{
				$result[0]['object'] = 'Playground';
				$this->_playground   = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_club, 'standard_playground', [], true, 'Club');
		$this->validateExportReference($this->_projectteam, 'standard_playground', [], true, 'ProjectTeam');
		$this->validateExportReference($this->_match, 'playground_id', [], true, 'Match');

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getTeamPlayerData()
	 *
	 * @return
	 */
	private function _getTeamPlayerData()
	{
		$this->_teamplayer = $this->loadSeasonalMembers(1, 'TeamPlayer');

		return $this->_teamplayer ?: false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getTeamStaffData()
	 *
	 * @return
	 */
	private function _getTeamStaffData()
	{
		$this->_teamstaff = $this->loadSeasonalMembers(2, 'TeamStaff');

		return $this->_teamstaff ?: false;
	}

	/**
	 * Export season/team members using the same assignment IDs as match relations.
	 * Scope membership to the selected project's teams and season, and expose
	 * the master person ID and project-team ID expected by the XML importer.
	 * @param int $role Player (1) or staff (2) role.
	 * @param string $label Historical XML record type.
	 * @return array Export rows or an empty array when no members exist.
	 */
	private function loadSeasonalMembers(int $role, string $label): array
	{
		$ids = $this->_getIdFromData('id', $this->_projectteam);
		if (!$ids)
		{
			return [];
		}

		$seasonId = XmlImportIdentifier::positiveId($this->_project[0]['season_id'] ?? null);
		$projectId = XmlImportIdentifier::positiveId($this->_project_id);
		if (!$seasonId || !$projectId)
		{
			throw new \RuntimeException('Missing project or season for member export.', 500);
		}

		$this->query->select('sp.*');
		$this->query->select('pt.id AS projectteam_id');
		$this->query->from('#__sportsmanagement_season_team_person_id AS sp');
		$this->query->join('INNER', '#__sportsmanagement_season_team_id AS st ON st.team_id = sp.team_id AND st.season_id = sp.season_id');
		$this->query->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.team_id = st.id');
		$this->query->whereIn($this->jsmdb->quoteName('pt.id'), $ids, ParameterType::INTEGER);
		$this->query->where('pt.project_id = :memberProject')->bind(':memberProject', $projectId, ParameterType::INTEGER);
		$this->query->where('sp.season_id = :memberSeason')->bind(':memberSeason', $seasonId, ParameterType::INTEGER);
		$this->query->where('sp.persontype = :memberRole')->bind(':memberRole', $role, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$rows = $this->jsmdb->loadAssocList() ?: [];

		$positionIds = array_fill_keys($this->_getIdFromData('id', $this->_projectposition), true);
		foreach ($rows as &$row)
		{
			foreach (['id', 'person_id', 'projectteam_id'] as $field)
			{
				$row[$field] = XmlImportIdentifier::positiveId($row[$field] ?? null);
				if (!$row[$field])
				{
					throw new \RuntimeException('Invalid seasonal member export reference.', 500);
				}
			}
			// Project positions are project-specific; never export a foreign project ID.
			$positionId = XmlImportIdentifier::positiveId($row['project_position_id'] ?? null);
			$row['project_position_id'] = isset($positionIds[$positionId]) ? $positionId : 0;
		}
		unset($row);

		if ($rows)
		{
			$rows[0]['object'] = $label;
		}

		return $rows;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getTeamTrainingData()
	 *
	 * @return
	 */
	private function _getTeamTrainingData()
	{
		$teamtraining_ids = $this->_getIdFromData('id', $this->_projectteam);

		if (is_array($teamtraining_ids) && count($teamtraining_ids) > 0)
		{
			$ids = array_values(array_unique($teamtraining_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_team_trainingdata');
			$this->query->whereIn($this->jsmdb->quoteName('project_team_id'), $ids, ParameterType::INTEGER);

			try
			{
				$this->jsmdb->setQuery($this->query);
				$result = $this->jsmdb->loadAssocList();

				if (!empty($result))
				{
					$result[0]['object']     = 'TeamTraining';
					$this->_teamtrainingdata = $result;

					return $result;
				}
			}
			catch (Exception $e)
			{
				$this->app->enqueueMessage(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getMessage()), 'error');
				$this->app->enqueueMessage(Text::_(__METHOD__ . ' ' . __LINE__ . ' ' . $e->getCode()), 'error');
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getPositionData()
	 *
	 * @return
	 */
	private function _getPositionData()
	{
		$position_ids = $this->_getIdFromData('position_id', $this->_projectposition);

		if (is_array($position_ids) && count($position_ids) > 0)
		{
			$ids = array_values(array_unique($position_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_position');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_projectposition, 'position_id', $result, false, 'ProjectPosition');

			if (!empty($result))
			{
				$result[0]['object'] = 'Position';
				$this->_position     = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_projectposition, 'position_id', [], false, 'ProjectPosition');

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getParentPositionData()
	 *
	 * @return
	 */
	private function _getParentPositionData()
	{
		$position_ids = $this->_getIdFromData('parent_id', $this->_position);

		if (is_array($position_ids) && count($position_ids) > 0)
		{
			$ids = array_values(array_unique($position_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_position');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_position, 'parent_id', $result, true, 'Position');

			if (!empty($result))
			{
				$result[0]['object']   = 'ParentPosition';
				$this->_parentposition = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_position, 'parent_id', [], true, 'Position');

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getPersonData()
	 *
	 * @return
	 */
	private function _getPersonData()
	{
		$pgIDs = array();

		$teamPlayer_ids = $this->_getIdFromData('person_id', $this->_teamplayer);

		if (is_array($teamPlayer_ids))
		{
			$pgIDs = array_merge($pgIDs, $teamPlayer_ids);
		}

		$teamStaff_ids = $this->_getIdFromData('person_id', $this->_teamstaff);

		if (is_array($teamStaff_ids))
		{
			$pgIDs = array_merge($pgIDs, $teamStaff_ids);
		}

		$projectReferee_ids = $this->_getIdFromData('person_id', $this->_projectreferee);

		if (is_array($projectReferee_ids))
		{
			$pgIDs = array_merge($pgIDs, $projectReferee_ids);
		}

		if (is_array($pgIDs) && count($pgIDs) > 0)
		{
			$ids = array_values(array_unique($pgIDs));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_person');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_teamplayer, 'person_id', $result, false, 'TeamPlayer');
			$this->validateExportReference($this->_teamstaff, 'person_id', $result, false, 'TeamStaff');
			$this->validateExportReference($this->_projectreferee, 'person_id', $result, false, 'ProjectReferee');

			if (!empty($result))
			{
				$result[0]['object'] = 'Person';
				$this->_person       = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_teamplayer, 'person_id', [], false, 'TeamPlayer');
		$this->validateExportReference($this->_teamstaff, 'person_id', [], false, 'TeamStaff');
		$this->validateExportReference($this->_projectreferee, 'person_id', [], false, 'ProjectReferee');

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchEvent()
	 *
	 * @return
	 */
	private function _getMatchEvent()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_event');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, true, 'MatchEvent');
				$this->validateExportReference($result, 'teamplayer_id2', $this->_teamplayer, true, 'MatchEvent');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchEvent');
				$result[0]['object'] = 'MatchEvent';
				$this->_matchevent   = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getEventType()
	 *
	 * @return
	 */
	private function _getEventType()
	{
		$eventtype_ids = $this->_getIdFromData('event_type_id', $this->_matchevent);

		if (is_array($eventtype_ids) && count($eventtype_ids) > 0)
		{
			$ids = array_values(array_unique($eventtype_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_eventtype');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_matchevent, 'event_type_id', $result, false, 'MatchEvent');

			if (!empty($result))
			{
				$result[0]['object'] = 'EventType';
				$this->_eventtype    = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_matchevent, 'event_type_id', [], false, 'MatchEvent');

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getPositionEventType()
	 *
	 * @return
	 */
	private function _getPositionEventType()
	{
		$eventtype_ids = $this->_getIdFromData('id', $this->_eventtype);
		$position_ids  = $this->_getIdFromData('id', $this->_position);

		if (!empty($eventtype_ids) && !empty($position_ids))
		{
			$event_ids = array_values(array_unique($eventtype_ids));
			$position_ids = array_values(array_unique($position_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_position_eventtype');
			$this->query->whereIn($this->jsmdb->quoteName('eventtype_id'), $event_ids, ParameterType::INTEGER);
			$this->query->whereIn($this->jsmdb->quoteName('position_id'), $position_ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result[0]['object'] = 'PositionEventType';

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchStatistic()
	 *
	 * @return
	 */
	private function _getMatchStatistic()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, false, 'MatchStatistic');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchStatistic');
				$result[0]['object']   = 'MatchStatistic';
				$this->_matchstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchStaffStatistic()
	 *
	 * @return
	 */
	private function _getMatchStaffStatistic()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_staff_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'team_staff_id', $this->_teamstaff, false, 'MatchStaffStatistic');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchStaffStatistic');
				$result[0]['object']        = 'MatchStaffStatistic';
				$this->_matchstaffstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getPositionStatistic()
	 *
	 * @return
	 */
	private function _getPositionStatistic()
	{
		$position_ids = $this->_getIdFromData('id', $this->_position);

		if (is_array($position_ids) && count($position_ids) > 0)
		{
			$ids = array_values(array_unique($position_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_position_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('position_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result[0]['object']      = 'PositionStatistic';
				$this->_positionstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getStatistic()
	 *
	 * @return
	 */
	private function _getStatistic()
	{
		$sIDs = array();

		$matchstatistic_ids = $this->_getIdFromData('statistic_id', $this->_matchstatistic);    // Get all ids of match statistics assigned to the actual project

		if (is_array($matchstatistic_ids))
		{
			$sIDs = array_merge($sIDs, $matchstatistic_ids);
		}

		$matchstaffstatistic_ids = $this->_getIdFromData('statistic_id', $this->_matchstaffstatistic);    // Get all ids of match staff statistic assigned to the actual project

		if (is_array($matchstaffstatistic_ids))
		{
			$sIDs = array_merge($sIDs, $matchstaffstatistic_ids);
		}

		$positionstatistic_ids = $this->_getIdFromData('statistic_id', $this->_positionstatistic);    // Get all ids of position statistic assigned to the actual project

		if (is_array($positionstatistic_ids))
		{
			$sIDs = array_merge($sIDs, $positionstatistic_ids);
		}

		if (is_array($sIDs) && count($sIDs) > 0)
		{
			$ids = array_values(array_unique($sIDs));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_matchstatistic, 'statistic_id', $result, false, 'MatchStatistic');
			$this->validateExportReference($this->_matchstaffstatistic, 'statistic_id', $result, false, 'MatchStaffStatistic');
			$this->validateExportReference($this->_positionstatistic, 'statistic_id', $result, false, 'PositionStatistic');

			if (!empty($result))
			{
				$result[0]['object'] = 'Statistic';
				$this->_statistic    = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_matchstatistic, 'statistic_id', [], false, 'MatchStatistic');
		$this->validateExportReference($this->_matchstaffstatistic, 'statistic_id', [], false, 'MatchStaffStatistic');
		$this->validateExportReference($this->_positionstatistic, 'statistic_id', [], false, 'PositionStatistic');

		return false;
	}

	/**
	 * downloadXml
	 *
	 * Pop-up the browser's download window with the generated xml file
	 *
	 * @param   string  $data  generated xml data
	 *
	 * @return null
	 * @since 1.5.0a
	 *
	 */
	public function downloadXml($data, $table)
	{
		$filename = $this->buildExportDownloadFilename((string) $table);

		header('Content-Type: text/xml; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Expires: 0');
		header('Cache-Control: no-cache, no-store, must-revalidate');
		header('Pragma: no-cache');

		if (ob_get_level() > 0 && (ob_get_status()['flags'] & PHP_OUTPUT_HANDLER_CLEANABLE))
		{
			ob_clean();
		}
		echo (string) $data;
	}

	/**
	 * Build a safe filename from the already loaded project or the selected
	 * database when the historical download method is called independently.
	 * @param string $table Optional export collection name.
	 * @return string Sanitised timestamped attachment name.
	 */
	private function buildExportDownloadFilename(string $table): string
	{
		$name = 'sportsmanagement-export';
		$projectId = XmlImportIdentifier::positiveId($this->jinput->getInt('pid', 0));
		if (!$projectId)
		{
			$option = $this->jinput->getCmd('option', 'com_sportsmanagement');
			$projectId = XmlImportIdentifier::positiveId($this->app->getUserState($option . 'project'));
		}
		if ($projectId && XmlImportIdentifier::positiveId($this->_project[0]['id'] ?? null) === $projectId)
		{
			$name = (string) ($this->_project[0]['name'] ?? $name);
		}
		elseif ($projectId)
		{
			$query = $this->jsmdb->createQuery()
				->select($this->jsmdb->quoteName('name'))
				->from($this->jsmdb->quoteName('#__sportsmanagement_project'))
				->where($this->jsmdb->quoteName('id') . ' = :projectId')
				->bind(':projectId', $projectId, ParameterType::INTEGER);
			$this->jsmdb->setQuery($query, 0, 1);
			$name = trim((string) $this->jsmdb->loadResult()) ?: $name;
		}
		$safeName = OutputFilter::stringURLSafe($name . ($table !== '' ? '-' . $table : ''));
		$safeName = trim((string) preg_replace('/[^a-zA-Z0-9._-]/', '-', $safeName), '.-');

		return ($safeName ?: 'sportsmanagement-export') . '-' . date('ymd-His') . '.jlg';
	}

	/**
	 * Verify that a match relation can be resolved from the exported collection.
	 * Reject broken references before emitting a download that cannot be reimported.
	 * Optional references may be absent or zero, but malformed values are rejected.
	 * @param array $rows Match relation records.
	 * @param string $field Foreign key field to verify.
	 * @param array $targets Exported destination records.
	 * @param bool $optional Whether an absent reference is permitted.
	 * @param string $label Trusted XML record type for error reporting.
	 * @return void
	 * @throws \RuntimeException When a reference cannot be resolved.
	 */
	private function validateExportReference(array $rows, string $field, array $targets, bool $optional, string $label): void
	{
		XmlExportReferenceValidator::validate($rows, $field, $targets, $optional, $label);
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchPlayerData()
	 *
	 * @return
	 */
	private function _getMatchPlayerData()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_player');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, false, 'MatchPlayer');
				$this->validateExportReference($result, 'in_for', $this->_teamplayer, true, 'MatchPlayer');
				$result[0]['object'] = 'MatchPlayer';
				$this->_matchplayer  = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchStaffData()
	 *
	 * @return
	 */
	private function _getMatchStaffData()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_staff');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'team_staff_id', $this->_teamstaff, false, 'MatchStaff');
				$result[0]['object'] = 'MatchStaff';
				$this->_matchstaff   = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * sportsmanagementModelJLXMLExports::_getMatchRefereeData()
	 *
	 * @return
	 */
	private function _getMatchRefereeData()
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_match_referee');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'project_referee_id', $this->_projectreferee, false, 'MatchReferee');
				$result[0]['object'] = 'MatchReferee';
				$this->_matchreferee = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

}
