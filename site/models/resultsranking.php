<?php
/**
 * SportsManagement legacy compatibility bridge for the native Resultsranking model.
 *
 * The active Joomla 5/6 implementation lives in site/src/Model/ResultsrankingModel.php.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacySiteModelAliases.php';

\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::load('resultsranking');
