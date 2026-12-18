<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @copyright  Copyright (C) diddipoeler
  * @version    2.1.20
 * @author    Jonathan Goode <https://github.com/u01jmg3>
 * @license    https://opensource.org/licenses/mit-license.php MIT License
 */

\defined('_JEXEC') or die;

require_once __DIR__ . '/Event.php';
if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\CalendarEvent::class, false)) {
    require_once dirname(__DIR__) . '/src/Legacy/Calendar/CalendarEvent.php';
}

if (!class_exists('icaljsm', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\IcalRecurrenceParser::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Calendar/IcalRecurrenceParser.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\IcalRecurrenceParser::class, 'icaljsm');
}
