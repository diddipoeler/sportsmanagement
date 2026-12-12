<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage models
 * @file       jlxmlexports.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Model\JlxmlexportsModel;

if (!class_exists(JlxmlexportsModel::class)) {
    require_once __DIR__ . '/../src/Model/XmlExportModelTrait.php';
    require_once __DIR__ . '/../src/Model/JlxmlexportsModel.php';
}

if (!class_exists('sportsmanagementModelJLXMLExports', false)) {
    class_alias(JlxmlexportsModel::class, 'sportsmanagementModelJLXMLExports');
}
