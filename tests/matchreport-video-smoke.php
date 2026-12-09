<?php
/**
 * Standalone regression test for safe match report video URLs.
 * @version 5.6.0
 * @license GNU General Public License version 2 or later
 */
declare(strict_types=1);
define('_JEXEC', 1);
require __DIR__ . '/../site/src/Service/MatchReportExtendedService.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchReportExtendedService;

$id = 'AbCdEf123_4';
$expected = 'https://www.youtube-nocookie.com/embed/' . $id;
$valid = [
    'https://www.youtube.com/watch?v=' . $id,
    'https://youtu.be/' . $id,
    'https://m.youtube.com/watch?v=' . $id,
    'https://www.youtube.com/shorts/' . $id,
    'https://www.youtube.com/live/' . $id,
    'https://www.youtube-nocookie.com/embed/' . $id,
];
$invalid = [
    null, [], 42, '', 'javascript:alert(1)',
    'https://youtube.com.example.org/watch?v=' . $id,
    'https://youtube.com@evil.example/watch?v=' . $id,
    'https://user@youtube.com/watch?v=' . $id,
    'https://youtube.com:8080/watch?v=' . $id,
    'https://youtube.com/watch?v[]=abc',
    'https://youtu.be/short',
    "https://youtu.be/" . $id . "\n",
    'https://youtu.be/' . $id . '/other',
];
foreach ($valid as $index => $value) {
    if (MatchReportExtendedService::videoUrl($value) !== $expected) {
        throw new RuntimeException('Valid video case failed: ' . $index);
    }
}
foreach ($invalid as $index => $value) {
    if (MatchReportExtendedService::videoUrl($value) !== '') {
        throw new RuntimeException('Invalid video case accepted: ' . $index);
    }
}
echo (count($valid) + count($invalid)) . " video URL cases passed.\n";
