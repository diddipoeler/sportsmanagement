<?php
/**
 * Safe HTML attributes for match report timeline markers.
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

final class MatchTooltipFormatter
{
    /** Encode a complete tooltip or URL for use inside an HTML attribute. */
    public static function attribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Generate a tooltip image fragment with separately escaped attributes. */
    public static function image(string $url, string $width = 'auto', int $height = 0): string
    {
        $width = $width === 'auto' ? 'auto' : (string) max(0, (int) $width);
        return '<img src="' . self::attribute($url) . '" height="' . max(0, $height)
            . '" width="' . $width . '" />';
    }

    /** Escape tooltip text before combining it with trusted image and line-break markup. */
    public static function text(string $value): string
    {
        return self::attribute($value);
    }
}
