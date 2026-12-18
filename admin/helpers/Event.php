<?php
/**
 * SportsManagement calendar event value object for Joomla 5/6.
 *
 * @version    5.6.0
 * @author     diddipoeler, stony, svdoldie und donclumsy (diddipoeler@gmx.de)
 * @copyright  Copyright: © 2013-2023 Fussball in Europa http://fussballineuropa.de/ All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

if (!class_exists('Event', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\CalendarEvent::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Calendar/CalendarEvent.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Administrator\Legacy\Calendar\CalendarEvent::class, 'Event');
}
