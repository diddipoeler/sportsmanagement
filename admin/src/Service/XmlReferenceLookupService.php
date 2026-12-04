<?php
/**
 * Shared ID and name queries for Joomla 5/6 XML project reference imports.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use InvalidArgumentException;

/** Load reference rows without imposing caller-specific validation rules. */
final class XmlReferenceLookupService
{
    private const TABLES = [
        '#__sportsmanagement_league',
        '#__sportsmanagement_season',
        '#__sportsmanagement_eventtype',
        '#__sportsmanagement_statistic',
        '#__sportsmanagement_playground',
        '#__sportsmanagement_club',
        '#__sportsmanagement_team',
        '#__sportsmanagement_sports_type',
    ];

    /**
     * Retain the active target connection, including its import transaction.
     * @param DatabaseInterface $database Active target database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Find a reference row by its primary key using a bound integer.
     * Leave missing-row and returned-ID validation to the calling importer.
     * @param string $table Supported logical reference table.
     * @param int $id Target record identifier.
     * @return object|null Matching reference or null.
     */
    public function findById(string $table, int $id): ?object
    {
        return $this->find($table, 'id', $id, ParameterType::INTEGER);
    }

    /**
     * Find a reference row by its exact name using a bound string.
     * Do not cache results because importers can create records between reads.
     * @param string $table Supported logical reference table.
     * @param string $name Prepared reference name.
     * @return object|null Matching reference or null.
     */
    public function findByName(string $table, string $name): ?object
    {
        return $this->find($table, 'name', $name, ParameterType::STRING);
    }

    /**
     * Execute a single-row reference query against an explicitly allowed table.
     * Field and parameter type are supplied only by the two fixed entry points.
     * @param string $table Logical reference table.
     * @param string $field Fixed lookup field.
     * @param int|string $value Bound lookup value.
     * @param string $type Joomla database parameter type.
     * @return object|null Matching reference or null.
     * @throws InvalidArgumentException For an unsupported table.
     */
    private function find(string $table, string $field, int|string $value, string $type): ?object
    {
        if (!in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException('Unsupported XML reference table.');
        }

        $placeholder = ':' . $field;
        $query = $this->database->createQuery()
            ->select([
                $this->database->quoteName('id'),
                $this->database->quoteName('name'),
            ])
            ->from($this->database->quoteName($table))
            ->where($this->database->quoteName($field) . ' = ' . $placeholder)
            ->bind($placeholder, $value, $type);
        $this->database->setQuery($query, 0, 1);

        return $this->database->loadObject() ?: null;
    }
}
