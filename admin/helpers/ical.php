<?php
/**
 * File-level attribution and license; original notices are preserved below.
 *
 * @version    1.0
 * @author    Roman Ožana (Cz)
 * @copyright    Roman Ožana (Cz)
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

if (!class_exists('ical', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\IcalParser::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Calendar/IcalParser.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\IcalParser::class, 'ical');
}
