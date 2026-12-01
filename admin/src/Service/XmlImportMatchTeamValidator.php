<?php
/**
 * Validate source XML match and membership relationships before importing details.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

/** Index source match participants and seasonal membership references. */
final class XmlImportMatchTeamValidator
{
    private array $matches = [];
    private array $members = [];

    /**
     * Index source identifiers once per import stage. Duplicate identifiers
     * are marked ambiguous rather than silently selecting the last record.
     * @param array $parsedData Parsed XML collections.
     */
    public function __construct(array $parsedData)
    {
        foreach ((array) ($parsedData['match'] ?? []) as $match) {
            if (!is_object($match) || !($id = XmlImportIdentifier::positiveId($match->id ?? null))) {
                continue;
            }
            $teams = [];
            foreach ([1, 2] as $side) {
                $legacy = 'matchpart' . $side;
                $current = 'projectteam' . $side . '_id';
                $team = XmlImportIdentifier::positiveId(property_exists($match, $legacy) ? $match->{$legacy} : ($match->{$current} ?? null));
                if ($team) {
                    $teams[$team] = true;
                }
            }
            $this->matches[$id] = array_key_exists($id, $this->matches) ? [] : $teams;
        }

        foreach (['teamplayer', 'teamstaff'] as $collection) {
            foreach ((array) ($parsedData[$collection] ?? []) as $member) {
                if (!is_object($member) || !($id = XmlImportIdentifier::positiveId($member->id ?? null))) {
                    continue;
                }
                $this->members[$collection][$id] = isset($this->members[$collection][$id])
                    ? 0 : XmlImportIdentifier::positiveId($member->projectteam_id ?? null);
            }
        }
    }

    /**
     * Confirm a source relation belongs to the match participants. Optional
     * member references may be absent, but populated IDs must resolve. For
     * lineups and statistics require all teams to agree; events may involve
     * players from either participating team.
     * @param object $source Source detail or statistic.
     * @param string $collection Source membership collection.
     * @param array $fields Member reference fields.
     * @param bool $sameTeam Whether referenced teams must agree.
     * @return bool True when all source relationships are consistent.
     */
    public function accepts(object $source, string $collection, array $fields, bool $sameTeam): bool
    {
        $matchId = XmlImportIdentifier::positiveId($source->match_id ?? null);
        $teams = $this->matches[$matchId] ?? [];
        if (!$teams) {
            return false;
        }
        $team = XmlImportIdentifier::positiveId($source->projectteam_id ?? null);
        if (!XmlImportIdentifier::isAbsentId($source->projectteam_id ?? null) && (!$team || !isset($teams[$team]))) {
            return false;
        }
        foreach ($fields as $field) {
            $value = $source->{$field} ?? null;
            if (XmlImportIdentifier::isAbsentId($value)) {
                continue;
            }
            $id = XmlImportIdentifier::positiveId($value);
            $memberTeam = $this->members[$collection][$id] ?? 0;
            if (!$memberTeam || !isset($teams[$memberTeam]) || ($sameTeam && $team && $team !== $memberTeam)) {
                return false;
            }
            if ($sameTeam) {
                $team = $memberTeam;
            }
        }
        return true;
    }
}
