<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       JSMRankingTeamClass.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@arcor.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking;

\defined('_JEXEC') or die;

/**
 * Ranking team class
 * Support class for ranking helper
 */

/**
 * JSMRankingTeam
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class JSMRankingTeamClass extends \stdClass
{
	var $_use_finally = 0;
	var $_finaltablerank = 0;
	var $_points_finally = 0;
	var $_neg_points_finally = 0;
	var $_matches_finally = 0;
	var $_won_finally = 0;
	var $_draws_finally = 0;
	var $_lost_finally = 0;
	var $_homegoals_finally = 0;
	var $_guestgoals_finally = 0;
	var $_diffgoals_finally = 0;
	var $_is_in_score = 0;
	var $_ptid = 0;
	var $_teamid = 0;
	var $_divisionid = 0;
	var $_startpoints = 0;
	var $_name = null;

    var $teamname = null;
    var $season_teamname = null;
    var $clubname = null;

	var $cnt_matches = 0;
	var $cnt_won = 0;
	var $cnt_draw = 0;
	var $cnt_lost = 0;
	var $cnt_won_home = 0;
	var $cnt_draw_home = 0;
	var $cnt_lost_home = 0;
	var $cnt_won_away = 0;
	var $cnt_draw_away = 0;
	var $cnt_lost_away = 0;
	var $cnt_wot = 0;
	var $cnt_wso = 0;
	var $cnt_lot = 0;
	var $cnt_lso = 0;
	var $cnt_wot_home = 0;
	var $cnt_wso_home = 0;
	var $cnt_lot_home = 0;
	var $cnt_lso_home = 0;
	var $cnt_wot_away = 0;
	var $cnt_wso_away = 0;
	var $cnt_lot_away = 0;
	var $cnt_lso_away = 0;
	var $sum_points = 0;
	var $neg_points = 0;
	var $bonus_points = 0;
	var $sum_team1_result = 0;
	var $sum_team2_result = 0;
	var $sum_away_for = 0;
	var $sum_team1_legs = 0;
	var $sum_team2_legs = 0;
	var $sum_team1_matchpoint = 0;
	var $sum_team2_matchpoint = 0;
	var $sum_team1_sets = 0;
	var $sum_team2_sets = 0;
	var $sum_team1_games = 0;
	var $sum_team2_games = 0;
	var $diff_team_results = 0;
	var $diff_team_legs = 0;
	var $round = 0;
	var $rank = 0;
    var $shooterrings = 0;
    var $shooterringsperround = array();
	var $sum_team1_balls = 0;
	var $sum_team2_balls = 0;
	var $diff_team_balls = 0;

    var $scorefor = 0;
    var $scoreagainst = 0;
    var $goalsfor = 0;
    var $goalsagainst = 0;


	/**
	 * JSMRankingTeamClass::JSMRankingTeam()
	 *
	 * @param   mixed  $ptid
	 *
	 * @return void
	 */
	function JSMRankingTeam($ptid)
	{
		$this->setPtid($ptid);
	}

	/**
	 * JSMRankingTeamClass::setis_in_score()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setis_in_score($val)
	{
		$this->_is_in_score = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setuse_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setuse_finally($val)
	{
		$this->_use_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setuse_finaltablerank()
	 *
	 * @param mixed $val
	 * @return void
	 */
	function setuse_finaltablerank($val)
	{
		$this->_finaltablerank = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setpoints_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setpoints_finally($val)
	{
		$this->_points_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setneg_points_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setneg_points_finally($val)
	{
		$this->_neg_points_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setmatches_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setmatches_finally($val)
	{
		$this->_matches_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setwon_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setwon_finally($val)
	{
		$this->_won_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setdraws_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setdraws_finally($val)
	{
		$this->_draws_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setlost_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setlost_finally($val)
	{
		$this->_lost_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::sethomegoals_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function sethomegoals_finally($val)
	{
		$this->_homegoals_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setguestgoals_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setguestgoals_finally($val)
	{
		$this->_guestgoals_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setdiffgoals_finally()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setdiffgoals_finally($val)
	{
		$this->_diffgoals_finally = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::getPtid()
	 *
	 * @return
	 */
	function getPtid()
	{
		return $this->_ptid;
	}

	/**
	 * JSMRankingTeamClass::setPtid()
	 *
	 * @param   mixed  $ptid
	 *
	 * @return void
	 */
	function setPtid($ptid)
	{
		$this->_ptid = (int) $ptid;
	}

	/**
	 * JSMRankingTeamClass::getTeamid()
	 *
	 * @return
	 */
	function getTeamid()
	{
		return $this->_teamid;
	}

	/**
	 * JSMRankingTeamClass::setTeamid()
	 *
	 * @param   mixed  $id
	 *
	 * @return void
	 */
	function setTeamid($id)
	{
		$this->_teamid = (int) $id;
	}

	/**
	 * JSMRankingTeamClass::getDivisionid()
	 *
	 * @return
	 */
	function getDivisionid()
	{
		return $this->_divisionid;
	}

	/**
	 * JSMRankingTeamClass::setDivisionid()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setDivisionid($val)
	{
		$this->_divisionid = (int) $val;
	}

	/**
	 * JSMRankingTeamClass::setStartpoints()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setStartpoints($val)
	{
		$this->_startpoints = $val;
	}

	/**
	 * JSMRankingTeamClass::setNegpoints()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setNegpoints($val)
	{
		$this->neg_points = $val;
	}

	/**
	 * JSMRankingTeamClass::winPct()
	 *
	 * @return
	 */
	function winPct()
	{
		if ($this->cnt_won + $this->cnt_lost + $this->cnt_draw == 0)
		{
			return 0;
		}
		else
		{
			return ($this->cnt_won / ($this->cnt_won + $this->cnt_lost + $this->cnt_draw)) * 100;
		}
	}

	/**
	 * JSMRankingTeamClass::scorePct()
	 *
	 * @return
	 */
	function scorePct()
	{
		$result = $this->scoreAvg() * 100;

		return $result;
	}

	/**
	 * JSMRankingTeamClass::scoreAvg()
	 *
	 * @return
	 */
	function scoreAvg()
	{
		if ($this->sum_team2_result == 0)
		{
			return $this->sum_team1_result / 1;
		}
		else
		{
			return $this->sum_team1_result / $this->sum_team2_result;
		}
	}

	/**
	 * JSMRankingTeamClass::legsRatio()
	 *
	 * @return
	 */
	function legsRatio()
	{
		if ($this->sum_team2_legs == 0)
		{
			return $this->sum_team1_legs / 1;
		}
		else
		{
			return $this->sum_team1_legs / $this->sum_team2_legs;
		}
	}

	/**
	 * JSMRankingTeamClass::pointsRatio()
	 *
	 * @return
	 */
	function pointsRatio()
	{
		if ($this->neg_points == 0)
		{
			// We do not include start points
			return $this->getPoints(false) / 1;
		}
		else
		{
			// We do not include start points
			return $this->getPoints(false) / $this->neg_points;
		}
	}

	/**
	 * JSMRankingTeamClass::getPoints()
	 *
	 * @param   bool  $include_start
	 *
	 * @return
	 */
	function getPoints($include_start = true)
	{
		if ($include_start)
		{
			return $this->sum_points + $this->_startpoints;
		}
		else
		{
			return $this->sum_points;
		}
	}

	/**
	 * JSMRankingTeamClass::pointsQuot()
	 *
	 * @return
	 */
	function pointsQuot()
	{
		if ($this->cnt_matches == 0)
		{
			// We do not include start points
			return $this->getPoints(false) / 1;
		}
		else
		{
			// We do not include start points
			return $this->getPoints(false) / $this->cnt_matches;
		}
	}


	/**
	 * JSMRankingTeam::getName()
	 *
	 * @return
	 */
	function getName()
	{
		return $this->_name;
	}

	/**
	 * JSMRankingTeamClass::setName()
	 *
	 * @param   mixed  $val
	 *
	 * @return void
	 */
	function setName($val)
	{
		$this->_name = $val;
	}

	/**
	 * GFA:Goal For Average per match = Goal for / played matches
	 *
	 * @return float
	 */
	function getGFA()
	{
		if ($this->cnt_matches == 0)
		{
			return $this->sum_team1_result / 1;
		}
		else
		{
			return $this->sum_team1_result / $this->cnt_matches;
		}
	}

	/**
	 * JSMRankingTeamClass::getGAA()
	 * GAA:Goal Against Average per match = Goal against / played matches
	 *
	 * @return float
	 */
	function getGAA()
	{
		if ($this->cnt_matches == 0)
		{
			return $this->sum_team2_result / 1;
		}
		else
		{
			return $this->sum_team2_result / $this->cnt_matches;
		}
	}

	/**
	 * JSMRankingTeamClass::getPPG()
	 * PpG:Points per Game = points / played matches
	 *
	 * @return float
	 */
	function getPPG()
	{
		if ($this->cnt_matches == 0)
		{
			return $this->getPoints(false) / 1;
		}
		else
		{
			return $this->getPoints(false) / $this->cnt_matches;
		}
	}

	/**
	 * JSMRankingTeamClass::getPPP()
	 * %PP:Team points in relation into max points = (points / (played matches*win points))*100
	 *
	 * @return float
	 */
	function getPPP()
	{
		if (($this->cnt_matches * $this->winpoints) == 0)
		{
			return $this->getPoints(false) / 1;
		}
		else
		{
			return ($this->getPoints(false) / ($this->cnt_matches * $this->winpoints)) * 100;
		}
	}
}
