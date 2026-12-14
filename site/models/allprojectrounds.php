<?php
/**
 * SportsManagement legacy compatibility bridge for the native Allprojectrounds model.
 *
 * The active Joomla 5/6 implementation lives in site/src/Model/AllprojectroundsModel.php.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacySiteModelAliases.php';

\Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::load('allprojectrounds');
