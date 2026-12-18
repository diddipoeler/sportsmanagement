<?php
/**
 * Porter-Berger round-robin schedule helper used by SportsManagement.
 *
 * Original work Copyright (c) Nicholas Mossor Rathmann
 * <nicholas.rathmann@gmail.com> 2008. All Rights Reserved.
 * Modified by julien.vonthron@gmail.com and gladiator.sp@gmail.com.
 *
 * @version    4.24.00
 * @author     Nicholas Mossor Rathmann, Julien Vonthron, gladiator.sp@gmail.com
 * @copyright  Copyright (c) 2008 Nicholas Mossor Rathmann and contributors
 * @license    GNU General Public License version 3 or later
 */

\defined('_JEXEC') or die;

if (!class_exists('RRobin', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Scheduling\RRobin::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Scheduling/RRobin.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Scheduling\RRobin::class, 'RRobin');
}
