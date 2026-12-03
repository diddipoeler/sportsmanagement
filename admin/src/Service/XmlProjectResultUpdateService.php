<?php
/**
 * Joomla 5/6 native project XML result update service.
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

/** Apply scores only to unambiguous imported fixtures within the selected project. */
final class XmlProjectResultUpdateService
{
    /**
     * Store the authorised Joomla database connection for scoped score updates.
     * @param DatabaseInterface $database Active SportsManagement database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Verify the source project mapping, reject duplicate source and destination
     * match IDs, and update complete finite score pairs without truncating decimals.
     * Keep all other match properties unchanged and escape status messages.
     * @param int $projectId Selected local project identifier.
     * @param array<string,mixed> $parsedData Parsed XML project and match records.
     * @return array<string,string> Administrator status report.
     */
    public function update(int $projectId, array $parsedData): array
    {
        $message = '';
        $sourceProjectId = XmlImportIdentifier::positiveId($this->field($parsedData['project'] ?? null, 'id'));
        if ($projectId <= 0 || !$sourceProjectId) {
            return ['Update match data:' => $this->warning('Missing selected or source project.')];
        }

        $db = $this->database;
        $query = $db->createQuery()
            ->select($db->quoteName('import_project_id'))
            ->from($db->quoteName('#__sportsmanagement_project'))
            ->where($db->quoteName('id') . ' = :projectId')
            ->bind(':projectId', $projectId, ParameterType::INTEGER);
        $db->setQuery($query, 0, 1);
        if (XmlImportIdentifier::positiveId($db->loadResult()) !== $sourceProjectId) {
            return ['Update match data:' => $this->warning('Source project does not match the selected imported project.')];
        }

        $records = [];
        $duplicates = [];
        foreach ((array) ($parsedData['match'] ?? []) as $record) {
            $id = XmlImportIdentifier::positiveId($this->field($record, 'id'));
            if (!$id) {
                continue;
            }
            if (isset($records[$id])) {
                $duplicates[$id] = true;
            }
            $records[$id] = $record;
        }

        foreach ($records as $sourceId => $record) {
            if (isset($duplicates[$sourceId])) {
                $message .= $this->warning('Duplicate source match ID: ' . $sourceId);
                continue;
            }

            $home = $this->field($record, 'team1_result');
            $away = $this->field($record, 'team2_result');
            if (!$this->isScore($home) || !$this->isScore($away)) {
                $message .= $this->warning('Missing or invalid result for match ID: ' . $sourceId);
                continue;
            }

            $query = $db->createQuery()
                ->select($db->quoteName('m.id'))
                ->from($db->quoteName('#__sportsmanagement_match', 'm'))
                ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r')
                    . ' ON ' . $db->quoteName('r.id') . ' = ' . $db->quoteName('m.round_id'))
                ->where($db->quoteName('r.project_id') . ' = :projectId')
                ->where($db->quoteName('m.import_match_id') . ' = :sourceId')
                ->bind(':projectId', $projectId, ParameterType::INTEGER)
                ->bind(':sourceId', $sourceId, ParameterType::INTEGER);
            $db->setQuery($query, 0, 2);
            $matches = $db->loadColumn() ?: [];
            $id = count($matches) === 1 ? XmlImportIdentifier::positiveId(reset($matches)) : 0;
            if (!$id) {
                $message .= $this->warning('Missing or ambiguous target match for source ID: ' . $sourceId);
                continue;
            }

            $row = (object) ['id' => $id, 'team1_result' => $home, 'team2_result' => $away];
            try {
                $stored = $db->updateObject('#__sportsmanagement_match', $row, 'id');
            } catch (\Throwable) {
                $stored = false;
            }
            if (!$stored) {
                $message .= $this->warning('Result update failed for match ID: ' . $id);
                continue;
            }

            $message .= '<span style="color:green">Updated match ' . $id . ': '
                . htmlspecialchars((string) $home, ENT_QUOTES, 'UTF-8') . ' - '
                . htmlspecialchars((string) $away, ENT_QUOTES, 'UTF-8') . '</span><br />';
        }

        return ['Update match data:' => $message];
    }

    /**
     * Read a scalar field from a parsed object or a single leaf XML element.
     * Reject repeated elements, nested XML and non-scalar PHP values.
     * @param mixed $record Parsed XML or object record.
     * @param string $name Requested field name.
     * @return mixed Scalar source value or null for missing or invalid fields.
     */
    private function field(mixed $record, string $name): mixed
    {
        if ($record instanceof \SimpleXMLElement) {
            $field = $record->{$name};
            return count($field) === 1 && count($field->children()) === 0 ? (string) $field : null;
        }
        if (!is_object($record)) {
            return null;
        }
        $value = $record->{$name} ?? null;
        return is_scalar($value) ? $value : null;
    }

    /**
     * Accept finite numeric scores including zero and fractional or signed values.
     * @param mixed $value Source score.
     * @return bool Whether a complete finite numeric score is present.
     */
    private function isScore(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float) $value);
    }

    /**
     * Format escaped administrator warning text without exposing driver details.
     * @param string $message Trusted report text with validated identifiers.
     * @return string HTML status entry.
     */
    private function warning(string $message): string
    {
        return '<span style="color:red">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</span><br />';
    }
}
