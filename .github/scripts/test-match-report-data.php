<?php
/**
 * Verify the match report data contract without a Joomla application.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') || define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Service/MatchReportDataService.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportDataService;

$model = new class {
    public array $calls = [];
    public bool $missing = false;
    /** Capture model calls and return representative match report data. */
    public function __call(string $name, array $args): mixed
    {
        $this->calls[] = [$name, $args];
        return match ($name) {
            'getMatchData' => $this->missing ? null : (object) [
                'id' => 42, 'new_match_id' => 43, 'old_match_id' => 41,
                'content_id' => 9, 'projectteam1_id' => 10,
                'projectteam2_id' => 20, 'playground_id' => 8,
            ],
            'getMatchText' => (object) ['text' => 'Match ' . $args[0]],
            'getProjectTeamById' => $args[0] === 10 ? (object) ['club_id' => 5] : null,
            'getClubinfo' => (object) ['id' => $args[0]],
            'getMatchArticle' => (object) ['id' => $args[0]],
            'getRound' => (object) ['id' => 3],
            'getPlayground' => (object) ['id' => $args[0]],
            default => [],
        };
    }
};
$service = new MatchReportDataService();
$project = (object) ['category_id' => 6];
foreach ([[0, $project], [42, null]] as [$id, $context]) {
    $data = $service->load($model, $id, $context, []);
    if ($data['match'] !== null || $model->calls !== []) {
        throw new RuntimeException('Invalid report context reached the model.');
    }
}
$model->missing = true;
$data = $service->load($model, 42, $project, []);
if ($data['match'] !== null || $data['matchsingle'] !== []
    || $data['newmatchtext'] !== '' || $data['oldmatchtext'] !== ''
    || $model->calls !== [['getMatchData', [42]]]) {
    throw new RuntimeException('Missing match must not load dependent data.');
}
$model->missing = false;
$model->calls = [];
$data = $service->load($model, 42, $project, ['sort_events_desc' => 1]);
if ($data['match']->id !== 42 || $data['newmatchtext'] !== 'Match 43'
    || $data['oldmatchtext'] !== 'Match 41' || $data['team1_club']->id !== 5
    || $data['team2'] !== null || $data['team2_club'] !== null
    || $data['playground']->id !== 8 || $data['match_article']->id !== 9) {
    throw new RuntimeException('Unexpected report data contract.');
}
foreach ([
    ['getMatchArticle', [9, 42, 6]], ['getMatchEvents', [42, true, true]],
    ['getMatchPositions', ['player']], ['getMatchPositions', ['staff']],
    ['getMatchPositions', ['referee']], ['getMatchPersons', ['player']],
    ['getMatchPersons', ['staff']], ['getMatchReferees', [42]],
    ['getMatchCommentary', [42]], ['getMatchSubstitutions', [42]],
    ['getProjectStats', []], ['getMatchStats', []], ['getMatchStaffStats', []],
] as $expected) {
    if (!in_array($expected, $model->calls, true)) {
        throw new RuntimeException('Missing report model call: ' . $expected[0]);
    }
}
$model->calls = [];
$service->load($model, 42, $project, []);
if (!in_array(['getMatchEvents', [42, true, false]], $model->calls, true)) {
    throw new RuntimeException('Default event order changed.');
}
echo "Match report data preparation passed.\n";
