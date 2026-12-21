<?php
/**
 * Native Joomla 5/6 layout selection and panel normalization.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

/** Shared validation for plain, tabbed and accordion frontend layouts. */
final class LayoutPanelHelper
{
    /**
     * Resolve a supported display mode without loading arbitrary template names.
     */
    public static function layout(mixed $value): string
    {
        return is_string($value) && in_array($value, ['no_tabs', 'show_tabs', 'show_slider'], true)
            ? $value : 'no_tabs';
    }

    /**
     * Order configured player panels without overwriting equal sort positions.
     * PHP's stable sort retains the original declaration order for equal keys.
     *
     * @param array $entries Panel records including their configured order.
     * @return array Ordered panel records.
     */
    public static function ordered(array $entries): array
    {
        usort($entries, static fn (array $a, array $b): int => (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0));
        return $entries;
    }

    /**
     * Normalize both historical label-to-template maps and structured panel records.
     * Reject malformed names before passing them to Joomla loadTemplate().
     * Preserve historical hash identifiers and add a suffix for repeated panels.
     *
     * @param mixed $output View's configured panel collection.
     * @param string $prefix Identifier prefix chosen by the trusted layout.
     * @return array<int,array{template:string,text:string,id:string}> Valid panels in display order.
     */
    public static function panels(mixed $output, string $prefix = 'jsm-panel-'): array
    {
        if (!is_array($output)) {
            return [];
        }

        $panels = [];
        $counts = [];
        foreach ($output as $key => $entry) {
            $template = is_array($entry) ? ($entry['template'] ?? null) : $entry;
            $text = is_array($entry) ? ($entry['text'] ?? $key) : $key;
            if (!is_string($template) || preg_match('/^[a-zA-Z0-9_]+$/D', $template) !== 1
                || (!is_string($text) && !is_int($text))) {
                continue;
            }

            $text = (string) $text;
            $base = $prefix . substr(sha1($text . '|' . $template), 0, 12);
            $counts[$base] = ($counts[$base] ?? 0) + 1;
            $panels[] = [
                'template' => $template,
                'text' => $text,
                'id' => $base . ($counts[$base] > 1 ? '-' . $counts[$base] : ''),
            ];
        }

        return $panels;
    }

    /**
     * Escape configured HTML classes or labels, using a safe fallback for malformed values.
     */
    public static function escape(mixed $value, string $fallback = ''): string
    {
        return htmlspecialchars(is_string($value) ? $value : $fallback, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
