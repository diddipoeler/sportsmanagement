<?php
/**
 * SportsManagement score sheet compatibility bootstrap for Joomla 5/6.
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       scoresheet.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@arcor.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\ScoresheetDependencyService;

if (!class_exists(ScoresheetDependencyService::class)) {
    require_once dirname(__DIR__) . '/src/Service/ScoresheetDependencyService.php';
}

ScoresheetDependencyService::load();
