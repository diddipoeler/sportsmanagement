<?php
/**
 * Regression test: project media manager URL, dialog buttons and fallback.
 */

namespace Joomla\CMS\Language {
    final class Text
    {
        public static function _(string $key): string
        {
            return match ($key) {
                'COM_SPORTSMANAGEMENT_ADMIN_PROJECTS_PROJECTSPICTURE' => 'Projektbilder',
                'JCLOSE' => 'Schließen',
                default => throw new \RuntimeException('Unexpected language key: ' . $key),
            };
        }
    }
}

namespace Joomla\CMS\Router {
    final class Route
    {
        public static function _(string $url, bool $xhtml = true): string
        {
            return $xhtml ? str_replace('&', '&amp;', $url) : $url;
        }
    }
}

namespace {
    define('_JEXEC', 1);
    define('PROJECT_LAYOUT', dirname(__DIR__, 2) . '/admin/tmpl/projects');

    function check(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new \RuntimeException($message);
        }
    }

    function renderMedia(int $id): string
    {
        ob_start();
        require PROJECT_LAYOUT . '/default_projectmedia.php';

        return ob_get_clean();
    }

    function attribute(string $html, string $name): string
    {
        check((bool) preg_match('/\b' . preg_quote($name, '/') . '="([^"]*)"/', $html, $matches), 'Missing attribute ' . $name);

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    function query(string $url): array
    {
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $params);

        return $params;
    }

    foreach ([17, 29] as $id) {
        $html = renderMedia($id);
        $dialog = json_decode(attribute($html, 'data-joomla-dialog'), true, 512, JSON_THROW_ON_ERROR);
        $expected = [
            'option' => 'com_media',
            'view' => 'media',
            'path' => 'local-images:/com_sportsmanagement/database/projectimages/' . $id,
        ];
        check(query(attribute($html, 'href')) === $expected, 'Fallback must open the correct project in the full media manager');
        check(query($dialog['src']) === $expected + ['tmpl' => 'component'], 'Dialog must open the correct project with the component template');
        check(attribute($html, 'target') === '_blank', 'Non-JavaScript fallback must preserve the project list');
        check(attribute($html, 'aria-haspopup') === 'dialog', 'Dialog trigger needs its accessibility hint');
        check($dialog['popupType'] === 'iframe', 'Expected native iframe dialog');
        check($dialog['textHeader'] === 'Projektbilder – #' . $id, 'Expected project-specific title');
        check(count($dialog['popupButtons']) === 2, 'Expected header and footer close buttons');
        check($dialog['popupButtons'][0]['location'] === 'header', 'Expected close icon in header');
        check($dialog['popupButtons'][0]['ariaLabel'] === 'Schließen', 'Expected accessible close icon label');
        check($dialog['popupButtons'][1]['label'] === 'Schließen', 'Expected visible close button');
        foreach ($dialog['popupButtons'] as $button) {
            check(array_key_exists('dialogClose', $button['data']), 'Each close button must call native dialog close');
        }
        check(!str_contains($html, 'data-reload-on-close'), 'Closing must not reset unsaved list edits');
        check(!str_contains($html, 'data-close-on-message'), 'A media event must not auto-close the manager');
    }

    check(renderMedia(0) === '', 'Invalid project ID must not open the media root');
    check(renderMedia(-1) === '', 'Negative project ID must not open the media root');
    check(str_contains(file_get_contents(PROJECT_LAYOUT . '/default.php'), "useScript('joomla.dialog-autocreate')"), 'Native dialog asset must be enabled');
    check(str_contains(file_get_contents(PROJECT_LAYOUT . '/default_data.php'), "require __DIR__ . '/default_projectmedia.php'"), 'Native projects list must render the project media trigger');

    echo "Project media dialog regression checks passed.\n";
}
