<?php
/**
 * Compatibility entry point for the native administrator jlextsisimport model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextsisimportModel;

if (!class_exists(JlextsisimportModel::class)) {
    require_once dirname(__DIR__) . '/src/Model/JlextsisimportModel.php';
}
if (!class_exists('sportsmanagementModeljlextsisimport', false)) {
    class_alias(JlextsisimportModel::class, 'sportsmanagementModeljlextsisimport');
}
