<?php
/**
 * Standalone regression test for shared match report data preparation.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);

define('_JEXEC', 1);
require __DIR__ . '/../site/src/Service/MatchReportDataService.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportDataService;

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$model = new class {
    public array $calls = [];
    public ?object $match = null;

    public function __call(string $name, array $args): mixed
    {
        $this->calls[] = [$name, $args];
        return match ($name) {
            'getMatchData' => $this->match,
            'getProjectTeamById' => (object) ['id' => $args[0], 'club_id' => 0],
            'getMatchArticle', 'getRound' => null,
            'getClubinfo', 'getPlayground' => throw new RuntimeException('Unexpected invalid ID lookup'),
            default => [],
        };
    }
};
$service = new MatchReportDataService();
$project = (object) ['category_id' => 0];
$empty = $service->load($model, 0, $project, []);
$check($model->calls === [], 'Invalid fixture ID must not call model.');
$check($empty['match'] === null && $empty['team1'] === null && $empty['stats'] === [], 'Missing defaults.');
$service->load($model, 10, null, []);
$check($model->calls === [], 'Missing project must not call model.');
$missing = $service->load($model, 10, $project, []);
$check($model->calls === [['getMatchData', [10]]], 'Missing fixture must stop further retrieval.');
$check(array_keys($missing) === array_keys($empty), 'Missing fixture changed data structure.');
$model->calls = [];
$model->match = (object) ['projectteam1_id' => 5, 'projectteam2_id' => 0, 'playground_id' => 0];
$partial = $service->load($model, 10, $project, ['sort_events_desc' => true]);
$check($partial['team1']->id === 5 && $partial['team2'] === null, 'Partial team data lost.');
$check($partial['team1_club'] === null && $partial['playground'] === null, 'Missing optional objects not null.');
$check(in_array(['getMatchEvents', [10, true, true]], $model->calls, true), 'Event sorting option lost.');
$check(!in_array(['getProjectTeamById', [0]], $model->calls, true), 'Invalid team queried.');
echo "Match report data service regression checks passed.\n";
