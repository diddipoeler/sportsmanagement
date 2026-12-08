<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage rankingplayerbillard
 * @file       view.html.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 * https://github.com/simonbengtsson/jsPDF-AutoTable?tab=readme-ov-file
 * https://github.com/parallax/jsPDF
 *
 * https://github.com/simonbengtsson/jsPDF-AutoTable
 * 
 * 
 * https://stackoverflow.com/questions/58427634/php-html-table-as-excel-xls-file
 * 
 * excel
 * https://cdnjs.com/libraries/xlsx
 */
\defined('_JEXEC') or die;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;
use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Form\Form;

/**
 * sportsmanagementViewMatchReport
 *
 * @package
 * @author
 * @copyright diddi
 * @version   2014
 * @access    public
 */
class sportsmanagementViewrankingplayerbillard extends sportsmanagementView
{

	
	public function init()
	{
if ($this->document instanceof HtmlDocument)
{
$assets = $this->document->getWebAssetManager();
$assets->registerAndUseScript(
    'com_sportsmanagement.rankingplayerbillard.jspdf',
    'https://unpkg.com/jspdf@2.5.2/dist/jspdf.umd.min.js'
);
$assets->registerAndUseScript(
    'com_sportsmanagement.rankingplayerbillard.autotable',
    'https://unpkg.com/jspdf-autotable@3.8.3/dist/jspdf.plugin.autotable.js',
    [],
    [],
    ['com_sportsmanagement.rankingplayerbillard.jspdf']
);
$assets->registerAndUseScript(
    'com_sportsmanagement.rankingplayerbillard.html2canvas',
    'https://html2canvas.hertzen.com/dist/html2canvas.min.js'
);
}
		
// echo '<pre>'.print_r($this->jinput->getInt('p', 0),true).'</pre>';
$this->ranking = array();
      
$billardModel = new \Diddipoeler\Component\SportsManagement\Site\Model\RankingplayerbillardModel();
$billardModel->setProjectId($this->jinput->getInt('p', 0));
$billardModel->setDatabaseSelector($this->jinput->getInt('cfg_which_database', 0));
$this->matchsingle = $billardModel->getMatchSingles();
// echo '<pre>'.print_r($this->matchsingle,true).'</pre>';

$this->rounds = $billardModel->getRounds('ASC', false);
// echo '<pre>'.print_r($this->rounds,true).'</pre>';


$this->ranking = \Diddipoeler\Component\SportsManagement\Site\Service\BillardRankingCalculator::calculate((array) $this->matchsingle);

        // Resolve presentation data before rendering; reuse team lookups.
        $teamNames = [];
        foreach ($this->ranking as &$row) {
            $playerId = (int) $row['teamplayerid'];
            $teamId = (int) $row['projectteamid'];
            $row['playerinfo'] = $playerId > 0 && !empty($this->project->id)
                ? sportsmanagementModelPlayer::getTeamPlayer($this->project->id, 0, $playerId)
                : [];
            if (!array_key_exists($teamId, $teamNames)) {
                $teamNames[$teamId] = $teamId > 0
                    ? sportsmanagementModelProject::getTeaminfo($teamId, 0)
                    : null;
            }
            $row['teaminfo'] = $teamNames[$teamId];
        }
        unset($row);
    }
}
