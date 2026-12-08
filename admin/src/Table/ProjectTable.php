<?php
/**
 * Joomla 5/6 project table for SportsManagement.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Table;

\defined('_JEXEC') or die;

use Joomla\CMS\Filter\OutputFilter;
use Joomla\Database\DatabaseInterface;

final class ProjectTable extends SportsManagementTable
{
    /**
     * Initialise project storage on the supplied database connection.
     * @param DatabaseInterface $db Active database service.
     * @param bool $resolved Whether the caller has already resolved the connection.
     */
    public function __construct(DatabaseInterface $db, bool $resolved = false)
    {
        parent::__construct('#__sportsmanagement_project', 'id', $db, $resolved);
    }

    /**
     * Normalise German display dates and SQL dates before binding project records.
     * Empty dates become null and empty optional identifiers become zero.
     * @param array|object $src Submitted project data.
     * @param array|string $ignore Fields excluded from binding.
     * @return bool Whether Joomla accepted the record data.
     */
    public function bind($src, $ignore = [])
    {
        if (is_object($src)) {
            $src = get_object_vars($src);
        }

        if (!is_array($src)) {
            return parent::bind($src, $ignore);
        }

        $ignoredFields = is_string($ignore) ? explode(' ', $ignore) : (is_array($ignore) ? $ignore : []);
        foreach (['start_date', 'end_date'] as $field) {
            if (in_array($field, $ignoredFields, true) || !array_key_exists($field, $src)) {
                continue;
            }

            $value = $src[$field];
            if ($value !== null && !is_string($value)) {
                $this->setError($field . ': Invalid date (DD-MM-YYYY or YYYY-MM-DD).');
                return false;
            }
            $value = trim($value ?? '');
            if (in_array($value, ['', '0000-00-00', '00-00-0000'], true)) {
                $src[$field] = null;
                continue;
            }

            if (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
                [, $year, $month, $day] = $parts;
            } elseif (preg_match('/^([0-9]{2})([-.])([0-9]{2})\\2([0-9]{4})$/D', $value, $parts)) {
                [, $day, , $month, $year] = $parts;
            } else {
                $this->setError($field . ': Invalid date (DD-MM-YYYY or YYYY-MM-DD).');
                return false;
            }

            if ((int) $year < 1000 || !checkdate((int) $month, (int) $day, (int) $year)) {
                $this->setError($field . ': Invalid calendar date.');
                return false;
            }
            $src[$field] = $year . '-' . $month . '-' . $day;
        }

        // Optional select/list fields can arrive as an empty string from Joomla forms.
        // The project table stores these values as integer IDs with 0 meaning "not selected".
        foreach ([
            'category_id',
            'gcalendar_id',
            'agegroup_id',
            'sports_type_id',
            'editorgroup',
            'sb_catid',
        ] as $field) {
            if (array_key_exists($field, $src) && trim((string) $src[$field]) === '') {
                $src[$field] = 0;
            }
        }

        return parent::bind($src, $ignore);
    }

    /**
     * Generate the project URL alias and delegate remaining table validation.
     * @return bool Whether the project passes validation.
     */
    public function check()
    {
        $this->alias = OutputFilter::stringURLSafe((string) $this->name);

        return parent::check();
    }
}
