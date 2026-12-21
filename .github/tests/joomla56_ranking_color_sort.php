<?php
/**
 * Joomla 5/6 regression test for shared ranking colour rules and legacy sorting.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
}

namespace Joomla\CMS\Language {
    final class Text
    {
        /** Return the fixture translation key instead of loading language files. */
        public static function _(string $key): string { return $key; }
    }
}

namespace Joomla\Registry {
    final class Registry
    {
        private array $data = [];

        /** Decode fixture division configuration in the same JSON format as Joomla. */
        public function loadString(string $json): void
        {
            $this->data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        }

        /** Expose the stored fixture values as an associative array. */
        public function toArray(): array { return $this->data; }
    }
}

namespace Diddipoeler\Component\SportsManagement\Site\Model {
    class SportsManagementProjectModel {}
}

namespace {
    use Diddipoeler\Component\SportsManagement\Site\Helper\RankingLegendHelper;
    use Diddipoeler\Component\SportsManagement\Site\Helper\RankingPresentationHelper;
    use Diddipoeler\Component\SportsManagement\Site\Model\ProjectLegacyModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\RankingLegacyModel;
    use Diddipoeler\Component\SportsManagement\Site\Model\RankingModel;
    use Diddipoeler\Component\SportsManagement\Site\Service\RankingColorRules;
    use Diddipoeler\Component\SportsManagement\Site\Service\RankingDataLoader;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2) . '/site/src/';
    foreach ([
        'Helper/RankingPresentationHelper.php', 'Helper/RankingLegendHelper.php',
        'Service/RankingColorRules.php', 'Service/RankingDataLoader.php',
        'Model/RankingModel.php', 'Model/RankingLegacyModel.php', 'Model/ProjectLegacyModel.php',
    ] as $file) {
        require $root . $file;
    }

    /** Fail on a PHP warning or deprecation instead of silently accepting it. */
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });

    /** Assert a ranking or legend contract with a meaningful failure message. */
    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    $valid = '1,2,#abcd12,Promotion;3,4,red,Relegation';
    $native = RankingColorRules::parse($valid);
    check(count($native) === 2, 'Expected both valid native colour ranges.');
    check(RankingColorRules::legacy($valid) === $native, 'Valid rules must be identical.');
    $mixed = ' 1, 2, red, A, B ;broken;3,4,blue,C';
    $tolerant = RankingColorRules::parse($mixed);
    check(count($tolerant) === 2 && $tolerant[0]['description'] === 'A, B', 'Native rule parser lost valid fields.');
    check(RankingColorRules::legacy($mixed) === [['from'=>'','to'=>'','color'=>'','description'=>'']], 'Historical empty sentinel changed.');
    check(RankingColorRules::legacy('1,2,red,A;bad;3,4,blue,C') === RankingColorRules::parse('1,2,red,A'), 'Historical parser must stop at malformed entries.');
    check(RankingColorRules::parse(null) === [], 'Malformed native configuration must be empty.');
    $loader = (new ReflectionClass(RankingDataLoader::class))->newInstanceWithoutConstructor();
    check((new ReflectionMethod(RankingDataLoader::class, 'parseColors'))->invoke($loader, $mixed) === $tolerant, 'Loader did not delegate.');
    $model = (new ReflectionClass(RankingModel::class))->newInstanceWithoutConstructor();
    check($model->parseColors($valid) === $native && ProjectLegacyModel::getColors($valid) === $native, 'Historical model parser changed.');

    $low = (object) [
        '_name'=>'alpha', 'rank'=>7, 'cnt_matches'=>5, 'cnt_won'=>1, 'cnt_draw'=>1,
        'cnt_lost'=>1, 'cnt_wot'=>1, 'cnt_wso'=>1, 'cnt_lot'=>1, 'cnt_lso'=>1,
        'sum_team1_result'=>2, 'sum_team2_result'=>2, 'diff_team_legs'=>2,
        'legsRatio'=>1.1, 'diff_team_results'=>2, 'sum_points'=>2.1, 'team'=>(object)['start_points'=>2],
        'bonus_points'=>2, 'penalty_points'=>2, 'neg_points'=>2, 'pointsRatio'=>1.1,
    ];
    $high = (object) [
        '_name'=>'Beta', 'rank'=>2, 'cnt_matches'=>9, 'cnt_won'=>5, 'cnt_draw'=>2,
        'cnt_lost'=>2, 'cnt_wot'=>2, 'cnt_wso'=>2, 'cnt_lot'=>2, 'cnt_lso'=>2,
        'sum_team1_result'=>3, 'sum_team2_result'=>3, 'diff_team_legs'=>3,
        'legsRatio'=>1.2, 'diff_team_results'=>3, 'sum_points'=>2.2, '_startpoints'=>3,
        'bonus_points'=>3, 'penalty_points'=>3, 'neg_points'=>3, 'pointsRatio'=>1.2,
    ];
    $rows = [42=>$high, 17=>$low];
    foreach ([
        'played', 'teamName', 'won', 'draw', 'loss', 'wot', 'wso', 'lot', 'lso', 'winpct',
        'quot', 'goalsp', 'goalsfor', 'goalsagainst', 'legsdiff', 'legsratio', 'diff',
        'points', 'start', 'bonus', 'penaltypoints', 'negpoints', 'pointsratio',
    ] as $order) {
        $callback = [RankingLegacyModel::class, $order . 'Cmp'];
        check($callback($low,$high) === -1 && $callback($high,$low) === 1 && $callback($low,$low) === 0, 'Invalid comparator: ' . $order);
        $direct = $rows;
        uasort($direct, $callback);
        check(array_keys($direct) === [17,42], 'Historical callback failed: ' . $order);
        check(array_keys(RankingPresentationHelper::sortLegacy($rows, $order, 'ASC')) === [17,42], 'Legacy ASC failed: ' . $order);
        check(array_keys(RankingPresentationHelper::sortLegacy($rows, $order, 'DESC')) === [42,17], 'Legacy DESC failed: ' . $order);
    }

    check(RankingPresentationHelper::sortLegacy($rows,'','ASC') === $rows, 'Unexpected default sort.');
    check(array_keys(RankingPresentationHelper::sortLegacy($rows,'','DESC')) === [17,42], 'Default reverse behavior changed.');
    check(array_keys(RankingPresentationHelper::sort($rows,'pointsratio','ASC')) === [17,42], 'Native fractional sorting failed.');
    check($high->rank === 2 && $low->rank === 7, 'Presentation sort changed computed ranks.');

    $project = (object) ['fav_team'=>17, 'fav_team_color'=>'#123456'];
    $html = RankingLegendHelper::render($native, null, $project);
    check(str_contains($html, '#abcd12') && str_contains($html, 'COM_SPORTSMANAGEMENT_RANKING_FAVTEAM'), 'Missing legend or favorite.');
    check(!str_contains(RankingLegendHelper::render($native, null, $project, false), 'FAVTEAM'), 'Favorite should be suppressed for curve.');
    $html = RankingLegendHelper::render([['color'=>'red;display:none','description'=>'A & B']]);
    check(!str_contains($html,'display:none') && str_contains($html,'A &amp; B'), 'Unsafe legend rendering.');
    $division = (object) ['name'=>'North & South','rankingparams'=>'{"rankingparams":{"1":["1","2","blue","Promotion"]}}'];
    $html = RankingLegendHelper::render([], [$division], $project);
    check(str_contains($html,'North &amp; South') && str_contains($html,'background-color:blue') && str_contains($html,'Promotion'), 'Division legend failed.');
    check(RankingLegendHelper::render([], null, null) === '', 'Missing project context should be harmless.');
    restore_error_handler();
    echo "Ranking colour rules, legend and 23 legacy sorting callbacks passed.\n";
}
