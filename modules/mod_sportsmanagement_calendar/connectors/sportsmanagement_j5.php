<?php
/**
 * Legacy calendar connector entry point; runtime implementation lives in src.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\CalendarConnectorLoader;
use Diddipoeler\Module\SportsManagementCalendar\Site\Connector\SportsmanagementConnector;

if (!class_exists(CalendarConnectorLoader::class)) {
    require_once dirname(__DIR__) . '/src/Connector/CalendarConnectorLoader.php';
}

CalendarConnectorLoader::load(SportsmanagementConnector::class);
