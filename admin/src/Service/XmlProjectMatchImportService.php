<?php
/**
 * Joomla 5/6 native project-match XML import service.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use RuntimeException;

/**
 * Native writer for project XML import step 25.
 *
 * The returned conversion map keeps the historical source match IDs as keys so
 * match players, staff, referees, events, statistics and tournament nodes can
 * continue to resolve the newly inserted rows.
 */
final class XmlProjectMatchImportService
{
    /**
     * Initialise the XML match importer with the target database connection used to insert match records and inspect the installed schema.
     * @param DatabaseInterface $database Target database connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Import match records with remapped round, team, venue and division IDs.
     * Validate dates and required mappings, translate supported legacy results,
     * remap winner/loser IDs against the actual participants, and resolve
     * match-to-match links in a second pass after inserts complete. Retain up to
     * 1000 detailed successes and summarize further inserts without limiting
     * warning messages or match conversion maps.
     * @param array<string,mixed> $parsedData Parsed XML records.
     * @param array<int,int> $roundMap Source round identifiers mapped to target identifiers.
     * @param array<int,int> $projectTeamMap Source project-team identifiers mapped to target identifiers.
     * @param array<int,int> $playgroundMap Source playground identifiers mapped to target identifiers.
     * @param array<int,int> $divisionMap Source division identifiers mapped to target identifiers.
     * @param string $importVersion Source import format version.
     * @return array{maps:array<string,array<int,int>>,messages:array<string,string>} Match mappings and status messages.
     * @throws RuntimeException If a required match insertion fails or returns no positive database ID.
     */
    public function import(
        array $parsedData,
        array $roundMap,
        array $projectTeamMap,
        array $playgroundMap,
        array $divisionMap,
        string $importVersion
    ): array {
        $matchMap = [];
        $pendingLinks = [];
        $message = '';
        $successReport = new XmlImportSuccessReport();
        $columns = null;

        foreach (array_values((array) ($parsedData['match'] ?? [])) as $source) {
            if (!is_object($source)) {
                continue;
            }

            $oldId = XmlImportIdentifier::positiveId($source->id ?? null);
            $rawRound = $source->round_id ?? null;
            $rawHome = $this->sourceProjectTeamReference($source, 'projectteam1_id', 'matchpart1');
            $rawAway = $this->sourceProjectTeamReference($source, 'projectteam2_id', 'matchpart2');
            $oldRoundId = XmlImportIdentifier::positiveId($rawRound);
            $oldHomeId = XmlImportIdentifier::positiveId($rawHome);
            $oldAwayId = XmlImportIdentifier::positiveId($rawAway);

            $roundId = $oldRoundId > 0 ? XmlImportIdentifier::positiveId($roundMap[$oldRoundId] ?? null) : 0;
            $homeId = $oldHomeId > 0 ? XmlImportIdentifier::positiveId($projectTeamMap[$oldHomeId] ?? null) : 0;
            $awayId = $oldAwayId > 0 ? XmlImportIdentifier::positiveId($projectTeamMap[$oldAwayId] ?? null) : 0;

            if ((!XmlImportIdentifier::isAbsentId($rawRound) && $roundId <= 0)
                || (!XmlImportIdentifier::isAbsentId($rawHome) && $homeId <= 0)
                || (!XmlImportIdentifier::isAbsentId($rawAway) && $awayId <= 0)
            ) {
                $message .= $this->skippedMessage($oldId, $oldRoundId, $oldHomeId, $oldAwayId);
                continue;
            }

            $date = $this->normaliseMatchDate($source->match_date ?? null);
            if ($date === null) {
                $message .= '<span style="color:red">Skipping match ID <strong>' . $oldId
                    . '</strong>; invalid match date.</span><br />';
                continue;
            }

            $columns ??= $this->database->getTableColumns('#__sportsmanagement_match');
            $row = $this->filterSourceFields($source, $columns);
            $row->round_id = $roundId;
            $row->projectteam1_id = $homeId;
            $row->projectteam2_id = $awayId;
            $this->remapOutcomeTeams($row, $source, $columns, $oldHomeId, $oldAwayId, $homeId, $awayId);

            $oldPlaygroundId = XmlImportIdentifier::positiveId($source->playground_id ?? null);
            $row->playground_id = $oldPlaygroundId > 0
                ? (XmlImportIdentifier::positiveId($playgroundMap[$oldPlaygroundId] ?? null) ?: null)
                : null;

            $oldDivisionId = XmlImportIdentifier::positiveId($source->division_id ?? null);
            $row->division_id = $oldDivisionId > 0 ? XmlImportIdentifier::positiveId($divisionMap[$oldDivisionId] ?? null) : 0;

            $row->match_date = $date;
            $row->match_timestamp = $this->timestamp($date);
            $row->import_match_id = $oldId;

            $this->applyLegacyMatchPartFields($row, $source, $columns);

            // Never insert source-database match IDs as local references.
            $links = [];
            foreach (['old_match_id', 'new_match_id', 'next_match_id'] as $field) {
                if (array_key_exists($field, $columns) && property_exists($source, $field)) {
                    $links[$field] = XmlImportIdentifier::positiveId($source->{$field});
                    $row->{$field} = 0;
                }
            }

            if (!$this->database->insertObject('#__sportsmanagement_match', $row)) {
                throw new RuntimeException('Unable to store imported match ID ' . $oldId . '.', 500);
            }

            $databaseId = XmlImportIdentifier::positiveId($this->database->insertid());

            if ($databaseId <= 0) {
                throw new RuntimeException('Imported match has no database ID.', 500);
            }

            if ($oldId > 0) {
                $matchMap[$oldId] = $databaseId;
            }

            if ($links !== []) {
                $pendingLinks[$databaseId] = $links;
            }

            if ($successReport->allowsDetail('match')) {
                $message .= $this->createdMessage(
                    $oldId,
                    $databaseId,
                    $roundId,
                    $homeId,
                    $awayId,
                    $row->match_date,
                    $importVersion
                );
            }
        }

        // Resolve forward and backward references only after all match IDs exist.
        foreach ($pendingLinks as $databaseId => $links) {
            $update = (object) ['id' => $databaseId];
            foreach ($links as $field => $oldMatchId) {
                $targetId = $matchMap[$oldMatchId] ?? 0;
                if ($targetId > 0) {
                    $update->{$field} = $targetId;
                }
            }
            if (count(get_object_vars($update)) > 1
                && !$this->database->updateObject('#__sportsmanagement_match', $update, 'id')) {
                throw new RuntimeException('Unable to remap imported match links.', 500);
            }
        }

        return [
            'maps' => ['_convertMatchID' => $matchMap],
            'messages' => ['Importing match data:' => $message . $successReport->summary('created')],
        ];
    }


