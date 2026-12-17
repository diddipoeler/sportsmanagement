<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage scoresheet
 * @file       view.html.php
 * @author     ortwin20000, diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetDataService;
/**
 * sportsmanagementViewScoresheet
 *
 * @package
 * @author    Dieter Plöger
 * @copyright 2018
 * @version   $Id$
 * @access    public
 */
class sportsmanagementViewScoresheet extends sportsmanagementView
{

	/**
	 * sportsmanagementViewTeamPlan::init()
	 *
	 * @return void
	 */
	function init()
	{
		
		$this->match = $this->model->getMatch($this->jinput->getInt('mid', 0), $this->jinput->getInt('cfg_which_database', 0));
		if (empty($this->match[0]) || !is_object($this->match[0])) {
			throw new \RuntimeException(Text::_('JGLOBAL_NO_MATCHING_RESULTS'), 404);
		}
		$this->teamplayer1 = $this->model->getTeamPlayer($this->match[0]->team1_id, $this->match[0]->season_id, $this->jinput->getInt('cfg_which_database', 0));
		$this->teamplayer2 = $this->model->getTeamPlayer($this->match[0]->team2_id, $this->match[0]->season_id, $this->jinput->getInt('cfg_which_database', 0));
		$this->teamplayer1 = is_array($this->teamplayer1) ? $this->teamplayer1 : [];
		$this->teamplayer2 = is_array($this->teamplayer2) ? $this->teamplayer2 : [];
		$data = ScoresheetDataService::prepare($this->match[0], $this->teamplayer1, $this->teamplayer2);
		$fields = $data['fields'];
		$template = JPATH_ROOT . '/media/com_sportsmanagement/scoresheet/' . $data['template'];
		if (!is_file($template) || !is_readable($template)) {
			throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'), 500);
		}
		$pdf = new FPDM($template);

		$pdf->Load($fields, true); // Second parameter: false if field values are in ISO-8859-1, true if UTF-8
		$pdf->Merge();
		if (ob_get_level() > 0) {
			ob_end_clean();
		}
		$pdf->Output();
	}
}
