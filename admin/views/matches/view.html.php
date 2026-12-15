<?php
/**
 * Legacy Joomla 5/6 matches administrator view.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
/** Legacy compatibility bridge for the native administrator matches view. */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../../src/Legacy/LegacyAdministratorViewAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorViewAliases::load('Matches', 'sportsmanagementViewMatches');
