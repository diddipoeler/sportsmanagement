<?php
/**
 * Round-robin tournament helper bundled with SportsManagement.
 *
 * @version    0.21
 * @package    Sportsmanagement
 * @subpackage helpers
 * @file       class.roundrobin.php
 * @author     Felix Stiehler
 * @copyright  Copyright (c) 2009 Felix Stiehler
 * @license    MIT License; see the original notice below
 */

\defined('_JEXEC') or die;

if (!class_exists('roundrobin', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Scheduling\RoundRobin::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Scheduling/RoundRobin.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Scheduling\RoundRobin::class, 'roundrobin');
}
