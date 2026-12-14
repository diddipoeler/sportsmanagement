<?php
/**
 * Legacy compatibility bridge for the native Joomla 5/6 administrator Jlextindividualsportes controller.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacyControllerAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyControllerAliases::loadAdminBridge('JlextindividualsportesController', 'sportsmanagementControllerjlextindividualsportes');
