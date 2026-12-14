<?php
/**
 * Compatibility entry point for the native administrator jlextprofleagimport model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextprofleagimportModel;

if (!class_exists(JlextprofleagimportModel::class)) {
    require_once dirname(__DIR__) . '/src/Model/JlextprofleagimportModel.php';
}
if (!class_exists('sportsmanagementModeljlextprofleagimport', false)) {
    class_alias(JlextprofleagimportModel::class, 'sportsmanagementModeljlextprofleagimport');
}
