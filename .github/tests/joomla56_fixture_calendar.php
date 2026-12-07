<?php
declare(strict_types=1);
define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Helper/FixtureCalendarHelper.php';
use Diddipoeler\Component\SportsManagement\Site\Helper\FixtureCalendarHelper;
$project = (object) ['name' => 'Liga', 'timezone' => 'Europe/Berlin', 'game_regular_time' => 90, 'game_parts' => 2, 'halftime' => 15];
$match = (object) ['id' => 7, 'match_date' => '2026-12-07 20:00:00', 'home_name' => str_repeat('Ä', 45), 'away_name' => "A;B,\nC", 'playground_name' => 'Arena'];
$bad = clone $match;
$bad->match_date = '2026-02-31 20:00:00';
$ics = FixtureCalendarHelper::render([$match, $bad], $project, 'test', 0);
$unfolded = str_replace("\r\n ", '', $ics);
if (substr_count($ics, 'BEGIN:VEVENT') !== 1 || !str_contains($ics, 'DTSTART:20261207T190000Z')
    || !str_contains($ics, 'DTEND:20261207T204500Z') || !str_contains($unfolded, 'A\;B\,\nC')) {
    throw new RuntimeException('Calendar content regression.');
}
foreach (explode("\r\n", $ics) as $line) {
    if (strlen($line) > 75 || preg_match('//u', $line) !== 1) {
        throw new RuntimeException('Invalid calendar line folding.');
    }
}
echo "Fixture calendar OK\n";
