<?php
/**
 * Native SportsManagement project XML export service.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy
 * @copyright  Copyright (C) 2013-2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Collect and serialize project data without MVC or HTTP dependencies. */
final class XmlProjectExportService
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

	/** @var array<int,int> Roles of the exported project's position definitions. */
	private array $projectPositionRoles = [];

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

	/** @var array<int,array<int,int>> Verified legacy-to-current membership IDs by role. */
	private array $memberAliases = [1 => [], 2 => []];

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

	/** @var array<int,array<int,bool>>|null Match participant index for the current export. */
	private ?array $matchTeamIndex = null;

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

	/** @var array Position/event associations for the current export. */
	private array $positionEventTypes = [];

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
	 * Initialise the exporter with the component-selected database connection.
	 * @param \Joomla\Database\DatabaseInterface $jsmdb Selected SQL connection.
	 * @param string $siteName Export system label.
	 * @param DatabaseInterface|null $metadataDatabase Local Joomla database for extension metadata; defaults to the selected connection.
	 */
	public function __construct(private readonly DatabaseInterface $jsmdb, private readonly string $siteName = '', private readonly ?DatabaseInterface $metadataDatabase = null)
	{
		$this->query = $jsmdb->createQuery();
	}

	/** @var \Joomla\Database\QueryInterface Query builder for export collectors. */
	private $query;

	/**
	 * Generate project XML without sending HTTP headers or closing Joomla.
	 * Reset all collected records before each build to prevent stale data
	 * from a previous project entering the new document.
	 * @param int $projectId Positive project identifier.
	 * @param bool $updateOnly Whether to export only match updates.
	 * @return string Complete historical JLG XML document.
	 * @throws \RuntimeException When the project or required references are invalid.
	 */
	public function buildProjectXml(int $projectId, bool $updateOnly = false): string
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

			// Get position data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getProjectPositionData());

			// Get referee data of project
			$this->query->clear();
			$output .= $this->_addToXml($this->_getProjectRefereeData());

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

			// Collect position links first, including events not yet used in matches.
			$this->query->clear();
			$positionEvents = $this->_getPositionEventType();

			$this->query->clear();
			$output .= $this->_addToXml($this->_getEventType());
			$output .= $this->_addToXml($positionEvents);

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

			// Export the tournament hierarchy after its project dependencies.
			$output .= $this->exportTournamentData();
		}

		// Close the project
		$output .= '</project>';

		return $output;
	}

	/**
	 * Export tournament trees, nodes and match links in dependency order.
	 * Scope the initial query to the selected project and each subsequent
	 * query to the verified parent IDs. Reject dangling or cross-project
	 * division, team and match references rather than exporting broken links.
	 * Only portable fields are selected; checkout and modification metadata
	 * remain local. Empty hierarchies do not trigger dependent queries.
	 * @return string Serialized tournament records in the historical XML format.
	 * @throws \RuntimeException If a required exported reference is invalid.
	 */
	private function exportTournamentData(): string
	{
		$this->query->clear();
		$projectId = $this->_project_id;
		$this->query->select('id, project_id, division_id, tree_i, name, global_bestof, global_matchday, global_known, global_fake, leafed, mirror, hide, trophypic, extended, published')
			->from('#__sportsmanagement_treeto')
			->where($this->jsmdb->quoteName('project_id') . ' = :treeProject')
			->bind(':treeProject', $projectId, ParameterType::INTEGER)
			->order($this->jsmdb->quoteName('id') . ' ASC');
		$this->jsmdb->setQuery($this->query);
		$trees = $this->jsmdb->loadAssocList() ?: [];
		if ($trees === [])
		{
			return '';
		}

		$this->validateExportReference($trees, 'project_id', $this->_project, false, 'Treeto');
		$this->validateExportReference($trees, 'division_id', $this->_division, true, 'Treeto');
		$treeIds = $this->_getIdFromData('id', $trees);
		if (count($treeIds) !== count($trees))
		{
			throw new \RuntimeException('Invalid or duplicate XML export tournament ID.', 500);
		}
		$trees[0]['object'] = 'Treeto';
		$output = $this->_addToXml($trees);

		$this->query->clear();
		$this->query->select('id, treeto_id, node, ' . $this->jsmdb->quoteName('row') . ', bestof, title, content, team_id, published, is_leaf, is_lock, is_ready, got_lc, got_rc, roundcode')
			->from('#__sportsmanagement_treeto_node')
			->whereIn($this->jsmdb->quoteName('treeto_id'), $treeIds, ParameterType::INTEGER)
			->order($this->jsmdb->quoteName('id') . ' ASC');
		$this->jsmdb->setQuery($this->query);
		$nodes = $this->jsmdb->loadAssocList() ?: [];
		if ($nodes === [])
		{
			return $output;
		}

		$this->validateExportReference($nodes, 'treeto_id', $trees, false, 'TreetoNode');
		$this->validateExportReference($nodes, 'team_id', $this->_projectteam, true, 'TreetoNode');
		$nodeIds = $this->_getIdFromData('id', $nodes);
		if (count($nodeIds) !== count($nodes))
		{
			throw new \RuntimeException('Invalid or duplicate XML export tournament node ID.', 500);
		}
		$nodes[0]['object'] = 'TreetoNode';
		$output .= $this->_addToXml($nodes);

		$this->query->clear();
		$this->query->select('id, node_id, match_id, published')
			->from('#__sportsmanagement_treeto_match')
			->whereIn($this->jsmdb->quoteName('node_id'), $nodeIds, ParameterType::INTEGER)
			->order($this->jsmdb->quoteName('id') . ' ASC');
		$this->jsmdb->setQuery($this->query);
		$links = $this->jsmdb->loadAssocList() ?: [];
		if ($links !== [])
		{
			$this->validateExportReference($links, 'node_id', $nodes, false, 'TreetoMatch');
			$this->validateExportReference($links, 'match_id', $this->_match, false, 'TreetoMatch');
			if (count($this->_getIdFromData('id', $links)) !== count($links))
			{
				throw new \RuntimeException('Invalid or duplicate XML export tournament match ID.', 500);
			}
			$links[0]['object'] = 'TreetoMatch';
			$output .= $this->_addToXml($links);
		}

		return $output;
	}

	/**
	 * Return the project snapshot loaded during the last successful lookup.
	 * @return array Project records used for attachment naming.
	 */
	public function projectRecords(): array
	{
		return $this->_project;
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
		$this->projectPositionRoles = [];
		$this->_team = [];
		$this->_teamplayer = [];
		$this->_teamstaff = [];
		$this->memberAliases = [1 => [], 2 => []];
		$this->_teamtrainingdata = [];
		$this->_match = [];
		$this->matchTeamIndex = null;
		$this->_club = [];
		$this->_playground = [];
		$this->_matchplayer = [];
		$this->_matchstaff = [];
		$this->_matchreferee = [];
		$this->_person = [];
		$this->_matchevent = [];
		$this->_eventtype = [];
		$this->positionEventTypes = [];
		$this->_position = [];
		$this->_parentposition = [];
		$this->_matchstaffstatistic = [];
		$this->_matchstatistic = [];
		$this->_positionstatistic = [];
		$this->_statistic = [];
	}

	/**
	 * Extract unique positive identifiers from records, preserving source order.
	 * The historical name lookup returns unique nonempty string values instead.
	 * @param string $id Field name.
	 * @param mixed $array Record collection or empty legacy result.
	 * @return array Unique identifiers or names.
	 */
	private function _getIdFromData($id, $array): array
	{
		if ($id !== 'name')
		{
			return XmlExportReferenceValidator::identifiers((string) $id, (array) $array);
		}

		$values = [];
		foreach ((array) $array as $row)
		{
			if (is_array($row) && isset($row['name']) && is_string($row['name']) && $row['name'] !== '')
			{
				$values[] = $row['name'];
			}
		}

		return array_values(array_unique($values));
	}

	/**
	 * Load the selected project by its bound ID and retain its record snapshot for downstream collectors and attachment naming.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getProjectData(): array|false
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
	private function _addToXml($data): string
	{
		return XmlExportSerializer::serialize($data);
	}

	/**
	 * Load matches through their project rounds, preserving match identifiers.
	 * For full exports, validate rounds, divisions, participants, recorded outcomes
	 * and linked matches against exported records. Remove local audit and user
	 * references from both full and result-only exports.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchData(): array|false
	{
		$this->matchTeamIndex = null;
		$this->_match = [];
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
			if (!$this->_update)
			{
				foreach (['old_match_id', 'new_match_id', 'next_match_id'] as $field)
				{
					$this->validateExportReference($result, $field, $result, true, 'Match');
				}
				$this->validateMatchOutcomes($result);
			}

			foreach ($result as &$row)
			{
				foreach (['checked_out', 'checked_out_time', 'modified', 'modified_by', 'extendeduser', 'approved_user', 'content_id', 'gcal_event_id'] as $field)
				{
					unset($row[$field]);
				}
			}
			unset($row);
			$result[0]['object'] = 'Match';
			$this->_match        = $result;

			return $result;
		}

		return false;
	}

	/**
	 * Validate recorded winner and loser IDs against each match's participants.
	 * Legacy matchpart references retain precedence over current team fields.
	 * Optional unknown outcomes are allowed; contradictory or unrelated IDs
	 * abort a full export without guessing results from the scores.
	 * @param array $rows Exported match records.
	 * @return void
	 * @throws \RuntimeException When an outcome reference is invalid.
	 */
	private function validateMatchOutcomes(array $rows): void
	{
		foreach ($rows as $row)
		{
			$teams = [];
			foreach ([1, 2] as $side)
			{
				$legacy = 'matchpart' . $side;
				$id = XmlImportIdentifier::positiveId(array_key_exists($legacy, $row)
					? $row[$legacy] : ($row['projectteam' . $side . '_id'] ?? null));
				if ($id > 0)
				{
					$teams[$id] = true;
				}
			}
			$outcomes = [];
			foreach (['team_won', 'team_lost'] as $field)
			{
				$raw = $row[$field] ?? null;
				if (XmlImportIdentifier::isAbsentId($raw))
				{
					continue;
				}
				$id = XmlImportIdentifier::positiveId($raw);
				if (!$id || !isset($teams[$id]) || isset($outcomes[$id]))
				{
					throw new \RuntimeException('Invalid XML export outcome reference: Match.' . $field, 500);
				}
				$outcomes[$id] = true;
			}
		}
	}

	/**
	 * Read component manifest metadata and construct the historical export-version record with the export date, time and configured site label.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getSportsManagementVersion(): array|false
	{
		$exportRoutine = '2010-09-23 15:00:00';
		$database = $this->metadataDatabase ?? $this->jsmdb;
		$element = 'com_sportsmanagement';
		$type = 'component';
		$query = $database->createQuery()
			->select($database->quoteName('manifest_cache'))
			->from($database->quoteName('#__extensions'))
			->where($database->quoteName('element') . ' = :element')
			->where($database->quoteName('type') . ' = :type')
			->bind(':element', $element, ParameterType::STRING)
			->bind(':type', $type, ParameterType::STRING);
		$database->setQuery($query, 0, 1);
		$manifest_cache = json_decode((string) $database->loadResult(), true);
		$version = is_array($manifest_cache) ? ($manifest_cache['version'] ?? null) : null;

		if (is_string($version) && trim($version) !== '')
		{
			$result[0]['version']       = $version;
			$result[0]['exportversion'] = $version;
			$result[0]['exportRoutine'] = $exportRoutine;
			$result[0]['exportDate']    = date('Y-m-d');
			$result[0]['exportTime']    = date('H:i:s');

			$result[0]['exportSystem'] = $this->siteName;

			$result[0]['object'] = 'SportsManagementVersion';

			return $result;
		}

		return false;
	}

	/**
	 * Resolve the project's required sport type using a bound positive ID and reject missing or inconsistent master records.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getSportsTypeData(): array|false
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
	 * Resolve the project's required league using a bound positive ID and reject missing or inconsistent master records.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getLeagueData(): array|false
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
	 * Resolve the project's required season using a bound positive ID and reject missing or inconsistent master records.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getSeasonData(): array|false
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
	 * Load configuration templates belonging to the selected project, preserving the historical template record format.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getTemplateData(): array|false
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
	 * Load and cache the selected project's divisions, checking that every specified parent division belongs to the exported collection.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getDivisionData(): array|false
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
	 * Resolve project teams to their seasonal and master team identifiers while retaining project-specific division and standard venue assignments.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getProjectTeamData(): array|false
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
  pt.info,
  pt.notes,
  pt.reason,
  pt.picture,
  pt.trikot_home,
  pt.trikot_away,
  pt.extended,
  pt.penalty_points,
  pt.finaltablerank,
  pt.champion,
  pt.published,
  pt.cr_picture,
  pt.picturenotes'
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
	 * Load project referees and resolve same-season referee or historical role-zero references to master persons, retaining the original referee IDs. Never reinterpret an unresolved seasonal ID as a master person ID.
	 * Validate optional project positions against the collected definitions and require the referee role for populated positions.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getProjectRefereeData(): array|false
	{
		$this->query->select('pr.id, pr.project_id, pr.person_id, pr.project_position_id, pr.notes, pr.picture, pr.published, pr.extended, pr.ordering, pr.cr_picture');
		$this->query->select('sp.person_id AS export_person_id');
		$this->query->from('#__sportsmanagement_project_referee AS pr');
		// A project referee may reference a historical role-zero seasonal person,
		// but never an explicitly assigned player or staff record.
		$this->query->join('LEFT', '#__sportsmanagement_season_person_id AS sp ON sp.id = pr.person_id AND sp.season_id = :refereeSeason AND sp.persontype IN (0, 3)');
		$this->query->select('refereePosition.persontype AS export_referee_position_role');
		$this->query->join('LEFT', '#__sportsmanagement_project_position AS refereeProjectPosition ON refereeProjectPosition.id = pr.project_position_id AND refereeProjectPosition.project_id = pr.project_id');
		$this->query->join('LEFT', '#__sportsmanagement_position AS refereePosition ON refereePosition.id = refereeProjectPosition.position_id');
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
				$rawPositionId = $row['project_position_id'] ?? null;
				if (!XmlImportIdentifier::isAbsentId($rawPositionId)
					&& XmlImportIdentifier::positiveId($row['export_referee_position_role'] ?? null) !== 3)
				{
					throw new \RuntimeException('Invalid referee project position role.', 500);
				}
				$row['person_id'] = $personId;
				unset($row['export_person_id'], $row['export_referee_position_role']);
			}
			unset($row);

			$this->validateExportReference($result, 'project_position_id', $this->_projectposition, true, 'ProjectReferee');
			$result[0]['object']   = 'ProjectReferee';
			$this->_projectreferee =& $result;

			return $result;
		}

		return false;
	}

	/**
	 * Load portable project-position fields, retaining identifiers and publication
	 * state for member and position-master exports without local audit metadata.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getProjectPositionData(): array|false
	{
		$this->projectPositionRoles = [];
		$this->query->select('pp.id, pp.project_id, pp.position_id, pp.published');
		$this->query->select('pos.persontype AS export_position_role');
		$this->query->from('#__sportsmanagement_project_position AS pp');
		$this->query->join('LEFT', '#__sportsmanagement_position AS pos ON pos.id = pp.position_id');
		$referenceId = XmlImportIdentifier::positiveId($this->_project_id);
		$this->query->where($this->jsmdb->quoteName('pp.project_id') . ' = :project_id')->bind(':project_id', $referenceId, ParameterType::INTEGER);
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList();

		if (!empty($result))
		{
			foreach ($result as &$row)
			{
				$id = XmlImportIdentifier::positiveId($row['id'] ?? null);
				if (!$id || isset($this->projectPositionRoles[$id]))
				{
					throw new \RuntimeException('Invalid or duplicate project position export ID.', 500);
				}
				$this->projectPositionRoles[$id] = XmlImportIdentifier::positiveId($row['export_position_role'] ?? null);
				unset($row['export_position_role']);
			}
			unset($row);
			$result[0]['object']    = 'ProjectPosition';
			$this->_projectposition =& $result;

			return $result;
		}

		return false;
	}

	/**
	 * Load master teams through the selected project's seasonal teams and validate that each exported project team has a corresponding master record.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getTeamData(): array|false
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
	 * Load unique clubs referenced by exported master teams; allow absent club associations but reject unresolved nonzero references.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getClubData(): array|false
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
	 * Load and retain the selected project's rounds for subsequent match reference validation.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getRoundData(): array|false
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
	 * Collect unique venue identifiers from clubs, project teams and matches; load the corresponding master venues and validate optional references.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getPlaygroundData(): array|false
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
	 * Collect seasonal team memberships with player role 1 and retain the exported player IDs for match relations.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getTeamPlayerData(): array|false
	{
		$this->_teamplayer = $this->loadSeasonalMembers(1, 'TeamPlayer');

		return $this->_teamplayer ?: false;
	}

	/**
	 * Collect seasonal team memberships with staff role 2 and retain the exported staff IDs for match relations.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getTeamStaffData(): array|false
	{
		$this->_teamstaff = $this->loadSeasonalMembers(2, 'TeamStaff');

		return $this->_teamstaff ?: false;
	}

	/**
	 * Export season/team members using the same assignment IDs as match relations.
	 * Scope membership to the selected project's teams and season, and expose
	 * the master person ID and project-team ID expected by the XML importer.
	 * Select portable fields shared by staging and seasonal membership tables.
	 * Prefer role-compatible positions from the current project, with a
	 * deterministic selection when several assignments exist. Fall back to
	 * the seasonal position only if no current assignment was selected.
	 * @param int $role Player (1) or staff (2) role.
	 * @param string $label Historical XML record type.
	 * @return array Export rows or an empty array when no members exist.
	 */
	private function loadSeasonalMembers(int $role, string $label): array
	{
		if (!in_array($role, [1, 2], true))
		{
			throw new \RuntimeException('Unsupported seasonal member role.', 500);
		}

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

		$this->query->select('sp.id, sp.person_id, sp.picture, sp.project_position_id, sp.active, sp.notes, sp.extended, sp.published, sp.ordering, sp.persontype');
		if ($role === 1)
		{
			$this->query->select('sp.jerseynumber, sp.market_value, sp.market_text, sp.played_time');
		}
		$this->query->select('pt.id AS projectteam_id');
		$this->query->from('#__sportsmanagement_season_team_person_id AS sp');
		$this->query->join('INNER', '#__sportsmanagement_season_team_id AS st ON st.team_id = sp.team_id AND st.season_id = sp.season_id');
		$this->query->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.team_id = st.id');
		$this->query->whereIn($this->jsmdb->quoteName('pt.id'), $ids, ParameterType::INTEGER);
		$this->query->where('pt.project_id = :memberProject')->bind(':memberProject', $projectId, ParameterType::INTEGER);
		$this->query->where('sp.season_id = :memberSeason')->bind(':memberSeason', $seasonId, ParameterType::INTEGER);
		// A historical role-zero membership can be classified only from an
		// unambiguous project assignment, or its master position if none exists.
		$projectAssignments = '#__sportsmanagement_person_project_position';
		// Prefer a current project assignment over the season-wide position.
		// The scalar subquery prevents multiple assignments from duplicating a
		// seasonal membership; explicit roles outrank historical role zero.
		$assignmentPosition = '(SELECT pp.id FROM ' . $projectAssignments . ' AS ppp'
			. ' INNER JOIN #__sportsmanagement_project_position AS pp ON pp.id = ppp.project_position_id AND pp.project_id = pt.project_id'
			. ' INNER JOIN #__sportsmanagement_position AS pos ON pos.id = pp.position_id'
			. ' WHERE ppp.person_id = sp.person_id AND ppp.project_id = pt.project_id'
			. ' AND ppp.persontype IN (0, ' . $role . ') AND pos.persontype = ' . $role
			. ' ORDER BY ppp.persontype DESC, ppp.published DESC, pp.id ASC LIMIT 1)';
		$this->query->select($assignmentPosition . ' AS export_project_position_id');
		$this->query->join('LEFT', '#__sportsmanagement_position AS memberPosition ON memberPosition.id = sp.position_id');
		// Reuse exactly the same role evidence for exported legacy rows and aliases.
		$roleEvidence = '(EXISTS (SELECT 1 FROM ' . $projectAssignments . ' AS pa WHERE pa.person_id = sp.person_id AND pa.project_id = pt.project_id AND pa.persontype = ' . $role . ')'
			. ' AND NOT EXISTS (SELECT 1 FROM ' . $projectAssignments . ' AS otherRole WHERE otherRole.person_id = sp.person_id AND otherRole.project_id = pt.project_id AND otherRole.persontype > 0 AND otherRole.persontype <> ' . $role . '))'
			. ' OR (NOT EXISTS (SELECT 1 FROM ' . $projectAssignments . ' AS assigned WHERE assigned.person_id = sp.person_id AND assigned.project_id = pt.project_id AND assigned.persontype > 0)'
			. ' AND memberPosition.persontype = ' . $role . ')';
		$this->query->where('(sp.persontype = :memberRole OR (sp.persontype = 0'
			. ' AND NOT EXISTS (SELECT 1 FROM #__sportsmanagement_season_team_person_id AS explicitMember'
			. ' WHERE explicitMember.person_id = sp.person_id AND explicitMember.team_id = sp.team_id'
			. ' AND explicitMember.season_id = sp.season_id AND explicitMember.persontype = ' . $role . ') AND ('
			. $roleEvidence . ')))')->bind(':memberRole', $role, ParameterType::INTEGER);

		// An alias is allowed only for a uniquely classified historical row of
		// the same person, master team and season. Never guess an unknown role.
		$legacyEvidence = str_replace(['sp.person_id', 'memberPosition.persontype'], ['legacyMember.person_id', 'legacyPosition.persontype'], $roleEvidence);
		$this->query->select('(CASE WHEN sp.persontype = ' . $role . ' THEN ('
			. 'SELECT CASE WHEN COUNT(*) = 1 THEN MIN(legacyMember.id) ELSE NULL END'
			. ' FROM #__sportsmanagement_season_team_person_id AS legacyMember'
			. ' LEFT JOIN #__sportsmanagement_position AS legacyPosition ON legacyPosition.id = legacyMember.position_id'
			. ' WHERE legacyMember.person_id = sp.person_id AND legacyMember.team_id = sp.team_id'
			. ' AND legacyMember.season_id = sp.season_id AND legacyMember.persontype = 0'
			. ' AND (' . $legacyEvidence . ')) ELSE NULL END) AS export_legacy_member_id');
		$this->jsmdb->setQuery($this->query);
		$rows = $this->jsmdb->loadAssocList() ?: [];

		$positionIds = array_fill_keys($this->_getIdFromData('id', $this->_projectposition), true);
		$memberships = [];
		$aliases = [];
		$exportedIds = [];
		$this->memberAliases[$role] = [];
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
			$key = $row['projectteam_id'] . ':' . $row['person_id'];
			if (isset($memberships[$key]))
			{
				throw new \RuntimeException('Ambiguous duplicate seasonal member export reference.', 500);
			}
			$memberships[$key] = true;
			$exportedIds[$row['id']] = true;
			$legacyId = XmlImportIdentifier::positiveId($row['export_legacy_member_id'] ?? null);
			if ($legacyId)
			{
				if (isset($aliases[$legacyId]) || $legacyId === $row['id'])
				{
					throw new \RuntimeException('Ambiguous historical membership alias during XML export.', 500);
				}
				$aliases[$legacyId] = $row['id'];
			}
			unset($row['export_legacy_member_id']);
			$row['persontype'] = $role;
			// Project positions are project-specific; never export a foreign project ID.
			$positionId = XmlImportIdentifier::positiveId($row['export_project_position_id'] ?? null);
			if (!$positionId)
			{
				$positionId = XmlImportIdentifier::positiveId($row['project_position_id'] ?? null);
			}
			$row['project_position_id'] = isset($positionIds[$positionId]) && ($this->projectPositionRoles[$positionId] ?? 0) === $role ? $positionId : 0;
			unset($row['export_project_position_id']);
		}
		unset($row);
		if (array_intersect_key($aliases, $exportedIds) || array_intersect_key($aliases, $this->memberAliases[$role === 1 ? 2 : 1]))
		{
			throw new \RuntimeException('Conflicting historical membership alias during XML export.', 500);
		}
		$this->memberAliases[$role] = $aliases;

		if ($rows)
		{
			$rows[0]['object'] = $label;
		}

		return $rows;
	}

	/**
	 * Load portable training schedules for the selected project and its teams.
	 * Verify that each schedule references the exported master team belonging
	 * to its project-team record. Preserve order and publication state but
	 * exclude local checkout and modification metadata.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getTeamTrainingData(): array|false
	{
		$this->_teamtrainingdata = [];
		$ids = $this->_getIdFromData('id', $this->_projectteam);
		if ($ids === [])
		{
			return false;
		}

		$projectId = XmlImportIdentifier::positiveId($this->_project_id);
		$this->query->select('id, project_id, team_id, project_team_id, dayofweek, time_start, time_end, place, notes, ordering, published');
		$this->query->from('#__sportsmanagement_team_trainingdata');
		$this->query->where($this->jsmdb->quoteName('project_id') . ' = :trainingProject');
		$this->query->bind(':trainingProject', $projectId, ParameterType::INTEGER);
		$this->query->whereIn($this->jsmdb->quoteName('project_team_id'), $ids, ParameterType::INTEGER);
		$this->query->order($this->jsmdb->quoteName('ordering') . ' ASC');
		$this->query->order($this->jsmdb->quoteName('id') . ' ASC');
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		if ($result === [])
		{
			return false;
		}

		$this->validateExportReference($result, 'project_id', $this->_project, false, 'TeamTraining');
		$this->validateExportReference($result, 'project_team_id', $this->_projectteam, false, 'TeamTraining');
		$teamIds = [];
		foreach ($this->_projectteam as $team)
		{
			$teamIds[XmlImportIdentifier::positiveId($team['id'] ?? null)] = XmlImportIdentifier::positiveId($team['team_id'] ?? null);
		}
		foreach ($result as $row)
		{
			$projectTeamId = XmlImportIdentifier::positiveId($row['project_team_id'] ?? null);
			$teamId = XmlImportIdentifier::positiveId($row['team_id'] ?? null);
			if (!$teamId || ($teamIds[$projectTeamId] ?? 0) !== $teamId)
			{
				throw new \RuntimeException('Invalid XML export training team: TeamTraining.team_id', 500);
			}
		}

		$result[0]['object'] = 'TeamTraining';
		$this->_teamtrainingdata = $result;

		return $result;
	}

	/**
	 * Load the master positions referenced by project positions and validate every required position reference.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getPositionData(): array|false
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
	 * Load parent position definitions referenced by exported positions and reject missing nonzero parent references.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getParentPositionData(): array|false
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
	 * Merge and deduplicate master person identifiers referenced by exported players, staff and referees; validate completeness before serialization.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getPersonData(): array|false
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
	 * Load events restricted to exported matches and validate optional player references and required project team references.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchEvent(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, projectteam_id, teamplayer_id, teamplayer_id2, event_time, event_type_id, event_sum, notice, notes, penalty_points, game_part, published');
			$this->query->from('#__sportsmanagement_match_event');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result = $this->remapExportMemberReferences($result, 1, ['teamplayer_id', 'teamplayer_id2'], []);
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, true, 'MatchEvent');
				$this->validateExportReference($result, 'teamplayer_id2', $this->_teamplayer, true, 'MatchEvent');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchEvent');
				$this->validateMatchTeams($result, $this->_teamplayer, ['teamplayer_id', 'teamplayer_id2'], 'MatchEvent', false);
				$result[0]['object'] = 'MatchEvent';
				$this->_matchevent   = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load event-type definitions referenced by match events or exported position
	 * associations, including definitions not yet used in a match. Reject missing
	 * required definitions in either collection.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getEventType(): array|false
	{
		$this->_eventtype = [];
		$eventtype_ids = array_merge(
			$this->_getIdFromData('event_type_id', $this->_matchevent),
			$this->_getIdFromData('eventtype_id', $this->positionEventTypes)
		);

		if (is_array($eventtype_ids) && count($eventtype_ids) > 0)
		{
			$ids = array_values(array_unique($eventtype_ids));
			$this->query->select('*');
			$this->query->from('#__sportsmanagement_eventtype');
			$this->query->whereIn($this->jsmdb->quoteName('id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList() ?: [];

			$this->validateExportReference($this->_matchevent, 'event_type_id', $result, false, 'MatchEvent');
			$this->validateExportReference($this->positionEventTypes, 'eventtype_id', $result, false, 'PositionEventType');

			if (!empty($result))
			{
				$result[0]['object'] = 'EventType';
				$this->_eventtype    = $result;

				return $result;
			}

			return false;
		}

		$this->validateExportReference($this->_matchevent, 'event_type_id', [], false, 'MatchEvent');
		$this->validateExportReference($this->positionEventTypes, 'eventtype_id', [], false, 'PositionEventType');

		return false;
	}

	/**
	 * Load all event associations of exported positions, regardless of match usage.
	 * Retain their event identifiers for definition export and exclude local audit
	 * fields. Validate that each association belongs to the exported positions.
	 * @return array|false Export records or false when no associations exist.
	 * @throws \RuntimeException If a required position reference is invalid.
	 */
	private function _getPositionEventType(): array|false
	{
		$this->positionEventTypes = [];
		$ids = $this->_getIdFromData('id', $this->_position);
		if ($ids === [])
		{
			return false;
		}

		$this->query->select('id, position_id, eventtype_id, ordering, published');
		$this->query->from('#__sportsmanagement_position_eventtype');
		$this->query->whereIn($this->jsmdb->quoteName('position_id'), $ids, ParameterType::INTEGER);
		$this->query->order($this->jsmdb->quoteName('ordering') . ' ASC');
		$this->query->order($this->jsmdb->quoteName('id') . ' ASC');
		$this->jsmdb->setQuery($this->query);
		$result = $this->jsmdb->loadAssocList() ?: [];
		if ($result === [])
		{
			return false;
		}

		$this->validateExportReference($result, 'position_id', $this->_position, false, 'PositionEventType');
		$result[0]['object'] = 'PositionEventType';
		$this->positionEventTypes = $result;

		return $result;
	}

	/**
	 * Load player statistics for exported matches and validate their player and project team references.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchStatistic(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, projectteam_id, teamplayer_id, statistic_id, ' . $this->jsmdb->quoteName('value') . ', published');
			$this->query->from('#__sportsmanagement_match_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result = $this->remapExportMemberReferences($result, 1, ['teamplayer_id'], ['match_id', 'projectteam_id', 'teamplayer_id', 'statistic_id']);
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, false, 'MatchStatistic');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchStatistic');
				$this->validateMatchTeams($result, $this->_teamplayer, ['teamplayer_id'], 'MatchStatistic', true);
				$result[0]['object']   = 'MatchStatistic';
				$this->_matchstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load staff statistics for exported matches and validate their staff and project team references.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchStaffStatistic(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, projectteam_id, team_staff_id, statistic_id, ' . $this->jsmdb->quoteName('value') . ', published');
			$this->query->from('#__sportsmanagement_match_staff_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result = $this->remapExportMemberReferences($result, 2, ['team_staff_id'], ['match_id', 'projectteam_id', 'team_staff_id', 'statistic_id']);
				$this->validateExportReference($result, 'team_staff_id', $this->_teamstaff, false, 'MatchStaffStatistic');
				$this->validateExportReference($result, 'projectteam_id', $this->_projectteam, false, 'MatchStaffStatistic');
				$this->validateMatchTeams($result, $this->_teamstaff, ['team_staff_id'], 'MatchStaffStatistic', true);
				$result[0]['object']        = 'MatchStaffStatistic';
				$this->_matchstaffstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load position/statistic associations for exported master positions and retain their statistic references for definition export.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getPositionStatistic(): array|false
	{
		$this->_positionstatistic = [];
		$position_ids = $this->_getIdFromData('id', $this->_position);

		if (is_array($position_ids) && count($position_ids) > 0)
		{
			$ids = array_values(array_unique($position_ids));
			$this->query->select('id, position_id, statistic_id, ordering, published');
			$this->query->from('#__sportsmanagement_position_statistic');
			$this->query->whereIn($this->jsmdb->quoteName('position_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'position_id', $this->_position, false, 'PositionStatistic');
				$result[0]['object']      = 'PositionStatistic';
				$this->_positionstatistic = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load unique statistic definitions referenced by match player, match staff and position statistics; reject missing definitions.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getStatistic(): array|false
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
	 * Rewrite verified historical member references in the export snapshot only.
	 * Reject collisions where different original members would become the same
	 * appearance or statistic. Leave unknown IDs to the reference validator.
	 * @param array $rows Exported relation records.
	 * @param int $role Explicit player or staff role.
	 * @param list<string> $fields Member reference fields.
	 * @param list<string> $identityFields Logical uniqueness fields, or empty for events.
	 * @return array Normalized relation snapshot.
	 */
	private function remapExportMemberReferences(array $rows, int $role, array $fields, array $identityFields = []): array
	{
		$aliases = $this->memberAliases[$role] ?? [];
		if (!$aliases)
		{
			return $rows;
		}

		$seen = [];
		foreach ($rows as &$row)
		{
			$original = XmlImportIdentifier::positiveId($row[$fields[0]] ?? null);
			foreach ($fields as $field)
			{
				$id = XmlImportIdentifier::positiveId($row[$field] ?? null);
				if (isset($aliases[$id]))
				{
					$row[$field] = $aliases[$id];
				}
			}
			if ($identityFields && $original)
			{
				$key = implode(':', array_map(
					static fn(string $field): int => XmlImportIdentifier::positiveId($row[$field] ?? null),
					$identityFields
				));
				if (isset($seen[$key]) && $seen[$key] !== $original)
				{
					throw new \RuntimeException('Conflicting historical match member references during XML export.', 500);
				}
				$seen[$key] = $original;
			}
		}
		unset($row);

		return $rows;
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
	 * Require a populated match position to match the explicit participant role.
	 * Referential existence is checked first by validateExportReference().
	 * @param array $rows Exported match relation records.
	 * @param int $role Expected player, staff or referee role.
	 * @param string $label Trusted XML record type for diagnostics.
	 * @return void
	 * @throws \RuntimeException If a populated position has the wrong role.
	 */
	private function validateExportPositionRole(array $rows, int $role, string $label): void
	{
		foreach ($rows as $row)
		{
			$id = XmlImportIdentifier::positiveId($row['project_position_id'] ?? null);
			if ($id && ($this->projectPositionRoles[$id] ?? 0) !== $role)
			{
				throw new \RuntimeException('Invalid XML export position role: ' . $label . '.project_position_id', 500);
			}
		}
	}

	/**
	 * Build the participant index once from the current exported match snapshot.
	 * Preserve the historical matchpart field precedence and strict positive ID
	 * conversion. The index is invalidated on a new export or match collection.
	 * @return array<int,array<int,bool>> Match IDs mapped to participating team sets.
	 */
	private function getMatchTeamIndex(): array
	{
		if ($this->matchTeamIndex !== null)
		{
			return $this->matchTeamIndex;
		}

		$matches = [];
		foreach ($this->_match as $match)
		{
			$teams = [];
			foreach ([1, 2] as $side)
			{
				$legacy = 'matchpart' . $side;
				$id = XmlImportIdentifier::positiveId(array_key_exists($legacy, $match) ? $match[$legacy] : ($match['projectteam' . $side . '_id'] ?? null));
				if ($id)
				{
					$teams[$id] = true;
				}
			}
			$matches[XmlImportIdentifier::positiveId($match['id'] ?? null)] = $teams;
		}

		return $this->matchTeamIndex = $matches;
	}

	/**
	 * Check that a relation belongs to a participating project team. For
	 * substitutions both memberships must belong to the same team. Statistics
	 * must agree with their explicit project team. Event players may belong to
	 * either participant (for example an own goal or an opposing player).
	 * @param array $rows Match relation rows.
	 * @param array $members Exported seasonal player or staff memberships.
	 * @param array $fields Member reference fields, including optional ones.
	 * @param string $label XML object type.
	 * @param bool $sameTeam Whether all populated team references must agree.
	 * @return void
	 * @throws \RuntimeException If a match or team association is inconsistent.
	 */
	private function validateMatchTeams(array $rows, array $members, array $fields, string $label, bool $sameTeam): void
	{
		if ($rows === [])
		{
			return;
		}

		$matches = $this->getMatchTeamIndex();
		$memberTeams = [];
		foreach ($members as $member)
		{
			$memberTeams[XmlImportIdentifier::positiveId($member['id'] ?? null)] = XmlImportIdentifier::positiveId($member['projectteam_id'] ?? null);
		}

		foreach ($rows as $row)
		{
			$matchId = XmlImportIdentifier::positiveId($row['match_id'] ?? null);
			if (!$matchId || !isset($matches[$matchId]))
			{
				throw new \RuntimeException('Unresolved XML export reference: ' . $label . '.match_id', 500);
			}
			$teams = $matches[$matchId];
			$relationTeam = XmlImportIdentifier::positiveId($row['projectteam_id'] ?? null);
			if ($relationTeam && !isset($teams[$relationTeam]))
			{
				throw new \RuntimeException('Invalid XML export match team: ' . $label . '.projectteam_id', 500);
			}
			foreach ($fields as $field)
			{
				$id = XmlImportIdentifier::positiveId($row[$field] ?? null);
				if (!$id)
				{
					continue; // Optional IDs have already been validated.
				}
				$team = $memberTeams[$id] ?? 0;
				if (!$team || !isset($teams[$team]) || ($sameTeam && $relationTeam && $team !== $relationTeam))
				{
					throw new \RuntimeException('Invalid XML export match team: ' . $label . '.' . $field, 500);
				}
				if ($sameTeam)
				{
					$relationTeam = $team;
				}
			}
		}
	}

	/**
	 * Load player appearances for exported matches and validate required player and optional substitution references against exported seasonal players, as well as optional project positions.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchPlayerData(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, teamplayer_id, project_position_id, came_in, in_for, ' . $this->jsmdb->quoteName('out') . ', in_out_time, ordering, trikot_number, game_part, published, captain');
			$this->query->from('#__sportsmanagement_match_player');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result = $this->remapExportMemberReferences($result, 1, ['teamplayer_id', 'in_for'], ['match_id', 'teamplayer_id']);
				$this->validateExportReference($result, 'teamplayer_id', $this->_teamplayer, false, 'MatchPlayer');
				$this->validateExportReference($result, 'in_for', $this->_teamplayer, true, 'MatchPlayer');
				$this->validateExportReference($result, 'project_position_id', $this->_projectposition, true, 'MatchPlayer');
				$this->validateExportPositionRole($result, 1, 'MatchPlayer');
				$this->validateMatchTeams($result, $this->_teamplayer, ['teamplayer_id', 'in_for'], 'MatchPlayer', true);
				$result[0]['object'] = 'MatchPlayer';
				$this->_matchplayer  = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load staff appearances for exported matches and validate the referenced exported seasonal staff identifiers and optional project positions.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchStaffData(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, team_staff_id, project_position_id, ordering, published');
			$this->query->from('#__sportsmanagement_match_staff');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$result = $this->remapExportMemberReferences($result, 2, ['team_staff_id'], ['match_id', 'team_staff_id']);
				$this->validateExportReference($result, 'team_staff_id', $this->_teamstaff, false, 'MatchStaff');
				$this->validateExportReference($result, 'project_position_id', $this->_projectposition, true, 'MatchStaff');
				$this->validateExportPositionRole($result, 2, 'MatchStaff');
				$this->validateMatchTeams($result, $this->_teamstaff, ['team_staff_id'], 'MatchStaff', true);
				$result[0]['object'] = 'MatchStaff';
				$this->_matchstaff   = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

	/**
	 * Load referee appearances for exported matches and validate their project referee identifiers and optional project positions.
	 * Select portable match data only, excluding local checkout and audit fields.
	 * @return array|false Export records with their historical XML object label, or false if no records exist.
	 * @throws \RuntimeException If the database read or reference validation fails.
	 */
	private function _getMatchRefereeData(): array|false
	{
		$match_ids = $this->_getIdFromData('id', $this->_match);

		if (is_array($match_ids) && count($match_ids) > 0)
		{
			$ids = array_values(array_unique($match_ids));
			$this->query->select('id, match_id, project_referee_id, project_position_id, ordering, published');
			$this->query->from('#__sportsmanagement_match_referee');
			$this->query->whereIn($this->jsmdb->quoteName('match_id'), $ids, ParameterType::INTEGER);

			$this->jsmdb->setQuery($this->query);
			$result = $this->jsmdb->loadAssocList();

			if (!empty($result))
			{
				$this->validateExportReference($result, 'match_id', $this->_match, false, 'MatchReferee');
				$this->validateExportReference($result, 'project_referee_id', $this->_projectreferee, false, 'MatchReferee');
				$this->validateExportReference($result, 'project_position_id', $this->_projectposition, true, 'MatchReferee');
				$this->validateExportPositionRole($result, 3, 'MatchReferee');
				$result[0]['object'] = 'MatchReferee';
				$this->_matchreferee = $result;

				return $result;
			}

			return false;
		}

		return false;
	}

}
