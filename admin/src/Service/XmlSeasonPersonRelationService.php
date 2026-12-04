<?php
/**
 * Shared Joomla 5/6 XML person-season relation writer.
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
use RuntimeException;

/** Resolve team-independent player assignments within a single XML import. */
final class XmlSeasonPersonRelationService
{
    private array $verified = [];

    /**
     * Retain the authorised target connection. Create a fresh instance for each
     * import invocation so cached relations cannot survive a rollback or retry.
     * @param DatabaseInterface $database Active target database.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Ensure a team-zero player relation exists for the selected person and season.
     * Ignore absent identifiers and reuse only successfully checked or inserted
     * relations during this invocation. Propagate failed writes to the caller.
     * @param int $personId Local person identifier.
     * @param int $seasonId Local season identifier.
     * @return void
     * @throws RuntimeException When insertion fails.
     */
    public function ensure(int $personId, int $seasonId): void
    {
        if ($personId <= 0 || $seasonId <= 0) {
            return;
        }

        $key = $seasonId . ':' . $personId;
        if (isset($this->verified[$key])) {
            return;
        }

        $personType = 1;
        $teamId = 0;
        $query = $this->database->createQuery()
            ->select('COUNT(*)')
            ->from($this->database->quoteName('#__sportsmanagement_season_person_id'))
            ->where($this->database->quoteName('person_id') . ' = :personId')
            ->where($this->database->quoteName('season_id') . ' = :seasonId')
            ->where($this->database->quoteName('team_id') . ' = :teamId')
            ->where($this->database->quoteName('persontype') . ' = :personType')
            ->bind(':personId', $personId, ParameterType::INTEGER)
            ->bind(':seasonId', $seasonId, ParameterType::INTEGER)
            ->bind(':teamId', $teamId, ParameterType::INTEGER)
            ->bind(':personType', $personType, ParameterType::INTEGER);
        $this->database->setQuery($query);

        if (XmlImportIdentifier::positiveId($this->database->loadResult()) > 0) {
            $this->verified[$key] = true;
            return;
        }

        $relation = (object) [
            'person_id' => $personId,
            'season_id' => $seasonId,
            'team_id' => $teamId,
            'persontype' => $personType,
        ];

        if (!$this->database->insertObject('#__sportsmanagement_season_person_id', $relation)) {
            throw new RuntimeException('Unable to store imported person season relation.', 500);
        }

        $this->verified[$key] = true;
    }

}
