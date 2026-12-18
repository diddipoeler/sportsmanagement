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

require_once __DIR__ . '/../../src/Legacy/LegacySiteViewAliases.php';

\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases::load('Rankingplayerbillard', 'Html', 'sportsmanagementViewRankingplayerbillard');
