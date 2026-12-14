<?php
/**
 * Compatibility entry point for the native administrator jlextdbbimport model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextdbbimportModel;

if (!class_exists(JlextdbbimportModel::class)) {
    require_once dirname(__DIR__) . '/src/Model/JlextdbbimportModel.php';
}
if (!class_exists('sportsmanagementModeljlextdbbimport', false)) {
    class_alias(JlextdbbimportModel::class, 'sportsmanagementModeljlextdbbimport');
}
