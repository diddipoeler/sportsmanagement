<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       ranking.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@arcor.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementDatabaseResolver;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/**
 * JSMRanking
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class JSMRanking extends \stdClass
{
    /**
     * Resolve the Joomla or configured external SportsManagement database.
     */
    private static function database(int $selector = 0): DatabaseInterface
    {
        if (!class_exists(SportsManagementDatabaseResolver::class)) {
            $resolverFile = JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php';

            if (is_file($resolverFile)) {
                require_once $resolverFile;
            }
        }

        if (!class_exists(SportsManagementDatabaseResolver::class)) {
            throw new \RuntimeException('SportsManagement database resolver could not be loaded.', 500);
        }

        return SportsManagementDatabaseResolver::resolve(self::joomlaDatabase(), $selector);
    }

    /**
     * Obtain Joomla's database service for legacy ranking calculations.
     * Resolves DatabaseInterface from the public dependency-injection container and rejects an invalid service instead of allowing a later type or query failure.
     *
     * @return DatabaseInterface Verified Joomla database driver.
     */
    private static function joomlaDatabase(): DatabaseInterface
    {
        $database = Factory::getContainer()->get(DatabaseInterface::class);

        if (!$database instanceof DatabaseInterface) {
            throw new \RuntimeException('SportsManagement Ranking database service is unavailable.', 500);
        }

        return $database;
    }

    /**
     * Resolve the Joomla site application for legacy ranking helper callers.
     */
    private static function siteApplication(): SiteApplication
    {
        if (!class_exists(SportsManagementSiteApplicationResolver::class)) {
            $resolverFile = JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php';

            if (is_file($resolverFile)) {
                require_once $resolverFile;
            }
        }

        if (!class_exists(SportsManagementSiteApplicationResolver::class)) {
            throw new \RuntimeException('SportsManagement site application resolver could not be loaded.', 500);
        }

        return SportsManagementSiteApplicationResolver::resolve();
    }

	static $rankingalltimenotes = array();
	static $rankingalltimewarnings = array();
	static $rankingalltimetips = array();
	var $_projectid = 0;
	static $_use_finaltablerank = 0;
	var $_project = null;
	var $_data = null;
	var $_params = null;
	var $_criteria = null;
    var $_rankingsortorder = array();
    
    var $_sortrankingcriteria = array();
    
	var $_mode = 0;
    var $_order = 'DESC';
	var $_from = null;
	var $_to = null;
	var $_division = null;
	var $_h2h = null;
	var $_h2h_group = 0;
	var $_divisions = null;
	var $_roundcodes = null;
	
	/**
	 * JSMRanking::getInstance()
	 * 
	 * @param mixed $project
	 * @param integer $cfg_which_database
	 * @return
	 */
	public static function getInstance($project = null, $cfg_which_database = 0)
	{
		if ($project)
		{
			$extensions = sportsmanagementHelper::getExtensions($project->id);
			foreach ($extensions as $type)
			{
				$classname = 'JSMRanking' . ucfirst($type);
				if (!class_exists($classname))
				{
					$file = JPATH_COMPONENT_SITE . DIRECTORY_SEPARATOR . 'extensions' . DIRECTORY_SEPARATOR . $type . DIRECTORY_SEPARATOR . 'ranking.php';
					if (file_exists($file))
					{
						include_once $file;
						$obj = new $classname;
						$obj->setProjectId($project->id, $cfg_which_database);
						return $obj;
					}
				}
				else
				{
					$obj = new $classname;
					$obj->setProjectId($project->id, $cfg_which_database);
					return $obj;
				}
			}

			$obj = new JSMRanking;
			$obj->setProjectId($project->id, $cfg_which_database);
			return $obj;
		}

		$obj = new JSMRanking;
		return $obj;
	}

	
	/**
	 * JSMRanking::setProjectId()
	 * 
	 * @param mixed $id
	 * @param integer $cfg_which_database
	 * @return void
	 */
	function setProjectId($id, $cfg_which_database = 0)
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');
		$this->_projectid = (int) $id;
		sportsmanagementModelProject::setProjectID($id, $cfg_which_database);
		$this->_params = sportsmanagementModelProject::getTemplateConfig('ranking', $cfg_which_database, __METHOD__);
		$this->_data = null;
	}

	
	/**
	 * JSMRanking::getRanking()
	 * 
	 * @param mixed $from
	 * @param mixed $to
	 * @param mixed $division
	 * @param integer $cfg_which_database
	 * @param string $sports_type_name
	 * @return
	 */
	function getRanking($from = null, $to = null, $division = null, $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');

		$this->_from = $from;
		$this->_to   = $to;
		$this->_mode = 0;

		if ($division == '')
		{
			$division = 0;
		}

		self::setDivisionId($division, $cfg_which_database);

		$teams = self::_collect(null, $cfg_which_database,$sports_type_name);
		$rankings = self::_buildRanking($teams, $cfg_which_database, $sports_type_name);

		return $rankings;
	}

	/**
	 * sets division id
	 * if not null, the return ranking will be for this division
	 * @param $id
	 */
	function setDivisionId($id, $cfg_which_database = 0)
	{
		$this->_division  = $id;
		$this->_divisions = null;
	}

	/**
	 * return teams data according to match result in ranking object table
	 * @param   array int project team ids: only collect for games between specified teams (usefull for head to head)
	 */
	function _collect($ptids = null, $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');

		$mode     = $this->_mode;
		$from     = $this->_from;
		$to       = $this->_to;
		$division = $this->_division;

		$project = sportsmanagementModelProject::getProject($cfg_which_database, __METHOD__);
		$data    = self::_initData($cfg_which_database,$sports_type_name);

/* echo __METHOD__.' '.__LINE__ .' data <pre>'.print_r($data,true).'</pre>'; */


	
		  switch ($sports_type_name)
		{
		case 'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION':
        foreach ((array) $data->_matches as $match)
		{
        $homeId = $match->projectteam1_id;
			$awayId = $match->projectteam2_id;
            if ( array_key_exists($homeId, $data->_teams) )
            {
            $home = $data->_teams[$homeId];
            $home->sum_team1_result  += $match->home_score;
			$home->sum_team2_result  += $match->away_score;
            $home->shooterrings  += $match->home_score;
            $home->shooterringsperround[$match->roundcode] = $match->home_score;
            }
            if ( array_key_exists($awayId, $data->_teams) )
            {
			$away = $data->_teams[$awayId];
            $away->sum_team1_result  += $match->away_score;
			$away->sum_team2_result  += $match->home_score;
            $away->shooterrings  += $match->away_score;
            
            
            }
            
            }
        break;
        default:
    	foreach ((array) $data->_matches as $match)
		{      
			if (!isset($data->_teams[$match->projectteam1_id]) || $data->_teams[$match->projectteam1_id]->_is_in_score === 0
				|| !isset($data->_teams[$match->projectteam2_id]) || $data->_teams[$match->projectteam2_id]->_is_in_score === 0
			)
			{
				continue;
			}

			if (!$this->_countGame($match, $from, $to, $ptids, $cfg_which_database))
			{
				continue;
			}

			if ($match->projectteam1_id == 0 || $match->projectteam2_id == 0)
			{
				continue;
			}

			$homeId = $match->projectteam1_id;
			$awayId = $match->projectteam2_id;

			if ($mode == 0 || $mode == 1)
			{
				$home = &$data->_teams[$homeId];
			}
			else
			{
				$home = new JSMRankingTeamClass(0);
/**
In that case, $data wont be affected
 $home::$sum_points = 0;
*/
			}

			if ($mode == 0 || $mode == 2)
			{
				$away = &$data->_teams[$awayId];
			}
			else
			{
				$away = new JSMRankingTeamClass(0);
/**
 In that case, $data wont be affected
 $away::$sum_points = 0;
                */
			}

			$shownegpoints = 1;

			$decision = $match->decision;

			$mp1 = 0;
			$mp2 = 0;
			$se1 = 0;
			$se2 = 0;
			$ga1 = 0;
			$ga2 = 0;

			if ($decision == 0)
			{
				$home_score = $match->home_score;
				$away_score = $match->away_score;
				$leg1       = $match->l1;
				$leg2       = $match->l2;

				$mp1 = $match->mp1;
				$mp2 = $match->mp2;
				$se1 = $match->se1;
				$se2 = $match->se2;
				$ga1 = $match->ga1;
				$ga2 = $match->ga2;
			}
			else
			{
				$home_score = $match->home_score_decision;
				$away_score = $match->away_score_decision;
				$leg1       = 0;
				$leg2       = 0;
			}

			if ($sports_type_name == 'COM_SPORTSMANAGEMENT_ST_FAUSTBALL')
			{
				$balls1 = array_sum(explode(';',$match->ls1));
				$balls2 = array_sum(explode(';',$match->ls2));
			}
			
			$home->cnt_matches++;
			$away->cnt_matches++;

			$resultType = ($project->allow_add_time) ? $match->match_result_type : 0;

			/* $resultType=2; */

			$arr[0] = 0;
			$arr[1] = 0;
			$arr[2] = 0;

			switch ($resultType)
			{
				case 1:
					$arr = explode(",", $project->points_after_add_time);
					break;
				case 2:
					$arr = explode(",", $project->points_after_penalty);
					break;
				default:
					$arr = explode(",", $project->points_after_regular_time);
					break;
			}

			$win_points  = (isset($arr[0])) ? $arr[0] : 3;
			$draw_points = (isset($arr[1])) ? $arr[1] : 1;
			$loss_points = (isset($arr[2])) ? $arr[2] : 0;

/* self::siteApplication()->enqueueMessage(JText::_(__METHOD__.' '.__LINE__.' arr<pre>'.print_r($arr,true).'</pre>'),''); */

			$home_ot = $match->home_score_ot;
			$away_ot = $match->away_score_ot;
			$home_so = $match->home_score_so;
			$away_so = $match->away_score_so;

			if ($decision != 1)
			{
				if ($home_score > $away_score)
				{
					switch ($resultType)
					{
						case 0:
							$home->cnt_won++;
							$home->cnt_won_home++;
							$away->cnt_lost++;
							$away->cnt_lost_away++;
							break;
						case 1:
							$home->cnt_wot++;
							$home->cnt_wot_home++;
							/** keine summierung für hockey */
							/* $home->cnt_won++; */
							/* $home->cnt_won_home++; */
							$away->cnt_lot++;
							$away->cnt_lot_away++;
							/** keine summierung für hockey */
							/* $away->cnt_lost++; */
							/* $away->cnt_lost_home++; */
							break;
						case 2:
							$home->cnt_wso++;
							$home->cnt_wso_home++;
							/**
							 * keine summierung für hockey
							 */
							/* $home->cnt_won++; */
							/* $home->cnt_won_home++; */
							$away->cnt_lso++;
							$away->cnt_lso_away++;
							$away->cnt_lot++;
							$away->cnt_lot_away++;
							/**
							 * keine summierung für hockey
							 */
							/* $away->cnt_lost++;
							$away->cnt_lost_home++; */
							break;
					}

					$home->sum_points += $win_points; /** Home_score can't be null... */
					$away->sum_points += ( (int) $decision == 0 || isset( $away_score) ? (int)$loss_points : 0);

					/* $home::$sum_points += $win_points; //home_score can't be null...
					$away::$sum_points += ( $decision == 0 || isset($away_score) ? $loss_points : 0); */

					if ($shownegpoints == 1)
					{
						$home->neg_points += (int)$loss_points;
						$away->neg_points += ($decision == 0 || isset($away_score) ? $win_points : 0);
					}
				}
				elseif ($home_score == $away_score)
				{
					switch ($resultType)
					{
						case 0:
							$home->cnt_draw++;
							$home->cnt_draw_home++;

							$away->cnt_draw++;
							$away->cnt_draw_away++;
							break;
						case 1:
							if ($home_ot > $away_ot)
							{
								/**
								 * keine summierung für hockey
								 */
															/* $home->cnt_won++;
															$home->cnt_won_home++; */
								$home->cnt_wot++;
								$home->cnt_wot_home++;
								/**
								 * keine summierung für hockey
								 */
															/* $away->cnt_lost++;
															$away->cnt_lost_away++; */
								$away->cnt_lot++;
								$away->cnt_lot_away++;
							}

							if ($home_ot < $away_ot)
							{
								/**
								 * keine summierung für hockey
								 */
															/* $away->cnt_won++;
															$away->cnt_won_home++; */
								$away->cnt_wot++;
								$away->cnt_wot_home++;
								/**
								 * keine summierung für hockey
								 */
															/* $home->cnt_lost++;
                                                            $home->cnt_lost_away++; */
								$home->cnt_lot++;
								$home->cnt_lot_away++;
							}
							break;
						case 2:
							if ($home_so > $away_so)
							{
								/**
								 * keine summierung für hockey
								 */
															/* $home->cnt_won++;
															$home->cnt_won_home++; */
								$home->cnt_wso++;
								$home->cnt_wso_home++;
								/**
								 * keine summierung für hockey
								 */
															/* $away->cnt_lost++;
															$away->cnt_lost_away++; */
								$away->cnt_lso++;
								$away->cnt_lso_away++;
							}

							if ($home_so < $away_so)
							{
								/**
								 * keine summierung für hockey
								 */
															/* $away->cnt_won++;
															$away->cnt_won_home++; */
								$away->cnt_wso++;
								$away->cnt_wso_home++;
								/**
								 * keine summierung für hockey
								 */
															/* $home->cnt_lost++;
															$home->cnt_lost_away++; */
								$home->cnt_lso++;
								$home->cnt_lso_away++;
							}
							break;
					}

					$home->sum_points += ($decision == 0 || isset($home_score) ? $draw_points : 0);
					$away->sum_points += ($decision == 0 || isset($away_score) ? $draw_points : 0);

					if ($shownegpoints == 1)
					{
						$home->neg_points += ($decision == 0 || isset($home_score) ? ($win_points - $draw_points) : 0); // Bug fixed, timoline 250709
						$away->neg_points += ($decision == 0 || isset($away_score) ? ($win_points - $draw_points) : 0);// ex. for soccer, your loss = 2 points not 1 point
					}
				}
				elseif ($home_score < $away_score)
				{
					switch ($resultType)
					{
						case 0:
							$home->cnt_lost++;
							$home->cnt_lost_home++;

							$away->cnt_won++;
							$away->cnt_won_away++;
							break;
						case 1:
							$home->cnt_lot++;
							$home->cnt_lot_home++;
							/**
							 * keine summierung für hockey
							 */
							/* $home->cnt_lost++;
							$home->cnt_lost_home++; */
							$away->cnt_wot++;
							$away->cnt_wot_away++;
							/**
							 * keine summierung für hockey
							 */
													/* $away->cnt_won++;
                                                    $away->cnt_won_away++; */
							break;
						case 2:
							$home->cnt_lso++;
							$home->cnt_lso_home++;
							$home->cnt_lot++;
							$home->cnt_lot_home++;
							/**
							 * keine summierung für hockey
							 */
                                                    /* $home->cnt_lost++;
                                                    $home->cnt_lost_home++; */
							$away->cnt_wso++;
							$away->cnt_wso_away++;
							/**
							 * keine summierung für hockey
							 */
													/* $away->cnt_won++;
                                                    $away->cnt_won_away++; */
							break;
					}

					$home->sum_points += ( (int)$decision == 0 || isset($home_score) ? (int)$loss_points : 0);
					$away->sum_points += $win_points;

					/* $home::$sum_points += ( $decision == 0 || isset($home_score) ? $loss_points : 0);
					$away::$sum_points += $win_points; */

					if ($shownegpoints == 1)
					{
						$home->neg_points += ($decision == 0 || isset($home_score) ? $win_points : 0);
						$away->neg_points += (int)$loss_points;
					}
				}
			}
			else
			{
				if ($shownegpoints == 1)
				{
					$home->neg_points += (int)$loss_points;
					$away->neg_points += (int)$loss_points;
				}

                   /**  Final Win/Loss Decision */
				if ($match->team_won == 0)
				{
					$home->cnt_lost++;
					$away->cnt_lost++;

					/** Record a won on the home team */
				}
				elseif ($match->team_won == 1)
				{
					$home->cnt_won++;
					$away->cnt_lost++;
					$home->sum_points += $win_points;
					$away->cnt_lost_home++;

					/** Record a won on the away team */
				}
				elseif ($match->team_won == 2)
				{
					$away->cnt_won++;
					$home->cnt_lost++;
					$away->sum_points += $win_points;
					$home->cnt_lost_home++;

					/** Record a loss on both teams */
				}
				elseif ($match->team_won == 3)
				{
					$home->cnt_lost++;
					$away->cnt_lost++;
					$away->cnt_lost_home++;
					$home->cnt_lost_home++;

					/** Record a won on both teams */
				}
				elseif ($match->team_won == 4)
				{
					$home->cnt_won++;
					$away->cnt_won++;
					$home->sum_points += $win_points;
					$away->sum_points += $win_points;
				}
			}

			/** Winpoints */
			$home->winpoints = $win_points;
			/** Bonus points */
			$home->sum_points += $match->home_bonus;
			$home->bonus_points += $match->home_bonus;

			$away->sum_points += $match->away_bonus;
			$away->bonus_points += $match->away_bonus;

			/** Goals for/against/diff */
			$home->sum_team1_result  += $home_score;
			$home->sum_team2_result  += $away_score;
            
            $home->scorefor  += $home_score;
			$home->scoreagainst  += $away_score;
            
            $home->goalsfor  += $home_score;
			$home->goalsagainst  += $away_score;
            
			$home->diff_team_results = $home->sum_team1_result - $home->sum_team2_result;
			$home->sum_team1_legs    += $leg1;
			$home->sum_team2_legs    += $leg2;
			$home->diff_team_legs    = $home->sum_team1_legs - $home->sum_team2_legs;
			
            if ( $sports_type_name == 'COM_SPORTSMANAGEMENT_ST_SOCCER' )
			{
            $home->sum_points = ( $home->cnt_won * $win_points ) + ( $home->cnt_draw * $draw_points );
			$away->sum_points = ( $away->cnt_won * $win_points ) + ( $away->cnt_draw * $draw_points );
            /** Table with OLDNEGPOINTS Even with the 3 point rule (stony) */
			$home->neg_points = ( $home->cnt_lost * $win_points ) + ( $home->cnt_draw * ( $win_points - $draw_points ));
			$away->neg_points = ( $away->cnt_lost * $win_points ) + ( $away->cnt_draw * ( $win_points - $draw_points ));
			}
            
            $home->points = $home->sum_points;
			$away->points = $away->sum_points;
            
			if ( $sports_type_name == 'COM_SPORTSMANAGEMENT_ST_FAUSTBALL' )
			{
				$home->sum_team1_balls   += $balls1;
				$home->sum_team2_balls   += $balls2;
				$home->diff_team_balls   = $home->sum_team1_balls - $home->sum_team2_balls;
			}

			$home->sum_team1_matchpoint += $mp1;
			$home->sum_team2_matchpoint += $mp2;
			$home->diff_team_matchpoint = $home->sum_team1_matchpoint - $home->sum_team2_matchpoint;
			$home->sum_team1_sets       += $se1;
			$home->sum_team2_sets       += $se2;
			$home->diff_team_sets       = $home->sum_team1_sets - $home->sum_team2_sets;
			$home->sum_team1_games      += $ga1;
			$home->sum_team2_games      += $ga2;
			$home->diff_team_games      = $home->sum_team1_games - $home->sum_team2_games;

			$away->sum_team1_result  += $away_score;
			$away->sum_team2_result  += $home_score;
            
            $away->scorefor  += $away_score;
			$away->scoreagainst  += $home_score;
            
            $away->goalsfor  += $away_score;
			$away->goalsagainst  += $home_score;
            
			$away->diff_team_results = $away->sum_team1_result - $away->sum_team2_result;
			$away->sum_team1_legs    += $leg2;
			$away->sum_team2_legs    += $leg1;
			$away->diff_team_legs    = $away->sum_team1_legs - $away->sum_team2_legs;
			
			if ( $sports_type_name == 'COM_SPORTSMANAGEMENT_ST_FAUSTBALL' )
			{
				$away->sum_team1_balls    += $balls2;
				$away->sum_team2_balls    += $balls1;
				$away->diff_team_balls   = $away->sum_team1_balls - $away->sum_team2_balls;
			}

			$away->sum_team1_matchpoint += $mp1;
			$away->sum_team2_matchpoint += $mp1;
			$away->diff_team_matchpoint = $away->sum_team1_matchpoint - $away->sum_team2_matchpoint;
			$away->sum_team1_sets       += $se2;
			$away->sum_team2_sets       += $se1;
			$away->diff_team_sets       = $away->sum_team1_sets - $away->sum_team2_sets;
			$away->sum_team1_games      += $ga2;
			$away->sum_team2_games      += $ga1;
			$away->diff_team_games      = $away->sum_team1_games - $away->sum_team2_games;

			$away->sum_away_for += $away_score;
        }    
            break;
            }
            
            
		/* self::siteApplication()->enqueueMessage(JText::_(__METHOD__.' '.__LINE__.' _teams<pre>'.print_r($data->_teams,true).'</pre>'),''); */

		return $data->_teams;
	}

	/**
	 * return games and initial team objects
	 *
	 * @return object with properties _teams and _matches
	 */
	function _initData($cfg_which_database = 0,$sports_type_name='')
	{
		$app = self::siteApplication();

		if (!$this->_projectid)
		{
			$app->enqueueMessage(Text::_('COM_SPORTSMANAGEMENT_RANKING_ERROR_PROJECTID_REQUIRED'), 'error');

			return false;
		}

		return self::_cachedGetData(
			$this->_projectid,
			$this->_division,
			$cfg_which_database,
			$sports_type_name
		);
	}

	/**
	 * cached method to collect the results
	 *
	 * @param   int project id
	 */
	public static function _cachedGetData($pid, $division, $cfg_which_database = 0,$sports_type_name='')
	{
		$data = new stdclass;

		$data->_teams   = self::_initTeams($pid, $division, $cfg_which_database,$sports_type_name);
		$data->_matches = self::_getMatches($pid, $division, $cfg_which_database,$sports_type_name);

 //echo '<pre>'.print_r($data->_teams,true).'</pre>';
 //echo '<pre>'.print_r($data->_matches,true).'</pre>';
		if ( sizeof($data->_matches) == 0 )
		{
		self::$_use_finaltablerank = 1;	
		}
        
        foreach( $data->_teams as $key => $value )
        {
            if ($value->_points_finally)
            {
                self::$_use_finaltablerank = 0;
            }
        }
		
		return $data;
	}


	/**
	 * JSMRanking::getProjectTeamsDivision()
	 * 
	 * @param integer $division_id
	 * @param integer $project_team_id
	 * @return
	 */
	public static function getProjectTeamsDivision($division_id = 0,$project_team_id = 0)
	{
	$app = self::siteApplication();
	$jinput = $app->getInput();	
	$db = self::database($jinput->getInt('cfg_which_database', 0));
	$query = $db->createQuery();
	$query->select('*');
	$query->from('#__sportsmanagement_project_team_division');
	$query->where('division_id = ' . (int) $division_id);
    $query->where('team_id = ' . (int) $project_team_id);
    $query->where('is_in_score = 1');
	$query->where('use_finally = 1');
	$db->setQuery($query);
	$division_points = $db->loadObject();	
		
	return $division_points;	
		
	}
    
	/**
	 * gets team info from db
	 *
	 * @return array of JSMRankingTeam objects
	 */
	public static function _initTeams($pid, $division, $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');
		$db        = self::database((int) $cfg_which_database);
		$query     = $db->createQuery();
		$starttime = microtime();
        $res = array();

		$query->select('pt.id AS ptid, pt.is_in_score, pt.start_points, pt.division_id');
		$query->select("COALESCE(NULLIF(TRIM(st1.season_teamname), ''), t.name) AS name, t.id as teamid, pt.neg_points_finally");
		$query->select('pt.use_finally, pt.points_finally,pt.matches_finally,pt.won_finally,pt.draws_finally,pt.lost_finally');
		$query->select('pt.homegoals_finally, pt.guestgoals_finally,pt.diffgoals_finally,pt.penalty_points,pt.finaltablerank');
        $query->select('st1.teamname,st1.season_teamname');
		$query->select('CONCAT_WS(\':\',pt.id,t.alias) AS ptid_slug');
        $query->select('cl.name as clubname');
		$query->from('#__sportsmanagement_project_team AS pt ');
		$query->join('INNER', '#__sportsmanagement_season_team_id AS st1 ON st1.id = pt.team_id');
		$query->join('INNER', '#__sportsmanagement_team AS t ON st1.team_id = t.id ');
        // A club assignment is optional; independent teams still count in standings.
        $query->join('LEFT', '#__sportsmanagement_club AS cl ON t.club_id = cl.id ');
		$query->where('pt.project_id = ' . (int) $pid);
		$query->where('pt.is_in_score = 1');

		if ($division)
		{
			$query->join('INNER', '#__sportsmanagement_match AS m ON ( m.projectteam1_id = pt.id OR m.projectteam2_id = pt.id ) ');
			$query->where('m.division_id = ' . $division);
		}
		else
		{
		}

try{
		$db->setQuery($query);
		$res = $db->loadObjectList();
}
		catch (Exception $e)
		{
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
		/**
		 * es kann aber auch vorkommen, dass nur abschlusstabellen zu den gruppen vorhanden sind.
		 * deshalb muss die komponente auch in der lage sein das darzustellen.
		 */
		if (!$res && $division)
		{
			$query->clear();
			$query->select('pt.id AS ptid, pt.is_in_score, ptd.start_points, ptd.division_id');
			$query->select("COALESCE(NULLIF(TRIM(st1.season_teamname), ''), t.name) AS name, t.id as teamid, pt.neg_points_finally");
			$query->select('ptd.use_finally, ptd.points_finally,ptd.matches_finally,ptd.won_finally,ptd.draws_finally,ptd.lost_finally');
			$query->select('ptd.homegoals_finally, ptd.guestgoals_finally,ptd.diffgoals_finally,ptd.penalty_points,ptd.finaltablerank');
            $query->select('st1.teamname,st1.season_teamname');
            $query->select('cl.name as clubname');
			$query->select('CONCAT_WS(\':\',pt.id,t.alias) AS ptid_slug');
			$query->from('#__sportsmanagement_project_team AS pt ');
			$query->join('INNER', '#__sportsmanagement_season_team_id AS st1 ON st1.id = pt.team_id');
			$query->join('INNER', '#__sportsmanagement_team AS t ON st1.team_id = t.id ');
            $query->join('LEFT', '#__sportsmanagement_club AS cl ON t.club_id = cl.id');
          $query->join('INNER', '#__sportsmanagement_project_team_division AS ptd ON ptd.team_id = pt.id and ptd.project_id = pt.project_id');
			$query->where('pt.project_id = ' . (int) $pid);
			$query->where('ptd.is_in_score = 1');
          $query->where('ptd.use_finally = 1');
          $query->where('ptd.division_id = ' . $division);
          try{
			$db->setQuery($query);
			$res = $db->loadObjectList();
            }
		catch (Exception $e)
		{
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
		}

		
        if (!$res )
		{
			$query->clear();
			$query->select('pt.id AS ptid, pt.is_in_score, pt.start_points, pt.division_id');
			$query->select("COALESCE(NULLIF(TRIM(st1.season_teamname), ''), t.name) AS name, t.id as teamid, pt.neg_points_finally");
			$query->select('pt.use_finally, pt.points_finally,pt.matches_finally,pt.won_finally,pt.draws_finally,pt.lost_finally');
			$query->select('pt.homegoals_finally, pt.guestgoals_finally,pt.diffgoals_finally,pt.penalty_points,pt.finaltablerank');
            $query->select('st1.teamname,st1.season_teamname');
            $query->select('cl.name as clubname');
			$query->select('CONCAT_WS(\':\',pt.id,t.alias) AS ptid_slug');
			$query->from('#__sportsmanagement_project_team AS pt ');
			$query->join('INNER', '#__sportsmanagement_season_team_id AS st1 ON st1.id = pt.team_id');
			$query->join('INNER', '#__sportsmanagement_team AS t ON st1.team_id = t.id ');
            $query->join('LEFT', '#__sportsmanagement_club AS cl ON t.club_id = cl.id');
          //$query->join('INNER', '#__sportsmanagement_project_team_division AS ptd ON ptd.team_id = pt.id and ptd.project_id = pt.project_id');
			$query->where('pt.project_id = ' . (int) $pid);
			$query->where('pt.is_in_score = 1');
          $query->where('pt.use_finally = 1');
          //$query->where('ptd.division_id = ' . $division);
          try{
			$db->setQuery($query);
			$res = $db->loadObjectList();
            }
		catch (Exception $e)
		{
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
		}


      //echo __LINE__.' dump <pre>'.print_r($query->dump(),true).'</pre>'; 
      
//echo __LINE__.' division <pre>'.print_r($division,true).'</pre>';
//echo __LINE__.' res <pre>'.print_r($res,true).'</pre>';		
		
		


		$teams = array();

		foreach ((array) $res as $r)
		{
			$t = new JSMRankingTeamClass($r->ptid);
			$t->setTeamid($r->teamid);
			$t->setPtid($r->ptid);

			/** Diddipoeler */
			$t->ptid_slug = $r->ptid_slug;

			if ($division && !$r->division_id)
			{
				$t->setDivisionid($division);
			}
			else
			{
				$t->setDivisionid($r->division_id);
			}

			$t->setStartpoints($r->start_points);
			$t->setNegpoints($r->neg_points_finally);
			$t->setName($r->name);
            
            $t->teamname        = $r->teamname;
            $t->season_teamname        = $r->season_teamname;
            $t->clubname        = (string) ($r->clubname ?? '');

			/** New for is_in_score */
			$t->setIs_In_Score($r->is_in_score);
			$t->setuse_finaltablerank($r->finaltablerank);

			/** New for use_finally */
			$t->setuse_finally($r->use_finally);
			$t->setpoints_finally($r->points_finally);
			$t->setneg_points_finally($r->neg_points_finally);
			$t->setmatches_finally($r->matches_finally);
			$t->setwon_finally($r->won_finally);
			$t->setdraws_finally($r->draws_finally);
			$t->setlost_finally($r->lost_finally);
			$t->sethomegoals_finally($r->homegoals_finally);
			$t->setguestgoals_finally($r->guestgoals_finally);
			$t->setdiffgoals_finally($r->diffgoals_finally);

			$t->penalty_points = $r->penalty_points;

			if ( $r->use_finally )
			{
				$t->sum_points        = $r->points_finally;
				$t->neg_points        = $r->neg_points_finally;
				$t->cnt_matches       = $r->matches_finally;
				$t->cnt_won           = $r->won_finally;
				$t->cnt_draw          = $r->draws_finally;
				$t->cnt_lost          = $r->lost_finally;
				$t->sum_team1_result  = $r->homegoals_finally;
				$t->sum_team2_result  = $r->guestgoals_finally;
				$t->diff_team_results = $r->diffgoals_finally;
			}
//            elseif ( $r->use_finally && $division )
//			{
//			$division_points = self::getProjectTeamsDivision($division,$r->ptid); 
//				$t->sum_points        = $division_points->points_finally;
//				$t->neg_points        = $division_points->neg_points_finally;
//				$t->cnt_matches       = $division_points->matches_finally;
//				$t->cnt_won           = $division_points->won_finally;
//				$t->cnt_draw          = $division_points->draws_finally;
//				$t->cnt_lost          = $division_points->lost_finally;
//				$t->sum_team1_result  = $division_points->homegoals_finally;
//				$t->sum_team2_result  = $division_points->guestgoals_finally;
//				$t->diff_team_results = $division_points->diffgoals_finally;
//			}
            
            
            
            
            

			$teams[$r->ptid] = $t;
		}

		return $teams;
	}

	
	/**
	 * JSMRanking::_getMatches()
	 * 
	 * @param integer $pid
	 * @param integer $division
	 * @param integer $cfg_which_database
	 * @param string $sports_type_name
	 * @return
	 */
	public static function _getMatches($pid = 0, $division = 0, $cfg_which_database = 0,$sports_type_name='')
	{
		$app       = self::siteApplication();
		$option    = $app->getInput()->getCmd('option');
		$db        = self::database((int) $cfg_which_database);
		$query     = $db->createQuery();
		$starttime = microtime();
		$viewName = $app->getInput()->getCmd('view');


        switch ($sports_type_name)
		{
		case 'COM_SPORTSMANAGEMENT_ST_SMALL_BORE_RIFLE_ASSOCIATION':
        
        break;
        default:
        $query->where('( (m.team1_result IS NOT NULL AND m.team2_result IS NOT NULL) OR (m.alt_decision=1) ) ');
        $query->where('m.projectteam1_id > 0 AND m.projectteam2_id > 0');
        break;
        }

		$query->select('m.id');
		$query->select('m.projectteam1_id');
		$query->select('m.projectteam2_id');
		$query->select('m.team1_result AS home_score');
		$query->select('m.team2_result AS away_score');
		$query->select('m.team1_bonus AS home_bonus');
		$query->select('m.team2_bonus AS away_bonus');
		$query->select('m.team1_legs AS l1');
		$query->select('m.team2_legs AS l2');
		$query->select('m.team1_result_split AS ls1');
		$query->select('m.team2_result_split AS ls2');

		$query->select('m.team1_single_matchpoint AS mp1');
		$query->select('m.team2_single_matchpoint AS mp2');

		$query->select('m.team1_single_sets AS se1');
		$query->select('m.team2_single_sets AS se2');

		$query->select('m.team1_single_games AS ga1');
		$query->select('m.team2_single_games AS ga2');

		$query->select('m.match_result_type AS match_result_type');
		$query->select('m.alt_decision as decision');
		$query->select('m.team1_result_decision AS home_score_decision');
		$query->select('m.team2_result_decision AS away_score_decision');
		$query->select('m.team1_result_ot AS home_score_ot');
		$query->select('m.team2_result_ot AS away_score_ot');
		$query->select('m.team1_result_so AS home_score_so');
		$query->select('m.team2_result_so AS away_score_so');
		$query->select('r.id as roundid, m.team_won, r.roundcode ');

		$query->from('#__sportsmanagement_match as m');
		$query->join('INNER', '#__sportsmanagement_project_team AS pt1 ON m.projectteam1_id = pt1.id ');
		$query->join('INNER', '#__sportsmanagement_round AS r ON m.round_id = r.id');

//		$query->where('( (m.team1_result IS NOT NULL AND m.team2_result IS NOT NULL) OR (m.alt_decision=1) ) ');
		$query->where('m.published = 1');
		$query->where('r.published = 1');
		$query->where('pt1.project_id = ' . $db->quote($pid));

		if ($division)
		{
			$query->where('m.division_id = ' . $division);
		}

		$query->where('(m.cancel IS NULL OR m.cancel = 0)');
//		$query->where('m.projectteam1_id > 0 AND m.projectteam2_id > 0');

		switch ($viewName)
		{
		case 'rankingalltime':
		break;
		default:
		$query->where('m.count_result');
		break;
		}

try{
		$db->setQuery($query);
		$res     = $db->loadObjectList();
}
		catch (Exception $e)
		{
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}        
        
//echo __METHOD__.' '.__LINE__ .' res <pre>'.print_r($res,true).'</pre>';        
		$matches = array();

		foreach ((array) $res as $r)
		{
			$matches[$r->id] = $r;
		}

//echo __METHOD__ .' '.__LINE__. ' matches <pre>'.print_r($matches,true).'</pre>';

		return $matches;
	}

	/**
	 * returns true if the game matches the criteria
	 *
	 * @param   object match
	 * @param   int from: first round id
	 * @param   int to: last round id
	 * @param   int division id
	 * @param   array int project team ids, game must be between team in that array
	 */
	function _countGame($game, $from = null, $to = null, $ptids = null, $cfg_which_database = 0)
	{
        if (!is_object($game) || empty($game->roundid)) {
            return false;
        }

        // Compare numeric round codes, not associative database records
        // (which also contain the round ID).
        if ($from || $to) {
            $gameCode = $this->_getRoundcode($game->roundid, $cfg_which_database);
            $fromCode = $from ? $this->_getRoundcode($from, $cfg_which_database) : null;
            $toCode = $to ? $this->_getRoundcode($to, $cfg_which_database) : null;

            if ($gameCode === false || $fromCode === false || $toCode === false) {
                return false;
            }
            if (($fromCode !== null && $gameCode < $fromCode)
                || ($toCode !== null && $gameCode > $toCode)) {
                return false;
            }
        }

        if ($ptids) {
            $ids = array_map('intval', (array) $ptids);
            if (!in_array((int) ($game->projectteam1_id ?? 0), $ids, true)
                || !in_array((int) ($game->projectteam2_id ?? 0), $ids, true)) {
                return false;
            }
        }

        return true;
	}

	/**
	 * Resolve a round's numeric code within the current project.
	 *
	 * @param   int  $round_id
	 *
	 * @return int|false Numeric round code or false for an unknown round.
	 */
	function _getRoundcode($round_id, $cfg_which_database = 0)
	{
		$app       = self::siteApplication();
		$option    = $app->getInput()->getCmd('option');
		$view = $app->getInput()->getCmd('view');
		$db        = self::database((int) $cfg_which_database);
		$query     = $db->createQuery();
		$starttime = microtime();

		if (empty($this->_roundcodes))
		{
			$query->select('r.roundcode, r.id ');
			$query->from('#__sportsmanagement_round AS r ');
			$query->where('r.project_id = ' . $this->_projectid);
			$query->order('r.roundcode');
            try{
			$db->setQuery($query);
			$this->_roundcodes = $db->loadAssocList('id');
            }
		catch (Exception $e)
		{
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()), 'error');
			$app->enqueueMessage(Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__), 'error');
		
		}
		}

		if (!isset($this->_roundcodes[(int) $round_id]))
		{
			switch ($view)
{
				case 'leaguechampionoverview':
					return false;
					break;
				default:
			Log::add(Text::_('COM_SPORTSMANAGEMENT_RANKING_ERROR_UNKOWN_ROUND_ID'), Log::ERROR, 'jsmerror');
			Log::add(Text::_('COM_SPORTSMANAGEMENT_GLOBAL_MASTER_TEMPLATE_MISSING_PID'), Log::ERROR, 'jsmerror');

			return false;					
					break;
			}

		}

		$code = $this->_roundcodes[(int) $round_id]['roundcode'] ?? null;
        return is_numeric($code) ? (int) $code : false;
	}


	/**
	 * JSMRanking::_buildRanking()
	 * 
	 * @param mixed $teams
	 * @param integer $cfg_which_database
	 * @return
	 */
	function _buildRanking($teams = array(), $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');
        $this->_rankingsortorder = explode(',', $this->_params['ranking_sort_order']);

		/** Division filtering */
        $teams = is_array($teams) ? array_filter($teams, array($this, "_filterdivision")) : array();
		
		/** Initial group contains all teams, unordered, indexed by starting rank 1 */
		$groups = array(1 => $teams);
/** Each criteria will sort teams. All teams that are 'equal' for a given criteria are put in a 'group'
the next criteria will sort inside each of the previously obtained groups
in the end, we obtain a certain number of groups, indexed by rank. this can contain one to several teams of same rank 
*/
		foreach ($this->_getRankingCriteria($sports_type_name) as $key => $c)
		{
			$newgroups = array(); // Groups that will be used for next loop

			foreach ($groups as $rank => $teams)
			{
				/** For head to head, we have to init h2h values that are used to collect results just for this group */
				$this->_h2h_group = $teams; // teans of the group
				$this->_h2h       = null;         // wipe h2h data cache for group

				$newrank = $rank;
				$current = $rank;
                
                $this->_order = $this->_rankingsortorder[$key];

				uasort($teams, array($this, $c)); // Sort

				$prev = null;

				foreach ($teams as $k => $team)
				{
					if (!$prev || $this->$c($team, $prev) != 0)
					{
						/** Teams are not 'equal', create new group */
						$newgroups[$newrank] = array($k => $team);
						$current             = $newrank;
					}
					else
					{
						/** Teams still have the same rank, add to current group */
						$newgroups[$current][$k] = $team;
					}

					$prev = $team;
					$newrank++;
				}
			}

			$groups = $newgroups;
		}

		/** Now, let's just sort by name for the team still tied, and output to single array */
		$res = array();

		foreach ($groups as $rank => $teams)
		{
			uasort($teams, array($this, '_cmpAlpha'));

			foreach ($teams as $ptid => $t)
			{
				$t->rank    = $rank;
				$res[$ptid] = $t;
			}
		}

// COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD
  switch ($sports_type_name)
		{
		case 'COM_SPORTSMANAGEMENT_ST_GOLF_BILLARD':

$points = array_column($res, 'points');
$goalsfor = array_column($res, 'goalsfor');
$goalsagainst = array_column($res, 'goalsagainst');          
//echo __METHOD__.' '.__LINE__ .' points <pre>'.print_r($points,true).'</pre>';             
//echo __METHOD__.' '.__LINE__ .' goalsfor <pre>'.print_r($goalsfor,true).'</pre>';                       
//echo __METHOD__.' '.__LINE__ .' goalsagainst <pre>'.print_r($goalsagainst,true).'</pre>'; 

//array_multisort($points, SORT_ASC, $goalsfor, SORT_DESC, $res);          
          
//        $this->_rankingsortorder = explode(',', $this->_params['ranking_sort_order']);
//        /** get the values from ranking template setting */
//		$values = explode(',', $this->_params['ranking_order']);
  //      unset($this->_sortrankingcriteria);
    //    for($a=0; $a < sizeof($values); $a++)
      //  {
//        $this->_sortrankingcriteria[] = trim(strtolower($values[$a]));
//        $this->_sortrankingcriteria[] = 'SORT_'.trim($this->_rankingsortorder[$a]);    
//        }
        
        // Sort the data with volume descending, edition ascending
// Add $data as the last parameter, to sort by the common key
// array_multisort(): Argument #1 ($array) must be an array or a sort flag
//$res = array_multisort(implode(",", $this->_sortrankingcriteria), $res);

        break;
        }



		return $res;
	}


