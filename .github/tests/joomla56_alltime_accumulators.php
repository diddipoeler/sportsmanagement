<?php
/**
 * Regression coverage for mixed all-time season totals and colour ranges.
 * @version 5.6.0
 * @author diddipoeler
 * @copyright Copyright (C) diddipoeler
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\Component {
    class ComponentHelper
    {
        public static bool $forceCache = false;
        /** Return the isolated component parameter fixture. */
        public static function getParams($component)
        {
            return new class {
                /** Return the configured cache flag or the supplied default. */
                public function get($key, $default = null)
                {
                    return $key === 'force_ranking_cache' ? ComponentHelper::$forceCache : $default;
                }
            };
        }
    }
}
namespace Diddipoeler\Component\SportsManagement\Site\Model {
    abstract class SportsManagementProjectModel {}
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Model/RankingalltimeModel.php';
    $model = new \Diddipoeler\Component\SportsManagement\Site\Model\RankingalltimeModel();
    $cached = (object) ['team_id' => 7, 'use_finally' => 1, 'points_finally' => 65, 'matches_finally' => 34];
    $live = (object) ['team_id' => 7, 'use_finally' => 0, 'points_finally' => 99];
    $second = (object) ['team_id' => 7, 'use_finally' => 1, 'points_finally' => 72, 'matches_finally' => 34];
    foreach ([[$cached, $live, $second], [$live, $second, $cached]] as $rows) {
        $totals = $model->initialiseTeams($rows);
        if ($totals[7]->sum_points !== 137.0 || $totals[7]->cnt_matches !== 68 || isset($rows[0]->sum_points)) {
            throw new \RuntimeException('Mixed season totals or source object preservation failed.');
        }
    }
    $colors = array_values($model->parseColors('1,3,#00ff00,Promotion;bad;4,6,#abc,Relegation'));
    if (count($colors) !== 2 || $colors[1]['description'] !== 'Relegation') {
        throw new \RuntimeException('Colour parsing failed.');
    }
    echo "Mixed season totals and colour parsing passed.\n";
}
