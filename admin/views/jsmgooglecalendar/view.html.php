<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

/** Legacy compatibility bridge for the native Joomla 5/6 Google Calendar landing view. */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../../src/Legacy/LegacyAdministratorViewAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyAdministratorViewAliases::load('Jsmgooglecalendar', 'sportsmanagementViewjsmgooglecalendar');
