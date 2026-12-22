<?php
/**
 *
 * SportsManagement ein Programm zur Verwaltung für Sportarten
 *
 * @version    5.6.0
 * @package    Sportsmanagement
 * @subpackage statistics
 * @file       winpergame.php
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

// Compatibility entry point; calculations now live in the component namespace.
require_once __DIR__ . '/base.php';
if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Statistic\WinPerGameStatistic::class, false)) {
    require_once dirname(__DIR__) . '/src/Statistic/WinPerGameStatistic.php';
}
if (!class_exists('SMStatisticWinpergame', false)) {
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Statistic\WinPerGameStatistic::class, 'SMStatisticWinpergame');
}
