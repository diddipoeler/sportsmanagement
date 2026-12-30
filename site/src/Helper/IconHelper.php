<?php
/**
 * Native Joomla 5/6 frontend icon presentation.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

/** Render accessible, local Font Awesome icons without external assets. */
final class IconHelper
{
    /** Map semantic names to the Joomla Font Awesome icon set. */
    private const SYMBOLS = [
        'address' => 'map-marker-alt', 'phone' => 'phone', 'fax' => 'fax',
        'email' => 'envelope', 'website' => 'globe', 'person' => 'user',
        'staff' => 'user-tie', 'team' => 'users', 'club' => 'shield-alt',
        'birthday' => 'birthday-cake', 'calendar' => 'calendar-alt',
        'history' => 'history', 'clock' => 'clock', 'referee' => 'flag',
        'report' => 'file-alt', 'comment' => 'comment-alt', 'filter' => 'filter',
        'ranking' => 'list-ol', 'results' => 'list-alt', 'stats' => 'chart-bar',
        'id' => 'id-card', 'number' => 'hashtag', 'mobile' => 'mobile-alt',
        'previous' => 'arrow-left', 'next' => 'arrow-right',
        'matrix' => 'table', 'print' => 'print', 'excel' => 'file-excel',
        'mediawiki' => 'file-export', 'curve' => 'chart-line', 'home' => 'home',
        'search' => 'search', 'clear' => 'times', 'league' => 'trophy',
        'image' => 'image', 'published' => 'check', 'unpublished' => 'times',
        'edit' => 'edit', 'save' => 'save', 'rules' => 'book', 'joker' => 'star',
        'bracket' => 'sitemap', 'settings' => 'sliders-h', 'folder' => 'folder-open',
        'pdf' => 'file-pdf', 'help' => 'question-circle', 'info' => 'info-circle',
        'warning' => 'exclamation-triangle', 'tip' => 'lightbulb', 'draw' => 'equals',
        'away' => 'plane', 'hits' => 'eye', 'total' => 'calculator',
    ];

    /**
     * Render an icon with an optional accessible label for icon-only content.
     * @param string $name Semantic name from the fixed icon map.
     * @param string $accessibleLabel Optional screen-reader text.
     * @return string Safe icon HTML, or an empty string for unknown names.
     */
    public static function icon(string $name, string $accessibleLabel = ''): string
    {
        if (!isset(self::SYMBOLS[$name])) {
            return '';
        }

        $html = '<span class="fa fa-' . self::SYMBOLS[$name] . ' fa-fw" aria-hidden="true"></span>';
        if ($accessibleLabel !== '') {
            $html .= '<span class="visually-hidden">'
                . htmlspecialchars($accessibleLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        }

        return $html;
    }

    /**
     * Render a decorative icon next to a visible, escaped text label.
     * @param string $name Semantic name from the fixed icon map.
     * @param string $text Visible translated label.
     * @return string Safe labelled icon HTML.
     */
    public static function label(string $name, string $text): string
    {
        $icon = self::icon($name);

        return ($icon === '' ? '' : $icon . ' ')
            . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
