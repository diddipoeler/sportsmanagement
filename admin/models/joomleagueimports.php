<?php
/**
 * Compatibility entry point for the namespaced JoomLeague conversion engine.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\JoomLeagueConversionEngine;

if (!class_exists(JoomLeagueConversionEngine::class)) {
    require_once dirname(__DIR__) . '/src/Service/JoomLeagueConversionEngine.php';
}
if (!class_exists('sportsmanagementModeljoomleagueimports', false)) {
    class_alias(JoomLeagueConversionEngine::class, 'sportsmanagementModeljoomleagueimports');
}
