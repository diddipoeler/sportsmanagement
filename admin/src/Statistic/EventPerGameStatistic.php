<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage statistics
 * @file       eventpergame.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Statistic;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * Native eventpergame statistic calculation for Joomla site and administrator views.
 */
class EventPerGameStatistic extends Statistic
{
	/**
	 * also the name of the associated xml file
	 */
	var $_name = 'eventpergame';

	var $_calculated = 1;

	var $_showinsinglematchreports = 0;

	var $_ids = 'event_ids';


	/**
	 * EventPerGameStatistic::__construct()
	 *
	 * @return void
	 */
	function __construct()
	{
		parent::__construct();
	}

	/**
	 * EventPerGameStatistic::getPlayerStatsByProject()
	 *
	 * @param   mixed    $person_id
	 * @param   integer  $projectteam_id
	 * @param   integer  $project_id
	 * @param   integer  $sports_type_id
	 *
	 * @return
	 */
	function getPlayerStatsByProject($person_id, $projectteam_id = 0, $project_id = 0, $sports_type_id = 0)
	{
		$sids = Statistic::getSids($this->_ids);
		$num  = Statistic::getPlayerStatsByProjectForEvents($person_id, $projectteam_id, $project_id, $sports_type_id, $sids);
		$den  = Statistic::getGamesPlayedByPlayer($person_id, $projectteam_id, $project_id, $sports_type_id);

		return self::formatValue($num, $den, Statistic::getPrecision());
	}

	/**
	 * EventPerGameStatistic::formatValue()
	 *
	 * @param   mixed  $num
	 * @param   mixed  $den
	 * @param   mixed  $precision
	 *
	 * @return
	 */
	function formatValue($num, $den, $precision)
	{
		$value = (!empty($num) && !empty($den)) ? $num / $den : 0;

		return number_format($value, $precision);
	}

	/**
	 * EventPerGameStatistic::getRosterStats()
	 *
	 * @param   mixed  $team_id
	 * @param   mixed  $project_id
	 * @param   mixed  $position_id
	 *
	 * @return
	 */
	function getRosterStats($team_id, $project_id, $position_id)
	{
		$sids      = Statistic::getSids($this->_ids);
		$num       = $this->getRosterStatsForEvents($team_id, $project_id, $position_id, $sids);
		$den       = $this->getGamesPlayedByProjectTeam($team_id, $project_id, $position_id);
		$precision = Statistic::getPrecision();

		$res = array();

		foreach (array_unique(array_merge(array_keys($num), array_keys($den))) as $person_id)
		{
			$n                          = isset($num[$person_id]) ? $num[$person_id]->value : 0;
			$d                          = isset($den[$person_id]) ? $den[$person_id]->value : 0;
			$res[$person_id]            = new \stdClass;
			$res[$person_id]->person_id = $person_id;
			$res[$person_id]->value     = self::formatValue($n, $d, $precision);
		}

		return $res;
	}

	/**
	 * EventPerGameStatistic::getPlayersRanking()
	 *
	 * @param   integer  $project_id
	 * @param   integer  $division_id
	 * @param   integer  $team_id
	 * @param   integer  $limit
	 * @param   integer  $limitstart
	 * @param   mixed    $order
	 *
	 * @return
	 */
	function getPlayersRanking($project_id = 0, $division_id = 0, $team_id = 0, $limit = 20, $limitstart = 0, $order = null)
	{
		$sids = Statistic::getQuotedSids($this->_ids);
		$db   = $this->database();

		$query_core = $db->createQuery();

		$query_select_count = 'SUM(ms.event_sum) AS num, tp.id AS tpid, tp.person_id';
		$query_num          = Statistic::getPlayersRankingStatisticQuery($project_id, $division_id, $team_id, $sids, $query_select_count, 'event');
		$query_den          = Statistic::getGamesPlayedQuery($project_id, $division_id, $team_id);

		$query_select_count   = ' COUNT(DISTINCT tp.id) as count';
		$query_select_details = ' (n.num / d.played) AS total, n.person_id, 1 as rank,'
			. ' tp.id AS teamplayer_id, tp.person_id, tp.picture AS teamplayerpic,'
			. ' p.firstname, p.nickname, p.lastname, p.picture, p.country,'
			. ' st.team_id, pt.picture AS projectteam_picture,'
			. ' t.picture AS team_picture, t.name AS team_name, t.short_name AS team_short_name';

		$query_core->select($query_select_count);
		$query_core->from('#__sportsmanagement_season_team_person_id AS tp');
		$query_core->join('INNER', '(' . $query_num . ') AS n ON n.tpid = tp.id');
		$query_core->join('INNER', '(' . $query_den . ') AS d ON d.tpid = tp.id');
		$query_core->join('INNER', '#__sportsmanagement_person AS p ON p.id = tp.person_id ');
		$query_core->join('INNER', '#__sportsmanagement_season_team_id AS st ON st.team_id = tp.team_id ');
		$query_core->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.team_id = st.id');
		$query_core->join('INNER', '#__sportsmanagement_team AS t ON st.team_id = t.id');
		$query_core->where('pt.project_id = ' . $project_id);
		$query_core->where('p.published = 1');

		if ($division_id != 0)
		{
			$query_core->where('pt.division_id = ' . $division_id);
		}

		if ($team_id != 0)
		{
			$query_core->where('st.team_id = ' . $team_id);
		}

		$res = new \stdClass;

		// $db->setQuery($query_select_count.$query_core);
		$db->setQuery($query_core);
		$res->pagination_total = $db->loadResult();

		$query_core->clear('select');
		$query_core->select($query_select_details);
		$query_core->order('total ' . (!empty($order) ? $order : $this->getParam('ranking_order', 'DESC')) . ' ');

		$db->setQuery($query_core, $limitstart, $limit);
		$res->ranking = $db->loadObjectList();

		if ($res->ranking)
		{
			$precision = $this->getPrecision();

			// Get ranks
			$previousval = 0;
			$currentrank = 1 + $limitstart;

			foreach ($res->ranking as $k => $row)
			{
				if ($row->total == $previousval)
				{
					$res->ranking[$k]->rank = $currentrank;
				}
				else
				{
					$res->ranking[$k]->rank = $k + 1 + $limitstart;
				}

				$previousval = $row->total;
				$currentrank = $res->ranking[$k]->rank;

				$res->ranking[$k]->total = self::formatValue($res->ranking[$k]->total, 1, $precision);
			}
		}

		return $res;
	}

