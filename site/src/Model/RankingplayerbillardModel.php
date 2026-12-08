<?php
/**
 * Project-scoped Billard ranking read model.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;

\defined('_JEXEC') or die;

use Joomla\Database\ParameterType;

final class RankingplayerbillardModel extends SportsManagementProjectModel
{
    /** Read historical single-match results in the existing round order. */
    public function getMatchSingles(): array
    {
        $projectId = $this->getProjectId();
        if ($projectId <= 0 || !$this->getProject()) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->createQuery()
            ->select([
                'msi.round_id', 'msi.match_number', 'msi.projectteam1_id',
                'msi.projectteam2_id', 'msi.match_id', 'msi.teamplayer1_id',
                'msi.teamplayer2_id', 'msi.team1_result', 'msi.team2_result',
                'r.roundcode', 'msi.team1_result_split', 'msi.team2_result_split',
            ])
            ->from($db->quoteName('#__sportsmanagement_match_single', 'msi'))
            ->join('INNER', $db->quoteName('#__sportsmanagement_round', 'r') . ' ON r.id = msi.round_id')
            ->join('INNER', $db->quoteName('#__sportsmanagement_project', 'p') . ' ON p.id = r.project_id')
            ->where('r.project_id = :billardProjectId')
            ->where('p.published = 1')
            ->bind(':billardProjectId', $projectId, ParameterType::INTEGER)
            ->order('r.roundcode, msi.match_id');
        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }
}
