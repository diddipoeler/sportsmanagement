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

    /** Attach project-scoped player and team data using the same connection. */
    public function prepareRankingRows(array $ranking): array
    {
        $projectId = $this->getProjectId();
        $db = $this->getDatabase();
        $teams = [];
        foreach ($ranking as &$row) {
            $playerId = (int) $row['teamplayerid'];
            $teamId = (int) $row['projectteamid'];
            $row['playerinfo'] = [];
            if ($playerId > 0) {
                $query = $db->createQuery()
                    ->select(['ps.firstname', 'ps.lastname', 'ps.knvbnr'])
                    ->from($db->quoteName('#__sportsmanagement_season_team_person_id', 'tp'))
                    ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.team_id = tp.team_id')
                    ->join('INNER', $db->quoteName('#__sportsmanagement_project_team', 'pt') . ' ON pt.team_id = st.id')
                    ->join('INNER', $db->quoteName('#__sportsmanagement_project_position', 'ppos') . ' ON ppos.id = tp.project_position_id')
                    ->join('INNER', $db->quoteName('#__sportsmanagement_person', 'ps') . ' ON ps.id = tp.person_id')
                    ->where('pt.project_id = :playerProject')
                    ->where('tp.id = :playerId')
                    ->where('tp.persontype = 1')
                    ->bind(':playerProject', $projectId, ParameterType::INTEGER)
                    ->bind(':playerId', $playerId, ParameterType::INTEGER);
                $db->setQuery($query);
                $row['playerinfo'] = $db->loadObjectList() ?: [];
            }
            if (!array_key_exists($teamId, $teams)) {
                $teams[$teamId] = null;
                if ($teamId > 0) {
                    $query = $db->createQuery()
                        ->select('t.name')
                        ->from($db->quoteName('#__sportsmanagement_project_team', 'pt'))
                        ->join('INNER', $db->quoteName('#__sportsmanagement_season_team_id', 'st') . ' ON st.id = pt.team_id')
                        ->join('INNER', $db->quoteName('#__sportsmanagement_team', 't') . ' ON t.id = st.team_id')
                        ->join('INNER', $db->quoteName('#__sportsmanagement_club', 'c') . ' ON c.id = t.club_id')
                        ->where('pt.project_id = :teamProject')
                        ->where('pt.id = :teamId')
                        ->bind(':teamProject', $projectId, ParameterType::INTEGER)
                        ->bind(':teamId', $teamId, ParameterType::INTEGER);
                    $db->setQuery($query, 0, 1);
                    $teams[$teamId] = $db->loadObject() ?: null;
                }
            }
            $row['teaminfo'] = $teams[$teamId];
        }
        unset($row);

        return $ranking;
    }
}
