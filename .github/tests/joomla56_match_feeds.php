<?php
/**
 * Joomla 5/6 feed route and historical date regression.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2027 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Router {
    final class Route
    {
        public const TLS_IGNORE = 0;
        /** Capture routing arguments. @param string $url URL. @param bool $xhtml Escape flag. @param int $tls TLS mode. @param bool $absolute Absolute flag. @return string Route. */
        public static function _(string $url, bool $xhtml = true, int $tls = 0, bool $absolute = false): string
        {
            if ($xhtml || !$absolute) {
                throw new \RuntimeException('Feed routing must be absolute and avoid double escaping.');
            }
            return 'https://example.test/' . $url;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Helper/MatchFeedHelper.php';

    $class = \Diddipoeler\Component\SportsManagement\Site\Helper\MatchFeedHelper::class;
    $route = $class::resultsLink(7, 42, 3, 1);
    if ($route !== 'https://example.test/index.php?option=com_sportsmanagement&view=results&p=7&r=42&division=3&cfg_which_database=1') {
        throw new \RuntimeException('Feed route lost the round, division or external database.');
    }
    foreach (['', '0000-00-00 00:00:00', '2026-02-30 12:00:00', '2026-01-01 25:00:00', 'not a date'] as $date) {
        if ($class::date($date, 'Europe/Berlin') !== null) {
            throw new \RuntimeException('Invalid legacy feed date accepted: ' . $date);
        }
    }
    if ($class::date('2026-07-01 10:00:00', 'Europe/Berlin') !== 'Wed, 01 Jul 2026 10:00:00 +0200'
        || $class::date('2026-01-01', 'invalid timezone') !== 'Thu, 01 Jan 2026 00:00:00 +0000') {
        throw new \RuntimeException('Valid feed date or timezone fallback changed.');
    }
    echo "Match feed route and date regressions passed.\n";
}
