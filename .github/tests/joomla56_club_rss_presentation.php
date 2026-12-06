<?php
/**
 * Render Joomla 5/6 club RSS layouts with malformed and valid feed fixtures.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
declare(strict_types=1);

namespace Joomla\CMS\Language {
    final class Text {
        /** Return the translation key in the isolated test. @param string $key Translation key. @return string Key. */
        public static function _(string $key): string { return $key; }
    }
}
namespace Joomla\CMS\HTML {
    final class HTMLHelper {
        /** Simulate the string truncation helper. @param string $key Helper name. @param string $text Text. @param int $limit Maximum length. @return string Text. */
        public static function _(string $key, string $text, int $limit): string { return substr($text, 0, $limit); }
    }
}
namespace {
    define('_JEXEC', 1);
    require dirname(__DIR__, 2) . '/site/src/Helper/RssPresentationHelper.php';

    use Diddipoeler\Component\SportsManagement\Site\Helper\RssPresentationHelper as Rss;

    /** Fail on a broken rendering invariant. @param bool $ok Condition. @param string $message Error. @return void */
    function requireRss(bool $ok, string $message): void {
        if (!$ok) { throw new RuntimeException($message); }
    }

    /** Render a layout in the context of a minimal view fixture. */
    final class RssViewFixture {
        public array $overallconfig = [];
        public mixed $rssfeeditems = null;
        public mixed $rssfeedoutput = null;
        public bool $feedItemTitle = true;
        public bool $feedTitle = true;
        public bool $feedItemDate = true;
        public bool $feedItemDescription = true;
        public bool $feedItemReadMore = true;

        /**
         * Include the real shipped layout and collect its HTML.
         * @param string $layout Layout basename.
         * @return string Rendered HTML.
         */
        public function render(string $layout): string {
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/site/tmpl/clubinfo/' . $layout . '.php';
                return (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
        }
    }

    set_error_handler(static function (int $level, string $message): never {
        throw new ErrorException($message, 0, $level);
    });
    requireRss(Rss::number(0, 1, 1, 6) === 1, 'Zero columns accepted');
    requireRss(Rss::number([], 1, 1, 6) === 1, 'Array setting accepted');
    requireRss(Rss::number('99999', 1, 1, 6) === 6, 'Columns not capped');
    foreach (['javascript:alert(1)', '//example.invalid', 'https://user:pass@example.invalid', "https://example.invalid/\nfoo", [], null] as $url) {
        requireRss(Rss::url($url) === '', 'Invalid URL accepted');
    }
    requireRss(Rss::description('one two three', 2) === 'one two…', 'Word limit failed');

    $view = new RssViewFixture();
    foreach (['default_rssfeed', 'default_rssfeed-table', 'default_rssfeed_4'] as $layout) {
        $view->render($layout);
    }
    $item = (object) [
        'title' => 'Home & Away',
        'uri' => 'javascript:alert(1)',
        'description' => '<img src=x onerror=alert(1)>Match news',
    ];
    $view->overallconfig = ['rssitems_colums' => 0, 'rssitems' => 3, 'rssitemdesc' => true, 'rsstitle' => true];
    $view->rssfeeditems = [false, (object) ['title' => 'Club news', 'items' => [null, $item]]];
    $html = $view->render('default_rssfeed');
    requireRss(str_contains($html, 'Home &amp; Away') && str_contains($html, 'Match news'), 'Grid dropped valid content');
    requireRss(!str_contains($html, 'javascript:') && !str_contains($html, 'onerror='), 'Grid emitted unsafe markup');
    requireRss(substr_count($html, '<tr ') === substr_count($html, '</tr>'), 'Grid row not closed');

    $view->rssfeedoutput = [null, (object) [
        'itemTitle' => 'Club & Team',
        'itemLink' => 'https://example.invalid/news?a=1&b=2',
        'feedImageSrc' => 'javascript:alert(1)',
        'itemDescription' => '<img src=x onerror=alert(1)>Report',
    ]];
    $html = $view->render('default_rssfeed-table');
    requireRss(str_contains($html, 'Club &amp; Team') && str_contains($html, 'a=1&amp;b=2'), 'Table lost valid content');
    requireRss(!str_contains($html, 'javascript:') && !str_contains($html, 'onerror='), 'Table emitted unsafe markup');
    requireRss(substr_count($html, '<tr>') === substr_count($html, '</tr>'), 'Table row not closed');

    $view->rssfeeditems = [null, $item, (object) ['title' => [], 'content' => []]];
    $html = $view->render('default_rssfeed_4');
    requireRss(str_contains($html, 'Home &amp; Away') && str_contains($html, 'Match news'), 'Native feed lost valid content');
    requireRss(!str_contains($html, 'javascript:') && !str_contains($html, 'onerror='), 'Native feed emitted unsafe markup');
    restore_error_handler();
    echo "Club RSS presentation regressions passed.\n";
}
