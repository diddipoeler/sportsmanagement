<?php
/**
 * Native authenticated MediaWiki API publisher with an isolated HTTP session.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MediaWikiPublisher
{
    /**
     * Publish a page and optionally create a missing category using a configured HTTPS API and an isolated cookie session.
     * Accept an optional test transport to verify API responses without a live wiki.
     * @return array Successful edit metadata, which may omit optional revision IDs.
     */
    public static function publish(string $url, string $username, string $password, string $title, string $text, ?callable $transport = null, ?array $category = null): array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host']) || isset($parts['user'], $parts['pass'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || strlen($url) > 2048
            || $username === '' || $password === '' || trim($title) === '') {
            throw new \RuntimeException('Invalid MediaWiki publishing configuration.');
        }

        if ($transport === null) {
            if (!function_exists('curl_init')) {
                throw new \RuntimeException('MediaWiki publishing requires the PHP cURL extension.');
            }
            $handle = curl_init();
            if ($handle === false) {
                throw new \RuntimeException('MediaWiki HTTP session could not be opened.');
            }
            curl_setopt_array($handle, [
                CURLOPT_COOKIEFILE => '',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);
            $transport = static function (string $endpoint, ?array $data) use ($handle): array {
                curl_setopt($handle, CURLOPT_URL, $endpoint);
                if ($data === null) {
                    curl_setopt($handle, CURLOPT_HTTPGET, true);
                } else {
                    curl_setopt($handle, CURLOPT_POST, true);
                    curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($data, '', '&'));
                }
                $body = curl_exec($handle);
                $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
                if (!is_string($body) || strlen($body) > 5242880 || $status < 200 || $status >= 300) {
                    throw new \RuntimeException('MediaWiki HTTP request failed.');
                }
                $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($payload)) {
                    throw new \RuntimeException('Invalid MediaWiki API response.');
                }
                return $payload;
            };
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        $login = $transport($url . $separator . 'action=query&meta=tokens&type=login&format=json', null);
        $loginToken = $login['query']['tokens']['logintoken'] ?? null;
        if (!is_string($loginToken) || $loginToken === '') {
            throw new \RuntimeException('MediaWiki login token unavailable.');
        }

        $login = $transport($url, [
            'action' => 'login', 'lgname' => $username, 'lgpassword' => $password,
            'lgtoken' => $loginToken, 'format' => 'json',
        ]);
        if (($login['login']['result'] ?? null) !== 'Success') {
            throw new \RuntimeException('MediaWiki login failed.');
        }

        $csrf = $transport($url . $separator . 'action=query&meta=tokens&format=json', null);
        $token = $csrf['query']['tokens']['csrftoken'] ?? null;
        if (!is_string($token) || $token === '' || $token === '+\\') {
            throw new \RuntimeException('MediaWiki edit token unavailable.');
        }
        $result = $transport($url, [
            'action' => 'edit', 'title' => $title, 'text' => $text,
            'token' => $token, 'assert' => 'user', 'format' => 'json',
        ]);
        if (($result['edit']['result'] ?? null) !== 'Success') {
            throw new \RuntimeException('MediaWiki page update failed.');
        }

        if ($category !== null) {
            $categoryResult = $transport($url, [
                'action' => 'edit', 'title' => $category['title'], 'text' => $category['text'],
                'token' => $token, 'assert' => 'user', 'createonly' => '1', 'format' => 'json',
            ]);
            if (($categoryResult['edit']['result'] ?? null) !== 'Success'
                && ($categoryResult['error']['code'] ?? null) !== 'articleexists') {
                throw new \RuntimeException('MediaWiki season category creation failed.');
            }
        }

        return $result['edit'];
    }
}
