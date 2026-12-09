<?php
/**
 * Prepare extended match fields and formation data using native site services.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\ExtendedFormHelper;
use Joomla\Registry\Registry;

final class MatchReportExtendedService
{
    /** Load the extended form, retain the historical registry and prepare both formations. */
    public function load(object $model, object $match): array
    {
        $raw = is_string($match->extended ?? null) ? $match->extended : '';
        $form = ExtendedFormHelper::load($raw, 'match');
        $registry = false;
        if ($form !== false) {
            $registry = new Registry();
            if ($raw !== '') {
                $registry->loadString($raw);
            }
        }
        $home = self::formation($form === false ? null : $form->getValue('formation1'));
        $away = self::formation($form === false ? null : $form->getValue('formation2'));
        $homeSchema = $model->getPlaygroundSchema($home, 'heim');
        $awaySchema = $model->getPlaygroundSchema($away, 'gast');
        return [
            'extended' => $registry,
            'extended2' => $form,
            'formation1' => $home,
            'formation2' => $away,
            'youtube' => self::videoUrl($form === false ? null : $form->getValue('youtube')),
            'schemahome' => is_array($homeSchema) ? $homeSchema : [],
            'schemaaway' => is_array($awaySchema) ? $awaySchema : [],
        ];
    }

    /** Preserve custom scalar formation names and the historical default formation. */
    private static function formation(mixed $value): string
    {
        $name = is_string($value) || is_int($value) ? trim((string) $value) : '';
        return $name !== '' && $name !== '0' && strlen($name) <= 100
            && !preg_match('/[\x00-\x1f\x7f]/', $name) ? $name : '4231';
    }

    /** Accept known YouTube video URLs and convert them into a fixed HTTPS embed URL. */
    public static function videoUrl(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f]/', $value)) {
            return '';
        }
        $parts = parse_url($value);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user'], $parts['pass']) || isset($parts['user']) || isset($parts['port'])) {
            return '';
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $id = '';
        if ($host === 'youtu.be') {
            $id = ltrim($path, '/');
        } elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com',
            'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            if ($path === '/watch') {
                parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? '';
            } elseif (preg_match('~^/(?:embed|shorts|live)/([^/]+)$~D', $path, $match)) {
                $id = $match[1];
            }
        }
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)
            ? 'https://www.youtube-nocookie.com/embed/' . $id : '';
    }
}
