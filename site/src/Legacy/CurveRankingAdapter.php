<?php
/**
 * SportsManagement Joomla 5/6 file metadata.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Diddipoeler\Component\SportsManagement\Site\Legacy;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking;

use Diddipoeler\Component\SportsManagement\Site\Model\SportsManagementProjectModel;

/**
 * Calculate curve rankings with the namespaced ranking engine.
 *
 * Retain only the project facade required by historical sport extensions.
 */
final class CurveRankingAdapter
{
    /**
     * Calculate cumulative ranking positions for each requested round.
     * @return array<int, array<int, object>> Rankings keyed by round id.
     */
    public static function getRankings(
        SportsManagementProjectModel $model,
        object $project,
        array $rounds,
        int $divisionId,
        int $databaseSelector
    ): array {
        if ($rounds === []) {
            return [];
        }

        RankingProjectFacade::setModel($model);
        if (!class_exists('sportsmanagementModelProject', false)) {
            class_alias(RankingProjectFacade::class, 'sportsmanagementModelProject');
        }

        if (!class_exists(JSMRanking::class)) {
            return [];
        }

        $ranking = JSMRanking::getInstance($project, $databaseSelector);
        if (!$ranking) {
            return [];
        }

        $ranking->setProjectId((int) ($project->id ?? 0), $databaseSelector);
        $firstRoundId = (int) ($rounds[0]->id ?? 0);
        if ($firstRoundId <= 0) {
            return [];
        }

        $rankings = [];
        foreach ($rounds as $round) {
            $roundId = (int) ($round->id ?? 0);
            if ($roundId <= 0) {
                continue;
            }

            $rankings[$roundId] = (array) $ranking->getRanking(
                $firstRoundId,
                $roundId,
                $divisionId,
                $databaseSelector
            );
        }

        return $rankings;
    }
}
