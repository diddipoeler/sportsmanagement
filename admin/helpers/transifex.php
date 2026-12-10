<?php
/**
 * Compatibility entry point for the native administrator Transifex helper.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

$native = \Diddipoeler\Component\SportsManagement\Administrator\Helper\TransifexHelper::class;
if (!class_exists($native)) {
    require_once dirname(__DIR__) . '/src/Helper/TransifexHelper.php';
}
if (!class_exists('sportsmanagementHelperTransifex', false)) {
    class_alias($native, 'sportsmanagementHelperTransifex');
}
