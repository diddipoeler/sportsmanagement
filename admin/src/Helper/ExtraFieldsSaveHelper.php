<?php
/**
 * Joomla 5/6 SportsManagement administrator helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Administrator\Service\SportsManagementAdministratorApplicationResolver;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\Database\ParameterType;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * Persist SportsManagement user extra-field values without loading the legacy helper.
 */
final class ExtraFieldsSaveHelper
{
    /**
     * Resolve the Joomla administrator application for saving extra fields.
     *
     * @return CMSApplicationInterface Active Joomla administrator context.
     */
    private static function administratorApplication(): CMSApplicationInterface
    {
        return SportsManagementAdministratorApplicationResolver::resolve();
    }

    /**
     * Persist validated user extra-field values for an administrator entity.
     *
     * Ignores invalid field IDs and nested values, handles save-as-copy path
     * compatibility, and avoids inserting replacements when deletes fail,
     * including drivers returning false without throwing an exception.
     * Reports silent insert failures instead of treating them as saved rows.
     * Invalid UTF-8 values, embedded NUL bytes and unreasonably long text
     * are discarded before the existing row is deleted, preserving valid
     * historical field data and bounding database write allocations.
     *
     * @param array<string,mixed> $post Submitted extra-field form input.
     * @param int $itemId Identifier of the saved entity.
     * @param DatabaseInterface|null $database Optional injected database driver.
     * @return void
     */
    public function save(array $post, int $itemId, ?DatabaseInterface $database = null): void
    {
        if ($itemId <= 0 || empty($post['extraf']) || !is_array($post['extraf'])) {
            return;
        }

        $app = self::administratorApplication();
        $task = $app->getInput()->getCmd('task');
        try {
            $db = (new SportsManagementDatabaseResolver())->resolve(null, $database);
        } catch (\Throwable $e) {
            $this->reportDatabaseError($e);

            return;
        }

        $extraIds = is_array($post['extra_id'] ?? null) ? $post['extra_id'] : [];

        foreach ($post['extraf'] as $index => $rawValue) {
            $rawId = $extraIds[$index] ?? null;
            $fieldId = self::positiveFieldId($rawId);

            // Nested form values are not valid text: PHP 8 emits warnings when
            // arrays are cast, and storing the word "Array" corrupts the row.
            if ($fieldId <= 0 || (!is_scalar($rawValue) && $rawValue !== null)) {
                continue;
            }

            // Validate before removing the stored row: invalid UTF-8 must
            // never erase a legitimate existing extra-field value.
            $value = (string) $rawValue;

            if (strlen($value) > 65535
                || preg_match('//u', $value) !== 1
                || str_contains($value, "\0")) {
                continue;
            }

            try {
                $query = $db->createQuery()
                    ->delete($db->quoteName('#__sportsmanagement_user_extra_fields_values'))
                    ->where([
                        $db->quoteName('field_id') . ' = ' . $fieldId,
                        $db->quoteName('jl_id') . ' = ' . $itemId,
                    ]);
                if ($db->setQuery($query)->execute() === false) {
                    throw new \RuntimeException('Extra-field replacement delete failed.');
                }
            } catch (\Throwable $e) {
                $this->reportDatabaseError($e);

                // Never insert a replacement when the old row could not be
                // removed; that would create duplicate extra-field values.
                continue;
            }

            if ($task === 'save2copy' && $value !== '') {
                if ($fieldId === 34) {
                    $value = $this->incrementPathSegment($value, 5);
                } elseif ($fieldId === 69) {
                    $value = $this->incrementPathSegment($value, 3);
                }
            }

            try {
                $query = $db->createQuery()
                    ->insert($db->quoteName('#__sportsmanagement_user_extra_fields_values'))
                    ->columns($db->quoteName(['field_id', 'jl_id', 'fieldvalue']))
                    ->values(implode(', ', [
                        $fieldId,
                        $itemId,
                        $db->quote($value),
                    ]));
                if ($db->setQuery($query)->execute() === false) {
                    throw new \RuntimeException('Extra-field replacement insert failed.');
                }
            } catch (\Throwable $e) {
                $this->reportDatabaseError($e);
            }
        }
    }

