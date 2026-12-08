<?php
/**
 * Joomla 5/6 administrator match table.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Table;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Diddipoeler\Component\SportsManagement\Administrator\Helper\SportsManagementDateHelper;

final class MatchTable extends SportsManagementTable
{
    /**
     * Initialise match storage using the supplied database connection.
     * @param DatabaseInterface $db Active database service.
     * @param bool $resolved Whether this connection is already resolved.
     */
    public function __construct(DatabaseInterface $db, bool $resolved = false)
    {
        parent::__construct('#__sportsmanagement_match', 'id', $db, $resolved);
    }

    /**
     * Validate submitted match dates and preserve the clock when converting to SQL.
     * Missing fields remain untouched; invalid or empty explicit dates are rejected
     * because the existing match column is not nullable. Legacy zero-date values
     * remain supported for existing unscheduled fixtures without inventing a time.
     * @param array|object $src Submitted match fields.
     * @param array|string $ignore Fields excluded by the caller.
     * @return bool Whether Joomla accepted the validated record data.
     */
    public function bind($src, $ignore = [])
    {
        if (is_object($src)) {
            $src = get_object_vars($src);
        }
        $ignored = is_string($ignore) ? explode(' ', $ignore) : (is_array($ignore) ? $ignore : []);
        if (is_array($src) && array_key_exists('match_date', $src)
            && !in_array('match_date', $ignored, true)) {
            $raw = $src['match_date'];
            if (!is_string($raw) || preg_match('/[\\x00-\\x1F\\x7F]/', $raw)) {
                $this->setError('Invalid match date.');
                return false;
            }
            $raw = trim($raw);
            if ($raw === '0000-00-00 00:00:00') {
                $date = $raw;
                $timestamp = 0;
            } else {
                if (!preg_match('~^([0-9]{4}-[0-9]{2}-[0-9]{2}|[0-9]{2}[-./][0-9]{2}[-./][0-9]{4})[ T]([0-9]{2}):([0-9]{2})(?::([0-9]{2}))?$~D', $raw, $parts)) {
                    $this->setError('Invalid match date or time.');
                    return false;
                }
                $day = SportsManagementDateHelper::toSqlDate($parts[1]);
                if ($day === null || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $day, $ymd)
                    || (int) $ymd[1] < 1000 || !checkdate((int) $ymd[2], (int) $ymd[3], (int) $ymd[1])
                    || (int) $parts[2] > 23 || (int) $parts[3] > 59 || (int) ($parts[4] ?? 0) > 59) {
                    $this->setError('Invalid match calendar date or clock time.');
                    return false;
                }
                $date = $day . ' ' . $parts[2] . ':' . $parts[3] . ':' . ($parts[4] ?? '00');
                $timestamp = SportsManagementDateHelper::getTimestamp($date);
            }
            $src['match_date'] = $date;
            if (!in_array('match_timestamp', $ignored, true)) {
                $src['match_timestamp'] = $timestamp;
            }
        }
        return parent::bind($src, $ignore);
    }

    /**
     * Normalise optional result-decision values before storing the match.
     * @return bool Whether the match row passes this validation.
     */
    public function check(): bool
    {
        if (!is_numeric($this->team1_result_decision ?? null)) {
            $this->team1_result_decision = null;
        }

        if (!is_numeric($this->team2_result_decision ?? null)) {
            $this->team2_result_decision = null;
        }

        return true;
    }
}
