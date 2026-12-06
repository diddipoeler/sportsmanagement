<?php
/**
 * Joomla 5/6 remote image download helper.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Log\Log;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;

/**
 * Fetch remote images while rejecting local/private targets and unsafe redirects.
 */
final class RemoteImageDownloadHelper
{
    private const MAX_REDIRECTS = 3;
    private const REQUEST_TIMEOUT = 15;
    private const MAX_IMAGE_BYTES = 10485760;

    /**
     * Download a bounded public image into the permitted component image tree.
     *
     * Rejects disallowed URLs and destination paths before requesting remote
     * content, validates the response as an image, and writes only within the
     * SportsManagement database image directory. Caps the request budget
     * at ten MiB and logs only exception types, not remote connection data.
     *
     * @param string $url Remote HTTP(S) image URL.
     * @param string $absolutePath Destination within the component image folder.
     * @param int $maxBytes Maximum accepted response body length.
     * @return bool Whether a valid image was stored successfully.
     */
    public function download(string $url, string $absolutePath, int $maxBytes): bool
    {
        $maxBytes = min(self::MAX_IMAGE_BYTES, max(1, $maxBytes));

        if (!$this->isAllowedTargetPath($absolutePath) || $this->validateRemoteUrl($url) === null) {
            return false;
        }

        $body = $this->fetch($url, $maxBytes);

        if ($body === null || !$this->isAllowedImageData($body)) {
            return false;
        }

        $directory = dirname($absolutePath);

        try {
            if (!is_dir($directory) && !Folder::create($directory)) {
                return false;
            }

            return (bool) File::write($absolutePath, $body);
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ': image operation failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');

            return false;
        }
    }

    /**
     * Retrieve validated raster bytes for callers that determine the filename
     * from the detected image format rather than the remote URL.
     *
     * @param string $url Remote HTTP(S) image URL.
     * @return string|null Validated image bytes, or null on failure.
     */
    public function downloadBytes(string $url): ?string
    {
        $body = $this->fetch($url, self::MAX_IMAGE_BYTES);

        return $body !== null && $this->isAllowedImageData($body) ? $body : null;
    }

    /**
     * Store validated raster bytes in a new file without replacing existing media.
     *
     * Checks the destination and actual image format before exclusively opening
     * the file. An incomplete write is removed, leaving existing files untouched.
     *
     * @param string $absolutePath Destination within the component image tree.
     * @param string $body Previously downloaded raster bytes.
     * @return bool Whether the complete image was written.
     */
    public function storeNewImage(string $absolutePath, string $body): bool
    {
        if (strlen($body) > self::MAX_IMAGE_BYTES || !$this->isAllowedImageData($body)
            || !$this->isAllowedTargetPath($absolutePath)) {
            return false;
        }

        $info = @getimagesizefromstring($body);
        $extensions = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/gif' => ['gif'],
            'image/webp' => ['webp'],
        ];
        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        if (!in_array($extension, $extensions[$info['mime'] ?? ''] ?? [], true)) {
            return false;
        }

        $handle = null;
        $created = false;
        $complete = false;

        try {
            $directory = dirname($absolutePath);

            if (!is_dir($directory) && !Folder::create($directory)) {
                return false;
            }

            if (!$this->isAllowedTargetPath($absolutePath)) {
                return false;
            }

            $handle = @fopen($absolutePath, 'xb');

            if ($handle === false) {
                return false;
            }

            $created = true;
            $length = strlen($body);
            $offset = 0;

            while ($offset < $length) {
                $written = @fwrite($handle, substr($body, $offset, 65536));

                if ($written === false || $written === 0) {
                    return false;
                }

                $offset += $written;
            }

            $complete = fflush($handle);

            return $complete;
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ': image write failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');

            return false;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }

            if ($created && !$complete) {
                @unlink($absolutePath);
            }
        }
    }

    /**
     * Fetch a remote image with bounded redirects and response size.
     *
     * Validates every redirected URL and checks both advertised content length
     * and actual response size. Transport failures are logged internally
     * without exposing response, proxy or connection details.
     *
     * @param string $url Validated initial image URL.
     * @param int $maxBytes Maximum number of bytes accepted.
     * @return string|null Downloaded image bytes or null on failure.
     */
    private function fetch(string $url, int $maxBytes): ?string
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $currentUrl = $url;

        try {
            for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
                $parts = $this->validateRemoteUrl($currentUrl);

                if ($parts === null) {
                    return null;
                }

                $response = $this->requestPinned($currentUrl, $parts, $maxBytes);

                if ($response === null) {
                    return null;
                }

                if (in_array($response['status'], [301, 302, 303, 307, 308], true)) {
                    if ($redirects === self::MAX_REDIRECTS || count($response['locations']) !== 1) {
                        return null;
                    }

                    $maxBytes -= strlen($response['body']);
                    if ($maxBytes <= 0) {
                        return null;
                    }

                    $currentUrl = $this->resolveRedirect($currentUrl, $response['locations'][0]);
                    if ($currentUrl === null) {
                        return null;
                    }
                    continue;
                }

                return $response['status'] === 200 && $response['body'] !== ''
                    ? $response['body'] : null;
            }
        } catch (\Throwable $e) {
            Log::add(__METHOD__ . ': image request failed (' . get_class($e) . ').', Log::WARNING, 'jsmerror');
        }

        return null;
    }

    /**
     * Connect directly to a previously validated public address, retaining
     * the original hostname for HTTPS certificate verification.
     * Enforce the body and header limits during transfer; do not use proxies
     * or automatic redirects, and fail closed if cURL cannot apply the options.
     *
     * @param string $url Validated URL.
     * @param array $parts Validated URL parts including public addresses.
     * @param int $maxBytes Remaining response body budget.
     * @return array|null HTTP status, response body and redirect headers.
     */
    private function requestPinned(string $url, array $parts, int $maxBytes): ?array
    {
        $host = $parts['host'];
        $address = $parts['addresses'][0];
        $port = $parts['scheme'] === 'https' ? 443 : 80;
        $body = '';
        $locations = [];
        $headerBytes = 0;
        $handle = curl_init($url);

        if ($handle === false) {
            return null;
        }

        try {
            $options = [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_NOPROXY => '*',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => self::REQUEST_TIMEOUT,
                CURLOPT_TIMEOUT => self::REQUEST_TIMEOUT,
                CURLOPT_HTTPHEADER => ['Accept: image/*', 'Accept-Encoding: identity'],
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, $maxBytes): int {
                    if (strlen($chunk) > $maxBytes - strlen($body)) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$locations, &$headerBytes, $maxBytes): int {
                    $headerBytes += strlen($line);
                    if ($headerBytes > 65536) {
                        return 0;
                    }
                    if (str_starts_with($line, 'HTTP/')) {
                        $locations = [];
                    }
                    if (stripos($line, 'Content-Length:') === 0) {
                        $length = trim(substr($line, 15));
                        if (!ctype_digit($length) || (float) $length > $maxBytes) {
                            return 0;
                        }
                    }
                    if (stripos($line, 'Location:') === 0) {
                        $locations[] = ltrim(rtrim(substr($line, 9), "\r\n"), ' ');
                    }
                    return strlen($line);
                },
            ];

            if (filter_var($host, FILTER_VALIDATE_IP) === false) {
                $ip = str_contains($address, ':') ? '[' . $address . ']' : $address;
                $options[CURLOPT_RESOLVE] = [$host . ':' . $port . ':' . $ip];
            }

            if (!curl_setopt_array($handle, $options) || curl_exec($handle) !== true) {
                return null;
            }

            $connected = curl_getinfo($handle, CURLINFO_PRIMARY_IP);
            if (!is_string($connected) || inet_pton($connected) !== inet_pton($address)) {
                return null;
            }

            return [
                'status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'body' => $body,
                'locations' => $locations,
            ];
        } finally {
            curl_close($handle);
        }
    }

    /**
     * Parse and validate a remote HTTP(S) URL before issuing a request.
     *
     * Restricts transport schemes and ports, rejects credentials and control
     * characters, and checks that the resolved host has public addresses.
     *
     * @param string $url Potential remote image URL.
     * @return array<string,mixed>|null Parsed URL parts or null if unsafe.
     */
    private function validateRemoteUrl(string $url): ?array
    {
        if ($url === ''
            || strlen($url) > 2048
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7F]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if (!in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return null;
        }

        $expectedPort = $scheme === 'https' ? 443 : 80;

        if (isset($parts['port']) && (int) $parts['port'] !== $expectedPort) {
            return null;
        }

        $addresses = $this->publicHostAddresses($host);
        if ($addresses === []) {
            return null;
        }
        $parts['addresses'] = $addresses;

        $parts['scheme'] = $scheme;
        $parts['host'] = $host;

        return $parts;
    }

    /**
     * Verify that a DNS name or IP address resolves only to public networks.
     *
     * Rejects local hostnames, malformed DNS labels, private addresses and
     * reserved networks, including resolved IPv4 and IPv6 results.
     *
     * @param string $host Hostname or numeric IP address from a remote URL.
     * @return array<string> Public addresses, or an empty array if any address is unsafe.
     */
    private function publicHostAddresses(string $host): array
    {
        if (str_ends_with($host, '.')) {
            return [];
        }
        $host = strtolower($host);

        if ($host === '' || strlen($host) > 253 || str_contains($host, "\0")) {
            return [];
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host) ? [$host] : [];
        }

        foreach (['localhost', 'localdomain', 'local', 'internal', 'lan', 'home', 'home.arpa'] as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return [];
            }
        }

        if (!str_contains($host, '.') || !preg_match('/^[a-z0-9.-]+$/i', $host)
            || !preg_match('/\.[a-z][a-z0-9-]*$/iD', $host)) {
            return [];
        }

        foreach (explode('.', $host) as $label) {
            if ($label === ''
                || strlen($label) > 63
                || str_starts_with($label, '-')
                || str_ends_with($label, '-')) {
                return [];
            }
        }

        $addresses = [];
        $ipv4 = @gethostbynamel($host);

        if (is_array($ipv4)) {
            $addresses = array_merge($addresses, $ipv4);
        }

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);

            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record['ip'])) {
                        $addresses[] = (string) $record['ip'];
                    }

                    if (!empty($record['ipv6'])) {
                        $addresses[] = (string) $record['ipv6'];
                    }
                }
            }
        }

        $addresses = array_values(array_unique($addresses));

        if ($addresses === []) {
            return [];
        }

        foreach ($addresses as $address) {
            if (!$this->isPublicIp($address)) {
                return [];
            }
        }

        return $addresses;
    }

    /**
     * Determine whether an IP address belongs to an allowed public network.
     *
     * Applies PHP address flags and additional shared-network exclusions
     * before permitting external image retrieval.
     *
     * @param string $address IPv4 or IPv6 address to check.
     * @return bool Whether the address is accepted as public.
     */
    private function isPublicIp(string $address): bool
    {
        if (filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false) {
            return false;
        }

        if (defined('FILTER_FLAG_GLOBAL_RANGE')
            && filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $octets = array_map('intval', explode('.', $address));

            if ($octets[0] === 0 || $octets[0] >= 224
                || ($octets[0] === 100 && $octets[1] >= 64 && $octets[1] <= 127)
                || ($octets[0] === 198 && in_array($octets[1], [18, 19], true))) {
                return false;
            }
        } else {
            $packed = inet_pton($address);
            if ($packed === false || (ord($packed[0]) & 0xe0) !== 0x20
                || str_starts_with($packed, hex2bin('2002'))
                || str_starts_with($packed, hex2bin('20010000'))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolve and validate a redirect from a remote image response.
     *
     * Supports absolute, scheme-relative and path-relative locations while
     * rejecting control characters and unsafe destinations. Validates the
     * original Location header before any whitespace normalization.
     *
     * @param string $baseUrl Previous verified request URL.
     * @param string $location HTTP Location header from the remote response.
     * @return string|null Fully resolved allowed URL, or null if invalid.
     */
    private function resolveRedirect(string $baseUrl, string $location): ?string
    {
        // HTTP Location is untrusted input, including its surrounding bytes.
        // Do not silently make an invalid redirect valid by trimming it.
        if (preg_match('/[\\x00-\\x20\\x7F]/', $location) === 1) {
            return null;
        }

        if ($location === ''
            || str_contains($location, '\\')
            || preg_match('/[\x00-\x20\x7F]/', $location)) {
            return null;
        }

        $fragmentPosition = strpos($location, '#');

        if ($fragmentPosition !== false) {
            $location = substr($location, 0, $fragmentPosition);
        }

        if ($location === '') {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $this->validateRemoteUrl($location) !== null ? $location : null;
        }

        $base = $this->validateRemoteUrl($baseUrl);

        if ($base === null) {
            return null;
        }

        $scheme = (string) $base['scheme'];
        $host = (string) $base['host'];
        $hostForUrl = str_contains($host, ':') ? '[' . $host . ']' : $host;
        $port = isset($base['port']) ? ':' . (int) $base['port'] : '';
        $origin = $scheme . '://' . $hostForUrl . $port;

        if (str_starts_with($location, '//')) {
            $resolved = $scheme . ':' . $location;
        } else {
            $basePath = (string) ($base['path'] ?? '/');
            $basePath = $basePath !== '' ? $basePath : '/';

            if (str_starts_with($location, '?')) {
                $resolved = $origin . $basePath . $location;
            } elseif (str_starts_with($location, '/')) {
                $resolved = $origin . $location;
            } else {
                $slashPosition = strrpos($basePath, '/');
                $directory = $slashPosition === false ? '/' : substr($basePath, 0, $slashPosition + 1);
                $resolved = $origin . $directory . $location;
            }
        }

        return $this->validateRemoteUrl($resolved) !== null ? $resolved : null;
    }

    /**
     * Confirm the downloaded response has an allowed raster image format.
     *
     * Inspects actual image bytes rather than trusting HTTP content-type
     * headers, and permits only JPEG, PNG, GIF and WebP images.
     *
     * @param string $body Remote response body.
     * @return bool Whether the bytes describe an allowed image.
     */
    private function isAllowedImageData(string $body): bool
    {
        $info = @getimagesizefromstring($body);

        return $info !== false
            && in_array(
                strtolower((string) ($info['mime'] ?? '')),
                ['image/gif', 'image/jpeg', 'image/png', 'image/webp'],
                true
            );
    }

    /**
     * Check that an image destination stays inside the component image tree.
     *
     * Rejects traversal segments, symbolic-link path components and
     * unsupported image filename extensions before writing any data.
     *
     * @param string $absolutePath Absolute filesystem destination path.
     * @return bool Whether the destination is permitted for image storage.
     */
    private function isAllowedTargetPath(string $absolutePath): bool
    {
        $normalised = str_replace('\\', '/', $absolutePath);
        $root = rtrim(str_replace('\\', '/', JPATH_ROOT), '/')
            . '/images/com_sportsmanagement/database/';

        if ($normalised === ''
            || str_contains($normalised, "\0")
            || !str_starts_with($normalised, $root)) {
            return false;
        }

        foreach (explode('/', substr($normalised, strlen($root))) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        // A lexical prefix check is not enough: a symbolic link within
        // images/com_sportsmanagement/database can point outside the allowed
        // directory and turn an image import into an arbitrary file write.
        $cursor = rtrim(str_replace(chr(92), '/', JPATH_ROOT), '/');

        foreach (explode('/', substr($normalised, strlen($cursor) + 1)) as $segment) {
            $cursor .= '/' . $segment;

            if (is_link($cursor)) {
                return false;
            }
        }

        $extension = strtolower((string) pathinfo($normalised, PATHINFO_EXTENSION));

        return in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }
}
