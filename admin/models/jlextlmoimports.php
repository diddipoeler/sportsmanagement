<?php
/**
 * Compatibility entry point for the native administrator jlextlmoimports model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlextlmoimportsModel;

if (!class_exists(JlextlmoimportsModel::class)) {
    require_once dirname(__DIR__) . '/src/Model/JlextlmoimportsModel.php';
}
if (!class_exists('sportsmanagementModeljlextlmoimports', false)) {
    class_alias(JlextlmoimportsModel::class, 'sportsmanagementModeljlextlmoimports');
}
