<?php
/**
 * Namespaced compatibility library for Joomla 5 and 6.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Table\SportsManagementTable;

if (!class_exists(SportsManagementTable::class)) {
    require_once dirname(__DIR__) . '/Table/SportsManagementTable.php';
}

class TableCompatibility extends SportsManagementTable
{
}
