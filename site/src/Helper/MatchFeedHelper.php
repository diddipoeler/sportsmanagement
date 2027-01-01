<?php
/**
 * Common Joomla 5/6 match feed route and date handling.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2027 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Router\Route;

final class MatchFeedHelper
{
    /**
     * Build an absolute HTML results link with the effective database and selection.
     * @param int $projectId Project ID.
     * @param int $roundId Effective round ID.
     * @param int $divisionId Division filter.
     * @param int $database Database selector.
     * @return string Route for feed readers, without pre-escaped ampersands.
     */
    public static function resultsLink(int $projectId, int $roundId, int $divisionId, int $database): string
    {
        return Route::_('index.php?option=com_sportsmanagement&view=results&p=' . $projectId
            . '&r=' . $roundId . '&division=' . $divisionId . '&cfg_which_database=' . $database,
            false, Route::TLS_IGNORE, true);
    }

    /**
     * Convert valid SQL match dates, omitting invalid legacy values instead of breaking a feed.
     * @param string $date Stored local match date.
     * @param string $offset Configured Joomla timezone.
     * @return string|null Valid RFC 2822 timestamp or no timestamp.
     */
    public static function date(string $date, string $offset): ?string
    {
        $date = trim($date);
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D', $date)
            || (int) substr($date, 0, 4) < 1000) {
            return null;
        }
        try {
            $timezone = new \DateTimeZone($offset);
        } catch (\Exception $exception) {
            $timezone = new \DateTimeZone('UTC');
        }
        $format = strlen($date) === 10 ? 'Y-m-d' : 'Y-m-d H:i:s';
        $parsed = \DateTimeImmutable::createFromFormat('!' . $format, $date, $timezone);
        if (!$parsed || $parsed->format($format) !== $date) {
            return null;
        }

        return $parsed->format(DATE_RFC2822);
    }
}
