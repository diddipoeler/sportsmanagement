<?php
/**
 * Resolve local match report player pictures within the Joomla site root.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchPictureResolver
{
    /** Return the first existing local picture, preferring the team-specific image. */
    public static function choose(string $root, mixed $team, mixed $person, mixed $placeholder): string
    {
        foreach ([$team, $person, $placeholder] as $picture) {
            if ($picture !== $placeholder && self::exists($root, $picture)) {
                return $picture;
            }
        }
        return self::exists($root, $placeholder) ? $placeholder : '';
    }

    /** Check a site-relative image path without following links outside the site root. */
    public static function exists(string $root, mixed $picture): bool
    {
        if (!is_string($picture) || $picture === '' || strlen($picture) > 2048
            || preg_match('~[\x00-\x1f\x7f:\\\\?#%]~', $picture)
            || str_starts_with($picture, '/')
            || preg_match('~(?:^|/)\.\.?(?:/|$)~', $picture)) {
            return false;
        }
        $base = realpath($root);
        if ($base === false) {
            return false;
        }
        $file = realpath($base . DIRECTORY_SEPARATOR . $picture);
        return $file !== false && str_starts_with($file, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            && is_file($file);
    }
}
