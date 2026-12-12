<?php
/**
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       joomleagueimport.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;
use Diddipoeler\Component\SportsManagement\Administrator\Model\JoomleagueimportModel;

if (!class_exists(JoomleagueimportModel::class)) {
    require_once __DIR__ . '/../src/Service/SportsManagementAdministratorApplicationResolver.php';
    require_once __DIR__ . '/../src/Model/JoomleagueimportModel.php';
}

if (!class_exists('sportsmanagementModeljoomleagueimport', false)) {
    class_alias(JoomleagueimportModel::class, 'sportsmanagementModeljoomleagueimport');
}
