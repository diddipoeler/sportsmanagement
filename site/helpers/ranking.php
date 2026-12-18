<?php
/**
 * Historical ranking engine compatibility entry point.
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
\defined('_JEXEC') or die;

if (!class_exists('JSMRankingTeamClass', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRankingTeamClass::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Ranking/JSMRankingTeamClass.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRankingTeamClass::class, 'JSMRankingTeamClass');
}

if (!class_exists('JSMRanking', false)) {
    if (!class_exists(\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking::class, false)) {
        require_once dirname(__DIR__) . '/src/Legacy/Ranking/JSMRanking.php';
    }
    class_alias(\Diddipoeler\Component\SportsManagement\Site\Legacy\Ranking\JSMRanking::class, 'JSMRanking');
}
