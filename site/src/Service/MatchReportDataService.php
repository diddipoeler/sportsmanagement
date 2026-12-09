<?php
/**
 * Shared frontend match report data preparation for Joomla 5/6.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchReportDataService
{
    /**
     * Load the report data through the assigned model without depending on a view.
     * Preserve the historical order of data retrieval and return empty optional
     * collections for a missing match.
     * @param object $model Match report model.
     * @param int $matchId Requested match identifier.
     * @param object|null $project Current project.
     * @param array $config Report configuration.
     * @return array Template data keyed by the existing property names.
     */
    public function load(object $model, int $matchId, ?object $project, array $config): array
    {
        $match = $matchId > 0 && $project !== null ? $model->getMatchData($matchId) : null;
        $data = [
            'match' => is_object($match) ? $match : null,
            'team1' => null,
            'team2' => null,
            'team1_club' => null,
            'team2_club' => null,
            'round' => null,
            'playground' => null,
            'match_article' => null,
            'matchplayerpositions' => [],
            'matchplayers' => [],
            'matchstaffpositions' => [],
            'matchstaffs' => [],
            'matchrefereepositions' => [],
            'matchreferees' => [],
            'matchcommentary' => [],
            'substitutes' => [],
            'eventtypes' => [],
            'matchevents' => [],
            'stats' => [],
            'playerstats' => [],
            'staffstats' => [],
            'matchsingle' => [],
            'newmatchtext' => '',
            'oldmatchtext' => '',
        ];
        if (!is_object($match)) {
            return $data;
        }
        $data['matchsingle'] = $model->getMatchSingleData($matchId);
        foreach (['new', 'old'] as $kind) {
            $relatedId = (int) ($match->{$kind . '_match_id'} ?? 0);
            if ($relatedId > 0) {
                $related = $model->getMatchText($relatedId);
                $data[$kind . 'matchtext'] = (string) ($related->text ?? '');
            }
        }
        $data['match_article'] = $model->getMatchArticle(
            (int) ($match->content_id ?? 0), $matchId, (int) ($project->category_id ?? 0)
        );
        $data['round'] = $model->getRound();
        foreach ([1, 2] as $side) {
            $teamId = (int) ($match->{'projectteam' . $side . '_id'} ?? 0);
            $team = $teamId > 0 ? $model->getProjectTeamById($teamId) : null;
            $data['team' . $side] = is_object($team) ? $team : null;
        }
        foreach ([1, 2] as $side) {
            $team = $data['team' . $side];
            $clubId = (int) ($team->club_id ?? 0);
            $club = $clubId > 0 ? $model->getClubinfo($clubId) : null;
            $data['team' . $side . '_club'] = is_object($club) ? $club : null;
        }
        $data['matchplayerpositions'] = $model->getMatchPositions('player');
        $data['matchplayers'] = $model->getMatchPersons('player');
        $data['matchstaffpositions'] = $model->getMatchPositions('staff');
        $data['matchstaffs'] = $model->getMatchPersons('staff');
        $data['matchrefereepositions'] = $model->getMatchPositions('referee');
        $data['matchreferees'] = $model->getMatchReferees($matchId);
        $data['matchcommentary'] = $model->getMatchCommentary($matchId);
        $data['substitutes'] = $model->getMatchSubstitutions($matchId);
        $data['eventtypes'] = $model->getEventTypes();
        $data['matchevents'] = $model->getMatchEvents($matchId, true, !empty($config['sort_events_desc']));
        $playgroundId = (int) ($match->playground_id ?? 0);
        $data['playground'] = $playgroundId > 0 ? $model->getPlayground($playgroundId) : null;
        $data['stats'] = $model->getProjectStats();
        $data['playerstats'] = $model->getMatchStats();
        $data['staffstats'] = $model->getMatchStaffStats();
        return $data;
    }
}
