<?php
/**
 * SportsManagement legacy compatibility bridge.
 *
 * The active Joomla 5/6 implementation lives in admin/src/Model/TeamModel.php.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

require_once __DIR__ . '/../src/Legacy/LegacyModelAliases.php';

\Diddipoeler\Component\SportsManagement\Administrator\Legacy\LegacyModelAliases::loadAdminBridge('TeamModel', 'sportsmanagementModelteam');
