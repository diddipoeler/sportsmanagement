<?php
/**
 * Verify every historical match name format and safe Unicode HTML output.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
defined('_JEXEC') || define('_JEXEC', 1);
require dirname(__DIR__, 2) . '/site/src/Service/MatchNameFormatter.php';

use Diddipoeler\Component\SportsManagement\Site\Service\MatchNameFormatter;

$expected = [
    "Thomas 'Tom' Müller", "Müller, 'Tom' Thomas", "Müller, Thomas 'Tom'",
    'Thomas Müller', 'Müller, Thomas', "'Tom' -  Thomas Müller",
    "'Tom' -  Müller, Thomas", 'Thomas Müller (Tom)', 'T. Müller',
    'Müller, T.', 'Müller', "Thomas 'Tom' M.", 'Tom', 'Thomas M.',
    'Müller Thomas', 'Müller <br /> Thomas', 'Müller <br /> Thomas',
];
foreach ($expected as $format => $name) {
    $actual = MatchNameFormatter::html(null, 'Thomas', 'Tom', 'Müller', $format);
    if (html_entity_decode($actual, ENT_QUOTES, 'UTF-8') !== $name) {
        throw new RuntimeException('Unexpected name format ' . $format . ': ' . $actual);
    }
}
if (MatchNameFormatter::html(null, 'Änne', '', 'Öztürk', 8) !== 'Ä. Öztürk'
    || MatchNameFormatter::html(null, 'Änne', '', 'Öztürk', 13) !== 'Änne Ö.'
    || MatchNameFormatter::html(null, '李', '', '王', 8) !== '李. 王') {
    throw new RuntimeException('Unicode initials are broken.');
}
if (MatchNameFormatter::html('12', '<script>', '"x"', 'A&B', 0)
    !== '12 &lt;script&gt; &#039;&quot;x&quot;&#039; A&amp;B') {
    throw new RuntimeException('Name HTML escaping failed.');
}
if (MatchNameFormatter::html(null, null, [], null, 0) !== ''
    || MatchNameFormatter::html(null, 'Thomas', null, '', 15) !== 'Thomas'
    || MatchNameFormatter::html('12', 'Thomas', '', 'Müller', 99) !== '12') {
    throw new RuntimeException('Missing fields or unknown format handling failed.');
}
echo "All 17 match name formats and Unicode/HTML checks passed.\n";
