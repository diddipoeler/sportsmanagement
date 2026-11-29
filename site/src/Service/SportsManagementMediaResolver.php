<?php
/**
 * Shared media base resolver for Joomla 5/6 SportsManagement frontend data.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) 2026 SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

final class SportsManagementMediaResolver
{
    /**
     * Select the image base belonging to the effective database connection.
     * A local fallback must retain the Joomla installation root, whereas
     * an external connection requires the configured external media server.
     * @param DatabaseInterface $database Effective data connection.
     * @param DatabaseInterface $fallback Original Joomla connection.
     * @return string Valid media base or an empty invalid external base.
     */
    public static function forConnection(DatabaseInterface $database, DatabaseInterface $fallback): string
    {
        if ($database === $fallback) {
            return rtrim((string) Uri::root(), '/') . '/';
        }

        return self::externalBase(
            ComponentHelper::getParams('com_sportsmanagement')->get('cfg_which_database_server', '')
        );
    }

    /**
     * Validate an external HTTP(S) media base without performing network I/O.
     * Rejects structured values, excessive length, control bytes, backslashes,
     * credentials, query strings and fragments before normalising the suffix.
     * @param mixed $raw Configured external image server.
     * @return string Validated base with trailing slash or an empty string.
     */
    public static function externalBase(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > 2048) {
            return '';
        }

        $server = trim($raw);
        $parts = parse_url($server);

        if (preg_match('/[\x00-\x20\x7F]/', $server)
            || str_contains($server, '\\')
            || filter_var($server, FILTER_VALIDATE_URL) === false
            || !is_array($parts)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            return '';
        }

        return rtrim($server, '/') . '/';
    }
}
