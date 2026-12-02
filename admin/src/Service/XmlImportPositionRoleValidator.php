<?php
/**
 * Validate mapped XML project positions against their installed person roles.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Cache verified destination position roles for one import stage. */
final class XmlImportPositionRoleValidator
{
    /** @var array<int,int> Destination project position ID to role, zero for unresolved. */
    private array $roles = [];

    /**
     * Retain the selected target database connection for position validation.
     * @param DatabaseInterface $database Target import connection.
     */
    public function __construct(private readonly DatabaseInterface $database)
    {
    }

    /**
     * Allow a missing optional position, or require a mapped positive ID with
     * the requested installed role. The map is produced by project structure
     * import, not by an arbitrary source ID. Cache misses as well as hits.
     * @param mixed $sourceId Original optional XML position identifier.
     * @param int $targetId Strictly validated destination project position ID.
     * @param int $role Expected player, staff or referee role.
     * @return bool Whether the reference is usable.
     */
    public function accepts(mixed $sourceId, int $targetId, int $role): bool
    {
        if (!in_array($role, [1, 2, 3], true)) {
            return false;
        }
        if (XmlImportIdentifier::isAbsentId($sourceId)) {
            return true;
        }
        if (!XmlImportIdentifier::positiveId($sourceId) || $targetId <= 0) {
            return false;
        }
        if (!array_key_exists($targetId, $this->roles)) {
            $query = $this->database->createQuery()
                ->select($this->database->quoteName('pos.persontype'))
                ->from($this->database->quoteName('#__sportsmanagement_project_position', 'pp'))
                ->join('INNER', $this->database->quoteName('#__sportsmanagement_position', 'pos')
                    . ' ON ' . $this->database->quoteName('pos.id') . ' = ' . $this->database->quoteName('pp.position_id'))
                ->where($this->database->quoteName('pp.id') . ' = :rolePositionId')
                ->bind(':rolePositionId', $targetId, ParameterType::INTEGER);
            $this->database->setQuery($query, 0, 1);
            $this->roles[$targetId] = XmlImportIdentifier::positiveId($this->database->loadResult());
        }

        return $this->roles[$targetId] === $role;
    }
}
