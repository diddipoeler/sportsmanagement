<?php
/**
 * Render optional project information immediately after the combined ranking.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

// This menu option defaults to enabled for existing RankingMatrix menu items.
$projectInfoEnabled = (int) $this->params->get('show_projectinfo', 1) === 1;
$projectInfoHeading = true;
require dirname(__DIR__) . '/ranking/default_projectinfo.php';
