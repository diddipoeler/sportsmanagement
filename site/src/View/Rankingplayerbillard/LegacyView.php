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

	
	/** Load billiards match singles, calculate the player ranking and register PDF export assets. */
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


$this->ranking = $billardModel->prepareRankingRows(
    \Diddipoeler\Component\SportsManagement\Site\Service\BillardRankingCalculator::calculate($this->matchsingle)
);
    }
}