/**
function array_multisort(&$a, array $column_names) {
    usort($a, function($a, $b) use($column_names) {
        foreach ($column_names as $column_name => $order) {
            $result = ($a[$column_name] <=> $b[$column_name]) * ($order === SORT_DESC ? -1 : 1);
            if ($result) return $result;
        }
        return 0;
    });
}
*/

	/**
	 * Returns ranking criteria as an array of methods
	 * This method will look for method matching the specified criteria: e.g, if the criteria is 'points',
	 * it will look for _cmpPoints. If the method exists, the criteria is accepted.
	 * ranking_sort_order
	 * @return array
	 */
	function _getRankingCriteria($sports_type_name='')
	{
		$crit   = array();
        
        
        
//echo __METHOD__.' '.__LINE__ .' values <pre>'.print_r($this->_sortrankingcriteria,true).'</pre>';             
            

		if ( self::$_use_finaltablerank )
		{
			$crit[] = '_cmpFinaltablerank';
			$this->_criteria = $crit;
		}
		else
		{
		if (empty($this->_criteria))
		{
			/** get the values from ranking template setting */
			$values = explode(',', $this->_params['ranking_order']);

			foreach ($values as $v)
			{
				$v = ucfirst(strtolower(trim($v)));

				if (method_exists($this, '_cmp' . $v))
				{
					$crit[] = '_cmp' . $v;
				}
				else
				{
					Log::add(Text::_('COM_SPORTSMANAGEMENT_RANKING_NOT_VALID_CRITERIA') . ': ' . $v, Log::WARNING, 'jsmerror');
				}
			}

			/** set a default criteria if empty */
			if (!count($crit))
			{
				$crit[] = '_cmpPoints';
			}

			$this->_criteria = $crit;
		}
	}

// echo __METHOD__.' '.__LINE__ .' _rankingsortorder <pre>'.print_r($this->_rankingsortorder,true).'</pre>'; 
// echo __METHOD__.' '.__LINE__ .' _criteria <pre>'.print_r($this->_criteria,true).'</pre>'; 

//_sortrankingcriteria

		return $this->_criteria;
	}

	
	/**
	 * JSMRanking::getRankingHome()
	 * 
	 * @param mixed $from
	 * @param mixed $to
	 * @param mixed $division
	 * @param integer $cfg_which_database
	 * @param string $sports_type_name
	 * @return
	 */
	function getRankingHome($from = null, $to = null, $division = null, $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');

		$this->_from = $from;
		$this->_to   = $to;
		$this->_mode = 1;

		if ($division == '')
		{
			$division = 0;
		}

		self::setDivisionId($division, $cfg_which_database);

		$teams    = self::_collect(null, $cfg_which_database);
		$rankings = self::_buildRanking($teams, $cfg_which_database);

		return $rankings;
	}


	/**
	 * JSMRanking::getRankingAway()
	 *
	 * @param mixed $from
	 * @param mixed $to
	 * @param mixed $division
	 * @param integer $cfg_which_database
	 * @param string $sports_type_name
	 * @return
	 */
	function getRankingAway($from = null, $to = null, $division = null, $cfg_which_database = 0,$sports_type_name='')
	{
		$app    = self::siteApplication();
		$option = $app->getInput()->getCmd('option');

		$this->_from = $from;
		$this->_to   = $to;
		$this->_mode = 2;

		if ($division == '')
		{
			$division = 0;
		}

		self::setDivisionId($division, $cfg_which_database);

		$teams    = self::_collect(null, $cfg_which_database);
		$rankings = self::_buildRanking($teams, $cfg_which_database);

		return $rankings;
	}

	/**
	 * callback function to filter teams not in divisions
	 *
	 * @param   array  $team
	 */
	function _filterdivision($team)
	{
		$divs = $this->_getSubDivisions();

		if (!$divs)
		{
			return true;
		}

		return (in_array($team->_divisionid, $divs));
	}

	/**
	 * return an array of divisions matching current division id (this division, and children divisions)
	 *
	 * @return array
	 */
	function _getSubDivisions($cfg_which_database = 0)
	{
		$app = self::siteApplication();

		if (!$this->_division)
		{
			return false;
		}

		if (empty($this->_divisions))
		{
			$db = self::database((int) $cfg_which_database);
			$query = $db->createQuery()
				->select($db->quoteName('id'))
				->from($db->quoteName('#__sportsmanagement_division'))
				->where($db->quoteName('project_id') . ' = ' . $db->quote((int) $this->_projectid))
				->where($db->quoteName('parent_id') . ' = ' . $db->quote((int) $this->_division))
				->where($db->quoteName('published') . ' = 1');

			try
			{
				$db->setQuery($query);
				$res = $db->loadColumn();
			}
			catch (\Throwable $e)
			{
				$app->enqueueMessage(
					Text::sprintf('COM_SPORTSMANAGEMENT_DATABASE_ERROR_FUNCTION_FAILED', $e->getCode(), $e->getMessage()),
					'error'
				);
				$app->enqueueMessage(
					Text::sprintf('COM_SPORTSMANAGEMENT_FILE_ERROR_FUNCTION_FAILED', __FILE__, __LINE__),
					'error'
				);
				$res = [];
			}

			$res[] = (int) $this->_division;
			$this->_divisions = $res;
		}

		return $this->_divisions;
	}

	/**
	 * alphanumerical comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpAlpha($a, $b)
	{
		$res = strcasecmp($a->getName(), $b->getName());

		return $res;
	}

	/**
	 * Compare two ranking rows by their final-table position.
	 * Uses the spaceship comparison to preserve the legacy final-ranking sort order for teams whose standings are already determined.
	 *
	 * @param object $a First ranking team row with _finaltablerank.
	 * @param object $b Second ranking team row with _finaltablerank.
	 * @return int Negative, zero or positive comparison result.
	 */
	function _cmpFinaltablerank($a, $b)
	{
		$res = $a->_finaltablerank <=> $b->_finaltablerank;
        return $res;
	}

	/**
	 * Sort ranking teams by their total score achieved.
	 * Compares sum_team1_result with the descending legacy score-for ordering used by the ranking template.
	 *
	 * @param object $a First team's ranking totals.
	 * @param object $b Second team's ranking totals.
	 * @return int Ordering result for uasort() or similar callbacks.
	 */
	function _cmpscorefor($a, $b)
	{
	    $res = 0;
		$res = -($a->sum_team1_result - $b->sum_team1_result);
		return (int) $res;
	}

	/**
	 * Sort ranking teams by the number of scores conceded.
	 * Compares the historical sum_team2_result values using the helper's legacy descending comparison order.
	 *
	 * @param object $a First team's ranking totals.
	 * @param object $b Second team's ranking totals.
	 * @return int Signed comparison result.
	 */
	function _cmpscoreagainst($a, $b)
	{
	    $res = 0;
		$res = -($a->sum_team2_result - $b->sum_team2_result);
		return (int) $res;
	}


	/**
	 * Order teams by goals scored using the configured ranking direction.
	 * Reads the ranking sort preference and compares goalsfor values for ASC or DESC, preserving historical fallback behaviour for unknown directions.
	 *
	 * @param object $a First ranking row with goalsfor.
	 * @param object $b Second ranking row with goalsfor.
	 * @return int Signed goals-for ordering result.
	 */
	function _cmpGoalsfor($a, $b)
	{
	    $res = 0;
	   //echo __METHOD__.' '.__LINE__ .' values <pre>'.print_r($this->_order,true).'</pre>';
      switch ( trim($this->_order) )
        {
          case 'DESC':
        //$res = ($a->goalsfor <=> $b->goalsfor);  
          $res = -($a->goalsfor - $b->goalsfor);
          break;
          case 'ASC':
          $res = -($b->goalsfor - $a->goalsfor);
          //$res = ($b->goalsfor <=> $a->goalsfor);
          break;
        }
		//$res = -($a->goalsfor - $b->goalsfor);
		return (int) $res;
	}

	/**
	 * Order teams by goals conceded using the configured ranking direction.
	 * Uses the ranking's ASC or DESC setting to compare goalsagainst values without altering the stored goal totals.
	 *
	 * @param object $a First ranking row with goalsagainst.
	 * @param object $b Second ranking row with goalsagainst.
	 * @return int Signed goals-against ordering result.
	 */
	function _cmpGoalsagainst($a, $b)
	{
	    $res = 0;
	   //echo __METHOD__.' '.__LINE__ .' values <pre>'.print_r($this->_order,true).'</pre>';
      switch ( trim($this->_order) )
        {
       case 'DESC':
        //$res = -($a->goalsagainst - $b->goalsagainst);  
          $res = -($a->goalsagainst - $b->goalsagainst);
          break;
          case 'ASC':
          //$res = -($b->goalsagainst - $a->goalsagainst);
          $res = -($b->goalsagainst - $a->goalsagainst);
          break;
          }
		//$res = -($a->goalsagainst - $b->goalsagainst);
      //$res = -($b->goalsagainst - $a->goalsagainst);
		return (int) $res;
	}
	
	/**
	 * Compare the overall ranking points of two teams.
	 * Uses the configured ASC or DESC ranking direction to determine the team order without changing either team's accumulated points.
	 *
	 * @param JSMRankingTeamClass $a First team whose points are compared.
	 * @param JSMRankingTeamClass $b Second team whose points are compared.
	 * @return int Signed point comparison suitable for a sorting callback.
	 */
	function _cmpPoints($a, $b)
	{
	    $res = 0;
	  // echo __METHOD__.' '.__LINE__ .' values <pre>'.print_r($this->_order,true).'</pre>';
       switch ( $this->_order )
        {
       case 'DESC':
        $res = -($a->getPoints() - $b->getPoints());  
          break;
          case 'ASC':
          $res = -($b->getPoints() - $a->getPoints());
          break;
          }
      
		//$res = -($a->getPoints() - $b->getPoints());
		return (int) $res;
	}
    
    
    /**
     * JSMRanking::_cmpShooterrings()
     * 
     * @param mixed $a
     * @param mixed $b
     * @return
     */
    function _cmpShooterrings($a, $b)
	{
	    $res = 0;
		$res = -($a->shooterrings - $b->shooterrings);
		return (int) $res;
	}



	/**
	 * Compare penalty-point adjustments for two teams in the table.
	 * Applies the historical penalty_points ordering used by the ranking engine when penalty points form a configured tie-breaker.
	 *
	 * @param JSMRankingTeamClass $a First team and its penalty-point total.
	 * @param JSMRankingTeamClass $b Second team and its penalty-point total.
	 * @return int Signed penalty-point sorting result.
	 */
	function _cmpPenaltypoints($a, $b)
	{
	    $res = 0;
		// $res =- ($a->penalty_points - $b->penalty_points );
		$res = -($b->penalty_points - $a->penalty_points);
		return (int) $res;
	}

	/**
	 * Bonus points comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpBonus($a, $b)
	{
	    $res = 0;
		$res = -($a->bonus_points - $b->bonus_points);
		return $res;
	}

	/**
	 * Score against comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpAgainst($a, $b)
	{
	    $res = 0;
		$res = ($a->sum_team2_result - $b->sum_team2_result);
		return $res;
	}

	/**
	 * Scoring average comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpScoreAvg($a, $b)
	{
	    $res = 0;
		$res = -($a->scoreAvg() - $b->scoreAvg());
		return $res;
	}

	/**
	 * Scoring percentage comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpScorePct($a, $b)
	{
	    $res = 0;
		$res = -($a->scorePct() - $b->scorePct());
		return $res;
	}

	/**
	 * Winning percentage comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpWinpct($a, $b)
	{
	    $res = 0;
		$res = -($a->winPct() - $b->winPct());
		if ($res != 0)
		{
			$res = ($res >= 0 ? 1 : -1);
		}
		return $res;
	}

	/**
	 * Gameback comparison (US sports)
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpGb($a, $b)
	{
		$res = -(($a->cnt_won - $b->cnt_won) + ($b->cnt_lost - $a->cnt_lost));
		return $res;
	}

	/**
	 * Head to Head points comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpH2h($a, $b)
	{
		$teams = $this->_geth2h();
		/** We do not include start points in h2h comparison */
		$res = -($teams[$a->_ptid]->getPoints(false) - $teams[$b->_ptid]->getPoints(false));
		return $res;
	}

	/**
	 * for head to head ranking, we collect game data for current ranking group
	 */
	function _geth2h()
	{
		if (empty($this->_h2h))
		{
			$teams = $this->_h2h_group;

			if (empty($teams))
			{
				return false;
			}

			$ptids = array();

			foreach ($teams as $t)
			{
				$ptids[] = $t->_ptid;
			}

			$this->_h2h = $this->_collect($ptids);
		}

		return $this->_h2h;
	}

	/**
	 * Head to Head score difference comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpH2h_diff($a, $b)
	{
		$teams = $this->_geth2h();
		return $this->_cmpDiff($teams[$a->_ptid], $teams[$b->_ptid]);
	}

	/**
	 * Score difference comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpDiff($a, $b)
	{
		$res = -($a->diff_team_results - $b->diff_team_results);
		return $res;
	}

	/**
	 * Head to Head score for comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpH2h_for($a, $b)
	{
		$teams = $this->_geth2h();
		return $this->_cmpFor($teams[$a->_ptid], $teams[$b->_ptid]);
	}

	/**
	 * Score for comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpFor($a, $b)
	{
		$res = -($a->sum_team1_result - $b->sum_team1_result);
		return $res;
	}

	/**
	 * Head to Head scored away comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpH2h_away($a, $b)
	{
		$teams = $this->_geth2h();
		return $this->_cmpAwayfor($teams[$a->_ptid], $teams[$b->_ptid]);
	}

	/**
	 * Score away comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpAwayfor($a, $b)
	{
		$res = -($a->sum_away_for - $b->sum_away_for);
		return $res;
	}

	/**
	 * Legs diff comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpLegs_diff($a, $b)
	{
		$res = -($a->diff_team_legs - $b->diff_team_legs);
		return $res;
	}

	/**
	 * Legs ratio comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpLegs_ratio($a, $b)
	{
		$res = -($a->legsRatio() - $b->legsRatio());
		if ($res != 0)
		{
			$res = ($res >= 0 ? 1 : -1);
		}
		return $res;
	}

	/**
	 * Legs wins comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpLegs_win($a, $b)
	{
		$res = -($a->sum_team1_legs - $b->sum_team1_legs);
		return $res;
	}

	/**
	 * Total wins comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpWins($a, $b)
	{
		$res = -($a->cnt_won - $b->cnt_won);
		return $res;
	}

	/**
	 * Games played ASC comparison, less games played, higher in rank
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpPlayedasc($a, $b)
	{
		$res = -($this->_cmpPlayed($a, $b));
		return $res;
	}

	/**
	 * Games played comparison, more games played, higher in rank
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpPlayed($a, $b)
	{
	   switch ( trim($this->_order) )
        {
          case 'DESC':
  
        $res = -($a->cnt_matches - $b->cnt_matches);
          break;
          case 'ASC':
$res = -($b->cnt_matches - $a->cnt_matches);

          break;
        }
		
		return $res;
	}

	/**
	 * Points ratio comparison
	 *
	 * @param   JSMRankingTeam a
	 * @param   JSMRankingTeam b
	 *
	 * @return integer
	 */
	function _cmpPoints_ratio($a, $b)
	{
		$res = -($a->pointsRatio() - $b->pointsRatio());
		if ($res != 0)
		{
			$res = ($res >= 0 ? 1 : -1);
		}
		return $res;
	}

	/**
	 * Order teams by their number of overtime victories.
	 * Compares the cnt_wot totals in descending order for use when overtime wins are part of the ranking criteria.
	 *
	 * @param JSMRankingTeamClass $a First team and its overtime-win count.
	 * @param JSMRankingTeamClass $b Second team and its overtime-win count.
	 * @return int Signed number of overtime wins.
	 */
	function _cmpWOT($a, $b)
	{
		$res = -($a->cnt_wot - $b->cnt_wot);
		return $res;
	}

	/**
	 * Order teams by their number of shootout victories.
	 * Compares the cnt_wso totals in descending order for ranking templates that award a shootout-win tie-breaker.
	 *
	 * @param JSMRankingTeamClass $a First team and its shootout-win count.
	 * @param JSMRankingTeamClass $b Second team and its shootout-win count.
	 * @return int Signed number of shootout wins.
	 */
	function _cmpWSO($a, $b)
	{
		$res = -($a->cnt_wso - $b->cnt_wso);
		return $res;
	}
}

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