	/**
	 * EventPerGameStatistic::getTeamsRanking()
	 *
	 * @param   integer  $project_id
	 * @param   integer  $limit
	 * @param   integer  $limitstart
	 * @param   mixed    $order
	 *
	 * @return
	 */
	function getTeamsRanking($project_id = 0, $limit = 20, $limitstart = 0, $order = null, $select = '', $statistic_id = 0)
	{
		$sids      = Statistic::getQuotedSids($this->_ids);
		$db        = $this->database();
		$query     = $db->createQuery();
		$query_num = $db->createQuery();
		$query_den = $db->createQuery();

		$query_num->select('SUM(es.event_sum) AS num, pt.id');
		$query_num->from('#__sportsmanagement_season_team_person_id AS tp');
		$query_num->join('INNER', '#__sportsmanagement_season_team_id AS st ON st.team_id = tp.team_id ');
		$query_num->join('INNER', '#__sportsmanagement_project_team AS pt ON pt.team_id = st.id ');
		$query_num->join('INNER', '#__sportsmanagement_match_event AS es ON es.teamplayer_id = tp.id AND es.event_type_id IN (' . implode(',', $sids) . ')');
		$query_num->join('INNER', '#__sportsmanagement_match AS m ON m.id = es.match_id AND m.published = 1 ');
		$query_num->where('pt.project_id = ' . $project_id);
		$query_num->where('tp.published = 1');
		$query_num->group('pt.id');

		$query_den->select('COUNT(m.id) AS value, pt.id');
		$query_den->from('#__sportsmanagement_project_team AS pt ');
		$query_den->join('INNER', '#__sportsmanagement_match AS m ON m.projectteam1_id = pt.id OR m.projectteam2_id = pt.id AND m.team1_result IS NOT NULL AND m.published = 1 ');
		$query_den->where('pt.project_id = ' . $project_id);
		$query_den->group('pt.id');

		$query->select('(n.num / d.value) AS total, pt.team_id');
		$query->from('#__sportsmanagement_project_team AS pt ');
		$query->join('INNER', '#__sportsmanagement_season_team_id as st ON st.id = pt.team_id ');
		$query->join('INNER', '#__sportsmanagement_team AS t ON st.team_id = t.id ');

		$query->join('INNER', '(' . $query_num . ') AS n ON n.id = pt.id ');
		$query->join('INNER', '(' . $query_den . ') AS d ON d.id = pt.id ');

		$query->where('pt.project_id = ' . $project_id);
		$query->order('total DESC');

		$db->setQuery($query, $limitstart, $limit);

		$res = $db->loadObjectList();

		if (!empty($res))
		{
			$precision = $this->getPrecision();

			// Get ranks
			$previousval = 0;
			$currentrank = 1 + $limitstart;

			foreach ($res as $k => $row)
			{
				if ($row->total == $previousval)
				{
					$res[$k]->rank = $currentrank;
				}
				else
				{
					$res[$k]->rank = $k + 1 + $limitstart;
				}

				$previousval = $row->total;
				$currentrank = $res[$k]->rank;

				$res[$k]->total = $this->formatValue($res[$k]->total, 1, $precision);
			}
		}

		return $res;
	}

	/**
	 * EventPerGameStatistic::getStaffStats()
	 *
	 * @param   mixed  $person_id
	 * @param   mixed  $team_id
	 * @param   mixed  $project_id
	 *
	 * @return
	 */
	function getStaffStats($person_id, $team_id, $project_id)
	{
		$sids = Statistic::getQuotedSids($this->_ids);
		$db   = $this->database();

		$select = 'SUM(ms.value) AS value, tp.person_id';
		$query  = Statistic::getStaffStatsQuery($person_id, $team_id, $project_id, $sids, $select, false);
		$db->setQuery($query);

		$num = $db->loadResult();

		$select = 'SUM(ms.value) AS value, tp.person_id';
		$query  = Statistic::getStaffStatsQuery($person_id, $team_id, $project_id, '', $select, false);

		$db->setQuery($query);

		$den = $db->loadResult();

		return $this->formatValue($num, $den, $this->getPrecision());
	}

	/**
	 * EventPerGameStatistic::getHistoryStaffStats()
	 *
	 * @param   mixed  $person_id
	 *
	 * @return
	 */
	function getHistoryStaffStats($person_id)
	{
		$sids = $this->getQuotedSids();

		$db = $this->database();

		$select = 'SUM(ms.value) AS value, tp.person_id';
		$query  = Statistic::getStaffStatsQuery($person_id, 0, 0, $sids, $select, true);

		$db->setQuery($query);
		$num = $db->loadResult();

		$select = 'SUM(ms.value) AS value, tp.person_id';
		$query  = Statistic::getStaffStatsQuery($person_id, 0, 0, '', $select, true);
		$db->setQuery($query);
		$den = $db->loadResult();

		return $this->formatValue($num, $den, $this->getPrecision());
	}
}