    /**
     * Save submitted fields belonging to the specified backend entity only.
     * Use the caller's resolved database and the newly persisted entity ID.
     * Validate the entire batch before writing and roll back failed replacements.
     */
    public function saveForEntity(array $post, int $itemId, string $view, DatabaseInterface $db): void
    {
        if (!array_key_exists('extraf', $post) && !array_key_exists('extra_id', $post)) {
            return;
        }
        if ($itemId <= 0 || !is_array($post['extraf'] ?? null) || !is_array($post['extra_id'] ?? null)
            || array_keys($post['extraf']) !== array_keys($post['extra_id'])) {
            throw new \InvalidArgumentException('Invalid extra-field form.');
        }

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__sportsmanagement_user_extra_fields'))
            ->where($db->quoteName('template_backend') . ' = :extraView')
            ->bind(':extraView', $view, ParameterType::STRING);
        $db->setQuery($query);
        $allowed = array_fill_keys(array_map('intval', $db->loadColumn() ?: []), true);
        $values = [];
        foreach ($post['extraf'] as $index => $value) {
            $fieldId = self::positiveFieldId($post['extra_id'][$index]);
            if (!isset($allowed[$fieldId]) || isset($values[$fieldId]) || !is_string($value)
                || strlen($value) > 65535 || preg_match('//u', $value) !== 1 || str_contains($value, "\0")) {
                throw new \InvalidArgumentException('Invalid extra-field value.');
            }
            $values[$fieldId] = $value;
        }
        if (!$values) {
            return;
        }

        $task = strtolower(self::administratorApplication()->getInput()->getCmd('task', ''));
        $copy = $task === 'save2copy' || str_ends_with($task, '.save2copy');
        $db->transactionStart(true);
        try {
            foreach ($values as $fieldId => $value) {
                if ($copy && $value !== '') {
                    $value = match ($fieldId) {
                        34 => $this->incrementPathSegment($value, 5),
                        69 => $this->incrementPathSegment($value, 3),
                        default => $value,
                    };
                }
                $query = $db->createQuery()
                    ->delete($db->quoteName('#__sportsmanagement_user_extra_fields_values'))
                    ->where($db->quoteName('field_id') . ' = :fieldId')
                    ->where($db->quoteName('jl_id') . ' = :itemId')
                    ->bind(':fieldId', $fieldId, ParameterType::INTEGER)
                    ->bind(':itemId', $itemId, ParameterType::INTEGER);
                if ($db->setQuery($query)->execute() === false) {
                    throw new \RuntimeException('Extra-field delete failed.');
                }
                $row = (object) ['field_id' => $fieldId, 'jl_id' => $itemId, 'fieldvalue' => $value];
                if (!$db->insertObject('#__sportsmanagement_user_extra_fields_values', $row)) {
                    throw new \RuntimeException('Extra-field insert failed.');
                }
            }
            $db->transactionCommit(true);
        } catch (\Throwable $e) {
            $db->transactionRollback(true);
            throw $e;
        }
    }

    /**
     * Increment an existing numeric path segment during save-as-copy.
     *
     * SportsManagement extra fields 34 and 69 store slash-separated paths
     * whose fifth or third zero-based segment is a copy counter. Changes only
     * a complete nonnegative decimal segment within PHP's integer range;
     * absent, malformed or overflowing counters remain unchanged. Preserves
     * empty path elements, literal "0" directories and trailing slashes
     * rather than removing them with an unqualified array_filter() call.
     *
     * @param string $value Slash-separated extra-field value from the editor.
     * @param int $segment Zero-based position of the stored copy counter.
     * @return string Path with its validated counter incremented, or original.
     */
    private function incrementPathSegment(string $value, int $segment): string
    {
        $parts = explode('/', $value);

        if ($segment < 0 || !isset($parts[$segment])
            || strlen($parts[$segment]) > 32
            || preg_match('/^[0-9]+$/D', $parts[$segment]) !== 1) {
            return $value;
        }

        $digits = ltrim($parts[$segment], '0');
        $number = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT);

        if ($number === false || $number >= PHP_INT_MAX) {
            return $value;
        }

        $parts[$segment] = (string) ($number + 1);

        return implode('/', $parts);
    }

    /**
     * Validate one positive extra-field identifier without lossy coercion.
     *
     * Rejects booleans, nested values, malformed and overflowing numbers.
     * Caps input length before running the decimal pattern to bound work
     * on deliberately oversized or corrupted form identifiers.
     *
     * @param mixed $value Raw submitted field ID.
     * @return int Positive field identifier, or zero if invalid.
     */
    private static function positiveFieldId(mixed $value): int
    {
        if (!is_int($value) && (!is_string($value) || $value === ''
            || strlen($value) > 64 || preg_match('/^[0-9]+$/D', $value) !== 1)) {
            return 0;
        }

        if (is_string($value)) {
            $digits = ltrim($value, '0');
            $value = $digits === '' ? '0' : $digits;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id === false ? 0 : $id;
    }

    /**
     * Report a failed extra-field operation using Joomla's generic message.
     *
     * Logs the error class without leaking SQL statements or credentials
     * through third-party driver exception messages.
     *
     * @param \Throwable $e Database failure to log.
     * @return void
     */
    private function reportDatabaseError(\Throwable $e): void
    {
        // Keep connection strings, SQL and filesystem locations in the
        // Joomla server log, not in administrator messages.
        \Joomla\CMS\Log\Log::add(
            __METHOD__ . ': extra-field operation failed (' . get_class($e) . ').',
            \Joomla\CMS\Log\Log::ERROR,
            'com_sportsmanagement'
        );

        self::administratorApplication()->enqueueMessage(
            Text::_('JERROR_AN_ERROR_HAS_OCCURRED'),
            'error'
        );
    }
}
