<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage ranking
 * @file       ranking.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking;
use sportsmanagementHelperRoute;
use sportsmanagementModelProject;
use sportsmanagementModelRounds;
use Joomla\CMS\Router\Route;
use Diddipoeler\Component\SportsManagement\Site\Service\SportsManagementSiteApplicationResolver;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Model\RankingModel as NativeRankingModel;

/**
 * sportsmanagementModelRanking
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class RankingLegacyModel extends BaseDatabaseModel
{
	/**
	 * Resolve the Joomla site application for legacy ranking callers.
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

	static $projectid = 0;
	static $round = 0;
	static $rounds = array(0);
	static $part = 0;
	static $type = 0;
	static $last = 0;
	static $from = 0;
	static $to = 0;
	static $divLevel = 0;
	static $currentRanking = array();
	static $paramconfig = array();
	static $previousRanking = array();
	static $homeRank = array();
	static $awayRank = array();
	static $current_round = 0;
	static $viewName = '';
	static $selDivision = 0;
	static $season = 0;
	var $colors = array();
	var $result = array();
	var $pageNav = array();

	/**
	 * sportsmanagementModelRanking::__construct()
	 *
	 * @return
	 */
	function __construct()
	{
		$app = self::siteApplication();

		// JInput object
		$jinput                 = $app->getInput();
		$from                   = 0;
		$to                     = 0;
		self::$projectid        = $jinput->getInt('p', 0);
		self::$paramconfig['p'] = self::$projectid;

		self::$round = $jinput->getInt('r', (int) self::$current_round);
		self::$part  = $jinput->getInt("part", 0);

		self::$from = $jinput->post->getInt('from', 0);
		self::$to   = $jinput->post->getInt('to', (int) self::$round);

		self::$type        = $jinput->post->getInt('type', 0);
		self::$last        = $jinput->getInt('last', 0);
		self::$viewName    = $jinput->getCmd('view', '');
		self::$selDivision = $jinput->getInt('division', 0);

		sportsmanagementModelProject::$cfg_which_database = $jinput->getInt('cfg_which_database', 0);
		self::$season                                     = $jinput->getInt('s', 0);

		sportsmanagementModelProject::$projectid = self::$projectid;

		if (empty(self::$from))
		{
			$from                      = sportsmanagementModelRounds::getFirstRound(self::$projectid, sportsmanagementModelProject::$cfg_which_database);
			self::$from                = $from['id'];
			self::$paramconfig['from'] = self::$from;
		}

		if (empty(self::$to))
		{
			$to                      = sportsmanagementModelRounds::getLastRound(self::$projectid, sportsmanagementModelProject::$cfg_which_database);
			self::$to                = $to['id'];
			self::$paramconfig['to'] = self::$to;
		}
		else
		{
			self::$round = self::$to;
		}

		if (empty(self::$round))
		{
			self::$round                             = sportsmanagementModelProject::getCurrentRound(null, sportsmanagementModelProject::$cfg_which_database);
			self::$current_round                     = self::$round;
			sportsmanagementModelProject::$_round_to = sportsmanagementModelProject::$roundslug;
			self::$paramconfig['r']                  = sportsmanagementModelProject::$roundslug;
		}
		else
		{
			sportsmanagementModelProject::$_round_to = self::$round;
		}

		sportsmanagementModelProject::$_round_from = self::$from;
		parent::__construct();
	}



	/**
	 * sportsmanagementModelRanking::setFinalStanding()
	 *
	 * @param mixed $current_ranking
	 * @param string $project_type
	 * @return void
	 */
	public static function setFinalStanding($current_ranking = array(),$project_type = 'SIMPLE_LEAGUE' )
	{
		if (!class_exists(NativeRankingModel::class)) {
			foreach ([
				JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
				JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
				JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
				JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
				JPATH_SITE . '/components/com_sportsmanagement/src/Model/RankingModel.php',
			] as $nativeFile) {
				if (is_file($nativeFile)) {
					require_once $nativeFile;
				}
			}
		}

		if (!class_exists(NativeRankingModel::class)) {
			throw new \RuntimeException('SportsManagement native Ranking model could not be loaded.', 500);
		}

		$model = new NativeRankingModel();
		$model->setDatabaseSelector((int) self::siteApplication()->getInput()->getInt('cfg_which_database', 0));
		$model->setFinalStanding((array) $current_ranking, (string) $project_type);
	}

	/**
	 * sportsmanagementModelRanking::getPreviousGames()
	 *
	 * @param integer $cfg_which_database
	 * @param string $sports_type_name
	 * @return
	 */
	public static function getPreviousGames($cfg_which_database = 0, $sports_type_name = '')
    {
        if (!class_exists(NativeRankingModel::class)) {
            foreach ([
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/RankingModel.php',
            ] as $nativeFile) {
                if (is_file($nativeFile)) {
                    require_once $nativeFile;
                }
            }
        }

        if (!class_exists(NativeRankingModel::class)) {
            throw new \RuntimeException('SportsManagement native Ranking model could not be loaded.', 500);
        }

        $model = new NativeRankingModel();
        $model->setDatabaseSelector((int) $cfg_which_database);

        if ((int) self::$projectid > 0) {
            $model->setProjectId((int) self::$projectid);
        } else {
            self::$projectid = $model->getProjectId();
        }

        $roundId = (int) self::$round;

        if ($roundId <= 0) {
            $roundId = $model->getCurrentRound();
            self::$round = $roundId;
        }

        return $model->getPreviousGames($roundId);
    }


	/**
	 * sportsmanagementModelRanking::computeRanking()
	 *
	 * @param integer $cfg_which_database
	 * @param integer $s
	 * @param string $sports_type_name
	 * @return
	 */
	public static function computeRanking($cfg_which_database = 0, $s = 0,$sports_type_name='')
	{
		$app   = self::siteApplication();
		$input = $app->getInput();

		$project = sportsmanagementModelProject::getProject($cfg_which_database, __METHOD__);

		if ($project)
		{
			sportsmanagementModelRounds::$_project_id = $project->id;

			$firstRound = sportsmanagementModelRounds::getFirstRound($project->id, $cfg_which_database);
			$lastRound  = sportsmanagementModelRounds::getLastRound($project->id, $cfg_which_database);

			/** Url if no sef link comes along (ranking form) */
			$routeparameter                       = array();
			$routeparameter['cfg_which_database'] = $cfg_which_database;
			$routeparameter['s']                  = $s;
			$routeparameter['p']                  = self::$projectid;
			$url                                  = sportsmanagementHelperRoute::getSportsmanagementRoute('ranking', $routeparameter);

			$tableconfig = sportsmanagementModelProject::getTemplateConfig("ranking", $cfg_which_database, __METHOD__);

			self::$round = (self::$round == 0 || self::$round == '') ? sportsmanagementModelProject::getCurrentRound(__METHOD__ . ' ' . self::$viewName, $cfg_which_database) : self::$round;

			self::$rounds = sportsmanagementModelProject::getRounds($cfg_which_database);

			if (self::$part == 1)
			{
				self::$from = $firstRound['id'];
                if ( !array_key_exists(intval(count(self::$rounds) / 2) - 1, self::$rounds) ) {
                    self::$to = 0;
                }
                else
                {
				self::$to = self::$rounds[intval(count(self::$rounds) / 2) ]->id;
                }
			}
			elseif (self::$part == 2)
			{
			 if ( !array_key_exists(intval(count(self::$rounds) / 2), self::$rounds) ) {
                    self::$from = 0;
                }
                else
                {
                self::$from = self::$rounds[intval(count(self::$rounds) / 2) -1]->id;
                }

				self::$to   = $lastRound['id'];
			}
			else
			{
				self::$from = $input->getInt('from', $firstRound['id']);
				self::$to   = $input->getInt('to', self::$round, $lastRound['id']);
			}

			if (self::$part > 0)
			{
				$url .= '&amp;part=' . self::$part;
			}
			elseif (self::$from != 1 || self::$to != self::$round)
			{
				$url .= '&amp;from=' . self::$from . '&amp;to=' . self::$to;
			}

			self::$type = $input->getInt('type', 0);

			if (self::$type > 0)
			{
				$url .= '&amp;type=' . self::$type;
			}

			self::$divLevel = 0;

			/** For sub division ranking tables */
			if ($project->project_type == 'DIVISIONS_LEAGUE')
			{
				$selDivision    = $input->getInt('division', 0);
				self::$divLevel = $input->getInt('divLevel', $tableconfig['default_division_view']);

				if ($selDivision > 0)
				{
					$url       .= '&amp;division=' . $selDivision;
					$divisions = array($selDivision);
				}
				else
				{
					/** Check if division level view is allowed. if not, replace with default */
					if ((self::$divLevel == 0 && $tableconfig['show_project_table'] == 0)
						|| (self::$divLevel == 1 && $tableconfig['show_level1_table'] == 0)
						|| (self::$divLevel == 2 && $tableconfig['show_level2_table'] == 0)
					)
					{
						self::$divLevel = $tableconfig['default_division_view'];
					}

					$url .= '&amp;divLevel=' . self::$divLevel;

					if (self::$divLevel)
					{
						$divisions = sportsmanagementModelProject::getDivisionsId(self::$divLevel, $cfg_which_database);
					}
					else
					{
						$divisions = array(0);
					}
				}
			}
			else
			{
				$divisions = array(0); // Project
			}

			$selectedvalue = 0;

			$last = $input->getInt('last', 0);

			if ($last > 0)
			{
				$url .= '&amp;last=' . $last;
			}

			if ($input->getInt('sef', 0) == 1)
			{
				$app->redirect(Route::_($url));
			}

			/** create ranking object */
			$ranking = JSMRanking::getInstance($project, $cfg_which_database);
			$ranking->setProjectId(self::$projectid, $cfg_which_database);

			foreach ($divisions as $division)
			{
				/** Away rank */
				if (self::$type == 2)
				{
					self::$currentRanking[$division] = $ranking->getRankingAway(self::$from, self::$to, $division, $cfg_which_database,$sports_type_name);
				}
				/** Home rank */
				elseif (self::$type == 1)
				{
					self::$currentRanking[$division] = $ranking->getRankingHome(self::$from, self::$to, $division, $cfg_which_database,$sports_type_name);
				}
				/** Total rank */
				else
				{
					self::$currentRanking[$division] = $ranking->getRanking(self::$from, self::$to, $division, $cfg_which_database,$sports_type_name);
					self::$homeRank[$division]       = $ranking->getRankingHome(self::$from, self::$to, $division, $cfg_which_database,$sports_type_name);
					self::$awayRank[$division]       = $ranking->getRankingAway(self::$from, self::$to, $division, $cfg_which_database,$sports_type_name);
				}


				if ( $division && !self::$currentRanking[$division] )
				{
					//echo 'gruppentabelle ist leer <br>';
					//self::$currentRanking[$division] = self::getProjectTeamsDivision($division);
				}

				self::_sortRanking(self::$currentRanking[$division]);

				if (empty(self::$from))
				{
					$from       = sportsmanagementModelRounds::getFirstRound(self::$projectid, sportsmanagementModelProject::$cfg_which_database);
					self::$from = $from['id'];
				}

				if (empty(self::$to))
				{
					self::$to = sportsmanagementModelProject::getCurrentRound(null, sportsmanagementModelProject::$cfg_which_database);
				}

				/** Previous rank */
				if ($tableconfig['last_ranking'])
				{
					if (self::$to == 1 || (self::$to == self::$from))
					{
						self::$previousRanking[$division] = &self::$currentRanking[$division];
					}
					else
					{
						/** Away rank */
						if (self::$type == 2)
						{
							self::$previousRanking[$division] = $ranking->getRankingAway(self::$from, self::_getPreviousRoundId(self::$to, $cfg_which_database), $division, $cfg_which_database, $sports_type_name);
						}
						/** Home rank */
						elseif (self::$type == 1)
						{
							self::$previousRanking[$division] = $ranking->getRankingHome(self::$from, self::_getPreviousRoundId(self::$to, $cfg_which_database), $division, $cfg_which_database, $sports_type_name);
						}
						/** Total rank */
						else
						{
							self::$previousRanking[$division] = $ranking->getRanking(self::$from, self::_getPreviousRoundId(self::$to, $cfg_which_database), $division, $cfg_which_database, $sports_type_name);
						}

						self::_sortRanking(self::$previousRanking[$division]);
					}
				}
			}

			self::$current_round = self::$round;
		}

		return;
	}

	/**
	 * sportsmanagementModelRanking::_sortRanking()
	 *
	 * @param   mixed  $ranking
	 *
	 * @return
	 */
	public static function _sortRanking(&$ranking)
	{
		$app       = self::siteApplication();
		$jinput    = $app->getInput();
		$order     = $jinput->getCmd('order', '');
		$order_dir = strtoupper($jinput->getCmd('dir', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';


		switch ($order)
		{
			case 'played':
				uasort($ranking, array(__CLASS__, "playedCmp"));
				break;
			case 'name':
				uasort($ranking, array(__CLASS__, "teamNameCmp"));
				break;
			case 'rank':
				break;
			case 'won':
				uasort($ranking, array(__CLASS__, "wonCmp"));
				break;
			case 'draw':
				uasort($ranking, array(__CLASS__, "drawCmp"));
				break;
			case 'loss':
				uasort($ranking, array(__CLASS__, "lossCmp"));
				break;
			case 'wot':
				uasort($ranking, array(__CLASS__, "wotCmp"));
				break;
			case 'wso':
				uasort($ranking, array(__CLASS__, "wsoCmp"));
				break;
			case 'lot':
				uasort($ranking, array(__CLASS__, "lotCmp"));
				break;
			case 'lso':
				uasort($ranking, array(__CLASS__, "lsoCmp"));
				break;
			case 'winpct':
				uasort($ranking, array(__CLASS__, "winpctCmp"));
				break;
			case 'quot':
				uasort($ranking, array(__CLASS__, "quotCmp"));
				break;
			case 'goalsp':
				uasort($ranking, array(__CLASS__, "goalspCmp"));
				break;
			case 'goalsfor':
				uasort($ranking, array(__CLASS__, "goalsforCmp"));
				break;
			case 'goalsagainst':
				uasort($ranking, array(__CLASS__, "goalsagainstCmp"));
				break;
			case 'legsdiff':
				uasort($ranking, array(__CLASS__, "legsdiffCmp"));
				break;
			case 'legsratio':
				uasort($ranking, array(__CLASS__, "legsratioCmp"));
				break;
			case 'diff':
				uasort($ranking, array(__CLASS__, "diffCmp"));
				break;
			case 'points':
				uasort($ranking, array(__CLASS__, "pointsCmp"));
				break;

			case 'penaltypoints':
				uasort($ranking, array(__CLASS__, "penaltypointsCmp"));
				break;

			case 'start':
				uasort($ranking, array(__CLASS__, "startCmp"));
				break;
			case 'bonus':
				uasort($ranking, array(__CLASS__, "bonusCmp"));
				break;
			case 'negpoints':
				uasort($ranking, array(__CLASS__, "negpointsCmp"));
				break;
			case 'pointsratio':
				uasort($ranking, array(__CLASS__, "pointsratioCmp"));
				break;

			default:
				if (method_exists(__CLASS__, $order . 'Cmp'))
				{
					uasort($ranking, array(__CLASS__, $order . 'Cmp'));
				}
				break;
		}

		if ($order_dir == 'DESC')
		{
			$ranking = array_reverse($ranking, true);
		}

		return true;
	}

	/**
	 * sportsmanagementModelRanking::_getPreviousRoundId()
	 *
	 * @param   mixed  $round_id
	 *
	 * @return
	 */
	public static function _getPreviousRoundId($round_id, $cfg_which_database = 0)
    {
        if (!class_exists(NativeRankingModel::class)) {
            foreach ([
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/RankingModel.php',
            ] as $nativeFile) {
                if (is_file($nativeFile)) {
                    require_once $nativeFile;
                }
            }
        }

        if (!class_exists(NativeRankingModel::class)) {
            throw new \RuntimeException('SportsManagement native Ranking model could not be loaded.', 500);
        }

        $model = new NativeRankingModel();
        $model->setDatabaseSelector((int) $cfg_which_database);

        if ((int) self::$projectid > 0) {
            $model->setProjectId((int) self::$projectid);
        } else {
            self::$projectid = $model->getProjectId();
        }

        return $model->getPreviousRoundId((int) $round_id);
    }

	/**
	 * sportsmanagementModelRanking::limitText()
	 *
	 * @param   mixed  $text
	 * @param   mixed  $wordcount
	 *
	 * @return
	 */
	function limitText($text, $wordcount)
	{
		if (!$wordcount)
		{
			return $text;
		}

		$texts = explode(' ', $text);
		$count = count($texts);

		if ($count > $wordcount)
		{
			$texts = array_slice($texts, 0, $wordcount);
			$text  = implode(' ', $texts);
			$text  .= '...';
		}

		return $text;
	}

	/**
	 * ***********************************
	 * Compare functions for ordering     *
	 **************************************/

	/**
	 * sportsmanagementModelRanking::getRssFeeds()
	 *
	 * @param   mixed  $rssfeedlink
	 * @param   mixed  $rssitems
	 *
	 * @return
	 */
	public function getRssFeeds($rssfeedlink, $rssitems)
    {
        if (!class_exists(NativeRankingModel::class)) {
            foreach ([
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementDatabaseResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Service/SportsManagementSiteApplicationResolver.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/SportsManagementProjectModel.php',
                JPATH_SITE . '/components/com_sportsmanagement/src/Model/RankingModel.php',
            ] as $nativeFile) {
                if (is_file($nativeFile)) {
                    require_once $nativeFile;
                }
            }
        }

        if (!class_exists(NativeRankingModel::class)) {
            throw new \RuntimeException('SportsManagement native Ranking model could not be loaded.', 500);
        }

        $feeds = (new NativeRankingModel())->getRssFeeds(
            (string) $rssfeedlink,
            max(0, (int) $rssitems)
        );

        return $feeds[0] ?? [];
    }

	/**
	 * sportsmanagementModelRanking::playedCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function playedCmp(&$a, &$b)
	{
		$res = $a->cnt_matches - $b->cnt_matches;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::teamNameCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function teamNameCmp(&$a, &$b)
	{
		return strcasecmp($a->_name, $b->_name);
	}

	/**
	 * sportsmanagementModelRanking::wonCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function wonCmp(&$a, &$b)
	{
		$res = $a->cnt_won - $b->cnt_won;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::drawCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function drawCmp(&$a, &$b)
	{
		$res = ($a->cnt_draw - $b->cnt_draw);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::lossCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function lossCmp(&$a, &$b)
	{
		$res = ($a->cnt_lost - $b->cnt_lost);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::wotCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function wotCmp(&$a, &$b)
	{
		$res = $a->cnt_wot - $b->cnt_wot;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::wsoCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function wsoCmp(&$a, &$b)
	{
		$res = $a->cnt_wso - $b->cnt_wso;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::lotCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function lotCmp(&$a, &$b)
	{
		$res = $a->cnt_lot - $b->cnt_lot;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::lsoCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function lsoCmp(&$a, &$b)
	{
		$res = $a->cnt_lso - $b->cnt_lso;
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::winpctCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function winpctCmp(&$a, &$b)
	{
		$matchesA = $a->cnt_won + $a->cnt_lost + $a->cnt_draw;
		$matchesB = $b->cnt_won + $b->cnt_lost + $b->cnt_draw;
		$pct_a = $matchesA > 0 ? $a->cnt_won / $matchesA : 0;
		$pct_b = $matchesB > 0 ? $b->cnt_won / $matchesB : 0;
		$res   = ($pct_a < $pct_b);

		return $res;
	}

	/**
	 * sportsmanagementModelRanking::quotCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function quotCmp(&$a, &$b)
	{
		$matchesA = $a->cnt_won + $a->cnt_lost + $a->cnt_draw;
		$matchesB = $b->cnt_won + $b->cnt_lost + $b->cnt_draw;
		$pct_a = $matchesA > 0 ? $a->cnt_won / $matchesA : 0;
		$pct_b = $matchesB > 0 ? $b->cnt_won / $matchesB : 0;
		$res   = ($pct_a < $pct_b);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::goalspCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function goalspCmp(&$a, &$b)
	{
		$res = ($a->sum_team1_result - $b->sum_team1_result);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::goalsforCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function goalsforCmp(&$a, &$b)
	{
		$res = ($a->sum_team1_result - $b->sum_team1_result);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::goalsagainstCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function goalsagainstCmp(&$a, &$b)
	{
		$res = ($a->sum_team2_result - $b->sum_team2_result);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::legsdiffCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function legsdiffCmp(&$a, &$b)
	{
		$res = ($a->diff_team_legs - $b->diff_team_legs);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::legsratioCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function legsratioCmp(&$a, &$b)
	{
		$res = ($a->legsRatio - $b->legsRatio);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::diffCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function diffCmp(&$a, &$b)
	{
		$res = ($a->diff_team_results - $b->diff_team_results);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::pointsCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function pointsCmp(&$a, &$b)
	{
		$res = ($a->getPoints() - $b->getPoints());
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::startCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function startCmp(&$a, &$b)
	{
	$res = ($a->team->start_points * $b->team->start_points);
	return $res;
	}

	/**
	 * sportsmanagementModelRanking::bonusCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function bonusCmp(&$a, &$b)
	{
		$res = ($a->bonus_points - $b->bonus_points);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::penaltypointsCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function penaltypointsCmp(&$a, &$b)
	{
		$res = ($a->penalty_points - $b->penalty_points);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::negpointsCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function negpointsCmp(&$a, &$b)
	{
		$res = ($a->neg_points - $b->neg_points);
		return $res;
	}

	/**
	 * sportsmanagementModelRanking::pointsratioCmp()
	 *
	 * @param   mixed  $a
	 * @param   mixed  $b
	 *
	 * @return
	 */
	public static function pointsratioCmp(&$a, &$b)
	{
		$res = ($a->pointsRatio - $b->pointsRatio);
		return $res;
	}

}
