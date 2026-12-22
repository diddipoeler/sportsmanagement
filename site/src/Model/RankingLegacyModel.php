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

use Diddipoeler\Component\SportsManagement\Site\Service\SiteModelFactory;
use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking;
use Diddipoeler\Component\SportsManagement\Site\Helper\RouteHelper;
use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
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

		sportsmanagementModelProject::$cfg_which_database = SiteModelFactory::requestDatabaseMode($app);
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
		$model = SiteModelFactory::create(self::siteApplication(), NativeRankingModel::class);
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
        $model = SiteModelFactory::create(self::siteApplication(), NativeRankingModel::class, (int) $cfg_which_database);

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
			$url                                  = RouteHelper::getSportsmanagementRoute('ranking', $routeparameter);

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
        if (!is_array($ranking)) {
            return false;
        }

        $app = self::siteApplication();
        $jinput = $app->getInput();
        $order = $jinput->getCmd('order', '');
        $direction = strtoupper($jinput->getCmd('dir', 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
        $ranking = RankingPresentationHelper::sortLegacy($ranking, $order, $direction);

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
        $model = SiteModelFactory::create(self::siteApplication(), NativeRankingModel::class, (int) $cfg_which_database);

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
        $model = SiteModelFactory::create(self::siteApplication(), NativeRankingModel::class);
        $feeds = $model->getRssFeeds(
            (string) $rssfeedlink,
            max(0, (int) $rssitems)
        );

        return $feeds[0] ?? [];
    }

	/**
	 * Compare two ranking rows using the native played statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function playedCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'played');
    }

	/**
	 * Compare two ranking rows using the native teamName statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function teamNameCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'name');
    }

	/**
	 * Compare two ranking rows using the native won statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function wonCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'won');
    }

	/**
	 * Compare two ranking rows using the native draw statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function drawCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'draw');
    }

	/**
	 * Compare two ranking rows using the native loss statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function lossCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'loss');
    }

	/**
	 * Compare two ranking rows using the native wot statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function wotCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'wot');
    }

	/**
	 * Compare two ranking rows using the native wso statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function wsoCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'wso');
    }

	/**
	 * Compare two ranking rows using the native lot statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function lotCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'lot');
    }

	/**
	 * Compare two ranking rows using the native lso statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function lsoCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'lso');
    }

	/**
	 * Compare two ranking rows using the native winpct statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function winpctCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'winpct');
    }

	/**
	 * Compare two ranking rows using the native quot statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function quotCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'quot');
    }

	/**
	 * Compare two ranking rows using the native goalsp statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function goalspCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'goalsp');
    }

	/**
	 * Compare two ranking rows using the native goalsfor statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function goalsforCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'goalsfor');
    }

	/**
	 * Compare two ranking rows using the native goalsagainst statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function goalsagainstCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'goalsagainst');
    }

	/**
	 * Compare two ranking rows using the native legsdiff statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function legsdiffCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'legsdiff');
    }

	/**
	 * Compare two ranking rows using the native legsratio statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function legsratioCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'legsratio');
    }

	/**
	 * Compare two ranking rows using the native diff statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function diffCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'diff');
    }

	/**
	 * Compare two ranking rows using the native points statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function pointsCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'points');
    }

	/**
	 * Compare two ranking rows using the native start statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function startCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'start');
    }

	/**
	 * Compare two ranking rows using the native bonus statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function bonusCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'bonus');
    }

	/**
	 * Compare two ranking rows using the native penaltypoints statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function penaltypointsCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'penaltypoints');
    }

	/**
	 * Compare two ranking rows using the native negpoints statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function negpointsCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'negpoints');
    }

	/**
	 * Compare two ranking rows using the native pointsratio statistic comparator.
	 * @param mixed $a First ranking row.
	 * @param mixed $b Second ranking row.
	 * @return int Three-way comparison result.
	 */
	public static function pointsratioCmp($a, $b): int
    {
        return RankingPresentationHelper::compareLegacy($a, $b, 'pointsratio');
    }

}
