<?php
/**
 * SportsManagement prediction routing compatibility helper for Joomla 5/6.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       predictionroute.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\PredictionRouteCompatibilityHelper;

if (!class_exists(PredictionRouteCompatibilityHelper::class)) {
    require_once dirname(__DIR__) . '/src/Helper/PredictionRouteCompatibilityHelper.php';
}

if (!class_exists('JSMPredictionHelperRoute', false)) {
    class_alias(PredictionRouteCompatibilityHelper::class, 'JSMPredictionHelperRoute');
}
