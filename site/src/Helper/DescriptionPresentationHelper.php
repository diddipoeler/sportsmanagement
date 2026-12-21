<?php
/**
 * Native Joomla 5/6 description selection and rendering.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/** Render stored, editor-authored descriptions through Joomla content plugins. */
final class DescriptionPresentationHelper
{
    /**
     * Return a nonblank stored description without casting unexpected values.
     * Preserve the original formatting and content plugin placeholders.
     */
    public static function text(mixed $value): string
    {
        return is_string($value) && trim($value) !== '' ? $value : '';
    }

    /**
     * Choose the first usable description in project-specific fallback order.
     */
    public static function first(mixed ...$values): string
    {
        foreach ($values as $value) {
            $text = self::text($value);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * Join nonempty project and master-data notes without introducing blank lines.
     */
    public static function join(mixed ...$values): string
    {
        return implode('<br />', array_filter(array_map(self::text(...), $values), static fn (string $text): bool => $text !== ''));
    }

    /**
     * Render a labelled, responsive content section using Joomla content preparation.
     * Escape presentation attributes and translated headings, but retain the
     * administratively authored rich text as returned by Joomla's content plugins.
     * Preserve the historical optional slash handling for older person/team notes.
     *
     * @param string $id Existing layout anchor.
     * @param string $heading Translation key for the visible section heading.
     * @param mixed $description Stored rich text.
     * @param mixed $rowClass Configured CSS classes, if supplied.
     * @param bool $legacyUnslash Retain the former stripslashes rendering behavior.
     * @return string Empty for missing descriptions, otherwise native HTML.
     */
    public static function render(string $id, string $heading, mixed $description, mixed $rowClass = '', bool $legacyUnslash = false): string
    {
        $description = self::text($description);
        if ($description === '') {
            return '';
        }

        $prepared = (string) HTMLHelper::_('content.prepare', $description);
        if ($legacyUnslash) {
            $prepared = stripslashes($prepared);
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $classes = trim((is_string($rowClass) ? $rowClass : '') . ' table-responsive jsm-description mb-3');
        return '<section class="' . $escape($classes) . '" id="' . $escape($id) . '">'
            . '<h2 class="h5">' . $escape(Text::_($heading)) . '</h2>'
            . '<div class="personinfo">' . $prepared . '</div></section>';
    }
}
