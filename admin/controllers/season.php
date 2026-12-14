<?php
/**
 * SportsManagement legacy compatibility bridge for the native Joomla 5/6 Season controller.
 *
 * The active implementation lives in admin/src/Controller/SeasonController.php.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacyControllerAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyControllerAliases::loadFormBridge('SeasonController', 'sportsmanagementControllerseason');
