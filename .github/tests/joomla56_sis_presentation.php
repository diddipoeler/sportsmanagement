<?php
/**
 * Regression tests for Joomla 5/6 SIS presentation and date boundaries.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Helper/SisPresentationHelper.php';

use Diddipoeler\Component\SportsManagement\Site\Helper\SisPresentationHelper as Sis;

/**
 * Check one presentation invariant without relying on PHP assertion settings.
 * @param bool $condition Expected invariant.
 * @param string $message Regression failure.
 * @return void
 */
function requireSis(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

set_error_handler(static function (int $level, string $message): never {
    throw new ErrorException($message, 0, $level);
});

foreach (['2024-02-29', '29.02.2024'] as $date) {
    requireSis(Sis::date($date)?->format('Y-m-d') === '2024-02-29', 'Leap date rejected');
}
foreach (['2026-02-29', '31.04.2026', '', '2026-01-01 ', "2026-01-0\0", '2026-13-01'] as $date) {
    requireSis(Sis::date($date) === null, 'Invalid date accepted');
}
foreach ([null, [], true, '0000', '26', '2026x'] as $year) {
    requireSis(Sis::yearEnd($year) === null, 'Invalid year accepted');
}
requireSis(Sis::yearEnd(2027)?->format('Y-m-d') === '2027-01-01', 'Year boundary changed');
requireSis(Sis::time('19:30:45') === '19:30', 'Time conversion failed');
foreach (['24:00', '12:60', '<script>', '12:00:99', ''] as $time) {
    requireSis(Sis::time($time) === '', 'Invalid time accepted');
}
foreach (['javascript:alert(1)', '//example.invalid', 'https://user:pass@example.invalid', "/\ninvalid", '/\\example.invalid', [], null] as $url) {
    requireSis(Sis::link($url, 'test') === '', 'Unsafe link accepted');
}
requireSis(Sis::link('/index.php?a=1&b=2', '<Team>') === '<a href="/index.php?a=1&amp;b=2">&lt;Team&gt;</a>', 'HTML link encoding failed');
requireSis(Sis::escape(['bad']) === '', 'Compound input not rejected');
requireSis(Sis::escape('<script>') === '&lt;script&gt;', 'XML text escaped incorrectly');
$map = Sis::mapLink('A & B', 'Köln');
requireSis(str_contains($map, 'query=A%20%26%20B%2C%20K%C3%B6ln') && str_contains($map, 'rel="noopener noreferrer"'), 'Map URL encoding failed');
requireSis(Sis::mapLink('', '') === '', 'Empty map address linked');
requireSis(str_contains(Sis::calendarLink('https://example.invalid/joomla/', 'cal/ics', 'club', 2026), '/joomla/cal/ics/club-spiele_2026.ics'), 'Valid calendar link failed');
foreach (['../private', 'https://example.invalid', 'cal/../../private', 'cal%2fics'] as $path) {
    requireSis(Sis::calendarLink('https://example.invalid/', $path, 'club', 2026) === '', 'Unsafe calendar path accepted');
}
restore_error_handler();
echo "SIS presentation regressions passed.\n";
