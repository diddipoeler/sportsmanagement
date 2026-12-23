<?php
/**
 * Test native MediaWiki rendering and publishing without an external network.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

use Diddipoeler\Component\SportsManagement\Site\Service\MediaWikiPublisher;
use Diddipoeler\Component\SportsManagement\Site\Service\RankingWikiExport;

define('_JEXEC', 1);
$root = dirname(__DIR__, 2);
require $root . '/site/src/Helper/RankingPresentationHelper.php';
require $root . '/site/src/Service/RankingWikiExport.php';
require $root . '/site/src/Service/MediaWikiPublisher.php';

/** Assert a native export contract, reporting the exact failing behavior. */
function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$project = (object) ['name'=>'League & Cup', 'projectinfo'=>'Historical info', 'season_name'=>'2026'];
$teams = [
    17=>(object) ['projectteamid'=>17,'name'=>'A | B'],
    42=>(object) ['projectteamid'=>42,'name'=>'C'],
];
$presentation = [
    'activeRanking'=>[0=>[
        42=>(object) ['rank'=>2,'name'=>'C','cnt_matches'=>1,'cnt_lost'=>1,'sum_team2_result'=>2],
        17=>(object) ['_finaltablerank'=>1,'_name'=>'A | B','clubname'=>'Club A','cnt_matches'=>1,'cnt_won'=>1,'sum_team1_result'=>2,'sum_points'=>3],
    ]],
    'colors'=>[['from'=>1,'to'=>1,'color'=>'#aabbcc']],
];
$results = [
    (object) ['projectteam1_id'=>17,'projectteam2_id'=>42,'e1'=>2,'e2'=>0],
    (object) ['projectteam1_id'=>17,'projectteam2_id'=>42,'e1'=>1,'e2'=>1],
    null,
];

$text = RankingWikiExport::build($project,$presentation,$teams,$results);
verify(str_contains($text,'League &amp; Cup') && str_contains($text,'Historical info'), 'Project data missing.');
verify(str_contains($text,'[[Club A|<span style="background-color: #aabbcc;">A &#124; B</span>]]'), 'Escaped ranking label or color missing.');
verify(strpos($text,'|1||') < strpos($text,'|2||'), 'Ranking order is not retained.');
verify(str_contains($text,'|A &#124; B||---||2-0<br>1-1'), 'Multiple cross-table scores missing.');
verify(str_contains($text,'|C||||---'), 'Matrix diagonal or empty score missing.');
verify(str_contains($text,'[[Kategorie:Tabellen Saison 2026]]'), 'Season category missing.');
verify(!str_contains(RankingWikiExport::build((object)[],[],[],[]),'Kategorie:'), 'Missing optional metadata must not create blank categories.');
verify(array_keys($presentation['activeRanking'][0]) === [42,17], 'Export altered ranking data.');

$calls = [];
$transport = static function (string $url, ?array $data) use (&$calls): array {
    $calls[] = [$url,$data];
    return match (count($calls)) {
        1=>['query'=>['tokens'=>['logintoken'=>'login-token']]],
        2=>['login'=>['result'=>'Success']],
        3=>['query'=>['tokens'=>['csrftoken'=>'edit-token']]],
        4=>['edit'=>['result'=>'Success','pageid'=>42]],
        default=>throw new RuntimeException('Unexpected API request.'),
    };
};
$result = MediaWikiPublisher::publish('https://wiki.example.invalid/api.php','fixture-user','fixture-password','League',$text,$transport);
verify(count($calls) === 4 && $result['pageid'] === 42, 'Expected exactly four authenticated API calls.');
verify($calls[0][1] === null && $calls[2][1] === null && $calls[1][1]['lgtoken'] === 'login-token', 'Incorrect login/token sequence.');
verify($calls[3][1]['assert'] === 'user' && $calls[3][1]['text'] === $text, 'Edit must assert login and retain content.');

foreach (['http://wiki.example.invalid/api.php','https://user@wiki.example.invalid/api.php','https://wiki.example.invalid/api.php#fragment'] as $url) {
    $called = false;
    try {
        MediaWikiPublisher::publish($url,'user','pass','League',$text,static function () use (&$called): array {
            $called = true;
            return [];
        });
        throw new LogicException('Invalid URL was accepted.');
    } catch (RuntimeException) {
        verify(!$called,'Invalid endpoint performed a request.');
    }
}
foreach ([
    [[]],
    [['query'=>['tokens'=>['logintoken'=>'login-token']]],['login'=>['result'=>'Failed']]],
    [['query'=>['tokens'=>['logintoken'=>'login-token']]],['login'=>['result'=>'Success']],['query'=>['tokens'=>['csrftoken'=>'+\\']]]],
    [['query'=>['tokens'=>['logintoken'=>'login-token']]],['login'=>['result'=>'Success']],['query'=>['tokens'=>['csrftoken'=>'edit-token']]],['error'=>['code'=>'permissiondenied']]],
] as $responses) {
    $requests = 0;
    try {
        MediaWikiPublisher::publish('https://wiki.example.invalid/api.php','user','pass','League',$text,
            static function () use (&$requests,$responses): array { return $responses[$requests++] ?? []; });
        throw new LogicException('API failure accepted.');
    } catch (RuntimeException) {
        verify($requests === count($responses),'Publisher continued after an API failure.');
    }
}
$category = RankingWikiExport::seasonCategory((object) ['season_name' => '1973/74']);
verify($category === [
    'title' => 'Kategorie:Tabellen Saison 1973/74',
    'text' => '[[Datei:Saison_1973-74.png|mini|alternativtext={{FULLPAGENAME}}|{{FULLPAGENAME}}]]',
], 'Season category title or image incorrect.');
verify(RankingWikiExport::seasonCategory((object) []) === null, 'Missing season must not create a category.');
foreach ([['edit'=>['result'=>'Success']], ['error'=>['code'=>'articleexists']], ['error'=>['code'=>'permissiondenied']]] as $response) {
    $calls = [];
    $failed = false;
    try {
        MediaWikiPublisher::publish('https://wiki.example.invalid/api.php', 'user', 'pass', 'League', $text,
            static function (string $url, ?array $data) use (&$calls, $response): array {
                $calls[] = $data;
                return match (count($calls)) {
                    1 => ['query'=>['tokens'=>['logintoken'=>'login-token']]],
                    2 => ['login'=>['result'=>'Success']],
                    3 => ['query'=>['tokens'=>['csrftoken'=>'edit-token']]],
                    4 => ['edit'=>['result'=>'Success']],
                    5 => $response,
                    default => throw new RuntimeException('Unexpected API request.'),
                };
            }, $category);
    } catch (RuntimeException) {
        $failed = true;
    }
    verify($failed === (($response['error']['code'] ?? '') === 'permissiondenied'), 'Incorrect category error handling.');
    verify(count($calls) === 5 && $calls[4]['title'] === $category['title']
        && $calls[4]['text'] === $category['text'] && $calls[4]['createonly'] === '1'
        && $calls[4]['token'] === 'edit-token', 'Category must use the same session and preserve existing pages.');
}
restore_error_handler();
echo "Native MediaWiki export, matrix and authenticated publication contracts passed.\n";
