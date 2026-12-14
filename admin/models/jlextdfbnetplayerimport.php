<?php
/**
 * Compatibility entry point for the native administrator jlextdfbnetplayerimport model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacyModelAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyModelAliases::loadNativeBridge('JlextdfbnetplayerimportModel', 'sportsmanagementModeljlextdfbnetplayerimport');
