<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 SportsManagement administrator list view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) 2013-2026 Fussball in Europa
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../../src/Legacy/LegacyAdministratorViewAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorViewAliases::load('Sportsmanagements', 'sportsmanagementViewsportsmanagements');