    /**
     * Retrieve the raw source team reference, preferring the legacy matchpart
     * field when present. Keep malformed values distinguishable from absent IDs.
     * @param object $source Imported match record.
     * @param string $currentField Current project-team field name.
     * @param string $legacyField Historical matchpart field name.
     * @return mixed Raw source project-team reference.
     */
    private function sourceProjectTeamReference(object $source, string $currentField, string $legacyField): mixed
    {
        return property_exists($source, $legacyField) ? $source->{$legacyField} : ($source->{$currentField} ?? null);
    }

    /**
     * Resolve recorded winner and loser references using only this match's
     * source participants and their mapped local IDs. Do not infer the result
     * from scores because overtime and sport-specific rules can differ.
     * Clear malformed, foreign or contradictory outcome IDs, retaining scores.
     * @param object $row Prepared match row.
     * @param object $source Imported XML match.
     * @param array<string,mixed> $columns Installed match table columns.
     * @param int $oldHomeId Source home project-team ID.
     * @param int $oldAwayId Source away project-team ID.
     * @param int $homeId Target home project-team ID.
     * @param int $awayId Target away project-team ID.
     * @return void
     */
    private function remapOutcomeTeams(
        object $row,
        object $source,
        array $columns,
        int $oldHomeId,
        int $oldAwayId,
        int $homeId,
        int $awayId
    ): void {
        $participants = [];
        if ($oldHomeId > 0 && $homeId > 0) {
            $participants[$oldHomeId] = $homeId;
        }
        if ($oldAwayId > 0 && $awayId > 0) {
            $participants[$oldAwayId] = $awayId;
        }
        $outcomes = [];
        foreach (['team_won', 'team_lost'] as $field) {
            if (array_key_exists($field, $columns) && property_exists($source, $field)) {
                $outcomes[$field] = $participants[XmlImportIdentifier::positiveId($source->{$field})] ?? 0;
            }
        }
        if (($outcomes['team_won'] ?? 0) > 0 && $outcomes['team_won'] === ($outcomes['team_lost'] ?? 0)) {
            $outcomes['team_won'] = 0;
            $outcomes['team_lost'] = 0;
        }
        foreach ($outcomes as $field => $id) {
            $row->{$field} = $id;
        }
    }

    /**
     * Copy present historical matchpart result, bonus, leg, split, overtime and decision fields into their corresponding current match properties.
     * @param object $row Target match record to update.
     * @param object $source Imported match record.
     * @param array<string,mixed> $columns Installed match table columns.
     * @return void
     */
    private function applyLegacyMatchPartFields(object $row, object $source, array $columns): void
    {
        $fields = [
            'matchpart1_result' => 'team1_result',
            'matchpart2_result' => 'team2_result',
            'matchpart1_bonus' => 'team1_bonus',
            'matchpart2_bonus' => 'team2_bonus',
            'matchpart1_legs' => 'team1_legs',
            'matchpart2_legs' => 'team2_legs',
            'matchpart1_result_split' => 'team1_result_split',
            'matchpart2_result_split' => 'team2_result_split',
            'matchpart1_result_ot' => 'team1_result_ot',
            'matchpart2_result_ot' => 'team2_result_ot',
            'matchpart1_result_decision' => 'team1_result_decision',
            'matchpart2_result_decision' => 'team2_result_decision',
        ];

        foreach ($fields as $legacyField => $targetField) {
            if (property_exists($source, $legacyField) && array_key_exists($targetField, $columns)
                && (is_scalar($source->{$legacyField}) || $source->{$legacyField} === null)) {
                $row->{$targetField} = $source->{$legacyField};
            }
        }
    }

