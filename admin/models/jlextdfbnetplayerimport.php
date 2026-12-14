<?php
/**
 * Compatibility entry point for the native administrator jlextdfbnetplayerimport model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextdfbnetplayerimportModel;

if (!class_exists(JlextdfbnetplayerimportModel::class)) {
    require_once dirname(__DIR__) . '/src/Model/JlextdfbnetplayerimportModel.php';
}
if (!class_exists('sportsmanagementModeljlextdfbnetplayerimport', false)) {
    class_alias(JlextdfbnetplayerimportModel::class, 'sportsmanagementModeljlextdfbnetplayerimport');
}
