<?php
/**
 * Einstieg für Joomlas com_ajax.
 *
 * NÖ Faustballverband: com_ajax leitet den Klassennamen aus dem Modulnamen ab
 * (module=sportsmanagement_calendar -> SportsmanagementCalendarHelper). Ohne diese
 * Klasse antwortet der Monatswechsel im Kalender mit HTTP 404.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Module\SportsManagementCalendar\Site\Helper;

\defined('_JEXEC') or die;

final class SportsmanagementCalendarHelper
{
    public function refreshAjax(): string
    {
        return (new CalendarHelper())->refreshAjax();
    }

    public function getAjax(): string
    {
        return (new CalendarHelper())->getAjax();
    }
}