    /**
     * Validate an XML match date before writing to SQL. Accept calendar dates
     * with optional local clock time and preserve the historical zero-date
     * sentinel for unscheduled matches. Reject malformed or impossible dates.
     * @param mixed $value Raw source match date.
     * @return string|null Normalized SQL datetime or null for an invalid value.
     */
    private function normaliseMatchDate(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return '0000-00-00 00:00:00';
        }
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (in_array($value, ['0000-00-00', '0000-00-00 00:00', '0000-00-00 00:00:00'], true)) {
            return '0000-00-00 00:00:00';
        }

        if (preg_match('/^(\\d{4})-(\\d{2})-(\\d{2})(?:[ T](\\d{2}):(\\d{2})(?::(\\d{2}))?)?$/D', $value, $parts) !== 1) {
            return null;
        }
        $hour = (int) ($parts[4] ?? 0);
        $minute = (int) ($parts[5] ?? 0);
        $second = (int) ($parts[6] ?? 0);
        if ((int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%s-%s-%s %02d:%02d:%02d', $parts[1], $parts[2], $parts[3], $hour, $minute, $second);
    }

    /**
     * Convert a source match date to a Unix timestamp using PHP date parsing, returning zero for empty, zero-date or unparseable values.
     * @param string $value Source match date.
     * @return int Unix timestamp or zero.
     */
    private function timestamp(string $value): int
    {
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return 0;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? 0 : $timestamp;
    }

    /**
     * Copy source match properties supported by the installed match table schema,
     * excluding source primary keys, local metadata and nested values. Reuse the column metadata loaded lazily
     * for the current import so subsequent rows need no new schema lookup.
     * @param object $source Imported match record.
     * @param array<string,mixed> $columns Installed match table columns.
     * @return object Schema-compatible match record.
     */
    private function filterSourceFields(object $source, array $columns): object
    {
        return XmlImportFieldFilter::filterSourceFields($source, $columns, ['id', 'checked_out', 'checked_out_time', 'modified', 'modified_by', 'extendeduser', 'approved_user', 'content_id', 'gcal_event_id'], false);
    }

    /**
     * Format an escaped HTML report entry showing the source and target match identifiers, mapped round and team identifiers, date and source format.
     * @param int $oldId Source match identifier.
     * @param int $databaseId Inserted match identifier.
     * @param int $roundId Target round identifier.
     * @param int $homeId Target home project-team identifier.
     * @param int $awayId Target away project-team identifier.
     * @param string $matchDate Stored match date.
     * @param string $importVersion Source format version.
     * @return string HTML success report entry.
     */
    private function createdMessage(
        int $oldId,
        int $databaseId,
        int $roundId,
        int $homeId,
        int $awayId,
        string $matchDate,
        string $importVersion
    ): string {
        return '<span style="color:green">Created new match data: </span><strong>'
            . htmlspecialchars((string) $oldId, ENT_QUOTES, 'UTF-8')
            . '</strong> &rarr; <strong>'
            . htmlspecialchars((string) $databaseId, ENT_QUOTES, 'UTF-8')
            . '</strong> / Round <strong>'
            . htmlspecialchars((string) $roundId, ENT_QUOTES, 'UTF-8')
            . '</strong> / Teams <strong>'
            . htmlspecialchars((string) $homeId, ENT_QUOTES, 'UTF-8')
            . '</strong> - <strong>'
            . htmlspecialchars((string) $awayId, ENT_QUOTES, 'UTF-8')
            . '</strong> / Date <strong>'
            . htmlspecialchars($matchDate, ENT_QUOTES, 'UTF-8')
            . '</strong> / Source <strong>'
            . htmlspecialchars(strtoupper($importVersion), ENT_QUOTES, 'UTF-8')
            . '</strong><br />';
    }

    /**
     * Format an escaped HTML warning identifying a match skipped because its source round or team identifiers could not be resolved.
     * @param int $oldId Source match identifier.
     * @param int $roundId Source round identifier.
     * @param int $homeId Source home project-team identifier.
     * @param int $awayId Source away project-team identifier.
     * @return string HTML warning entry.
     */
    private function skippedMessage(int $oldId, int $roundId, int $homeId, int $awayId): string
    {
        return '<span style="color:red">Skipping match ID <strong>'
            . htmlspecialchars((string) $oldId, ENT_QUOTES, 'UTF-8')
            . '</strong>; unresolved source IDs — Round: <strong>'
            . htmlspecialchars((string) $roundId, ENT_QUOTES, 'UTF-8')
            . '</strong>, Home: <strong>'
            . htmlspecialchars((string) $homeId, ENT_QUOTES, 'UTF-8')
            . '</strong>, Away: <strong>'
            . htmlspecialchars((string) $awayId, ENT_QUOTES, 'UTF-8')
            . '</strong>.</span><br />';
    }
}
