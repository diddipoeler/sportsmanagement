<?php
/**
 * Verify the historical prediction class and the native class share static state.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Joomla\CMS\MVC\Model {
    class BaseDatabaseModel {}
}
namespace {
    use Diddipoeler\Component\SportsManagement\Site\Model\PredictionModel;

    define('_JEXEC', 1);
    $root = dirname(__DIR__, 2);
    if (is_file($root . '/site/models/prediction.php')) {
        throw new \RuntimeException('Historical prediction bridge should be retired.');
    }
    require_once $root . '/site/src/Legacy/LegacySiteModelAliases.php';
    \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::register();
    \Diddipoeler\Component\SportsManagement\Site\Legacy\LegacySiteModelAliases::register();
    if (!class_exists('sportsmanagementModelPrediction')) {
        throw new \RuntimeException('Historical prediction alias did not load.');
    }

    if ((new \ReflectionClass('sportsmanagementModelPrediction'))->getName() !== PredictionModel::class) {
        throw new \RuntimeException('Historical class does not resolve to the native implementation.');
    }
    \sportsmanagementModelPrediction::$predictionGameID = 42;
    if (PredictionModel::$predictionGameID !== 42) {
        throw new \RuntimeException('Prediction state is not shared between class names.');
    }
    PredictionModel::$roundID = 14;
    if (\sportsmanagementModelPrediction::$roundID !== 14) {
        throw new \RuntimeException('Native prediction state is not visible to historical callers.');
    }
    $rating = \sportsmanagementModelPrediction::createRatingObject(1, 5, 3, 2, 1);
    $result = PredictionModel::createResultsObject(3, 2, true, 3, 2, false, 0, 0, 14);
    if ($rating->points_correct_result !== 5 || $rating->points_correct_diff !== 3
        || $result->team1_result !== 3 || $result->matchRoundId !== 14) {
        throw new \RuntimeException('Prediction results/rating data changed.');
    }
    echo "Prediction model alias and data tests passed.\n";
}
