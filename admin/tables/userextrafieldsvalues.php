<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 Userextrafieldsvalues table.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once JPATH_ADMINISTRATOR . '/components/com_sportsmanagement/src/Legacy/LegacyTableAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyTableAliases::loadBridge('UserextrafieldsvaluesTable', 'sportsmanagementTableuserextrafieldsvalues');
