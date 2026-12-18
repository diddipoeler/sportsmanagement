<?php
/**
 * SportsManagement ein Programm zur Verwaltung für alle Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage ranking
 * @file       view.pdf.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@arcor.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../../src/Legacy/LegacySiteViewAliases.php';

\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteViewAliases::load('Ranking', 'Pdf', 'sportsmanagementViewRanking');
