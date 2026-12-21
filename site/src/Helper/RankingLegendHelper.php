<?php
/**
 * Native presentation helper for the historical ranking colour legend markup.
 *
 * @version    5.6.0
 * @author     SportsManagement contributors
 * @copyright  Copyright (C) SportsManagement contributors
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Helper;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Service\RankingColorRules;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

final class RankingLegendHelper
{
    /**
     * Render ranking colour cells or separate division rows using explicit project context.
     * Retain the old table markup while tolerating missing divisions and project state.
     *
     * @param mixed $colors Stored ranking colour rules.
     * @param mixed $divisions Optional division data from the view.
     * @param mixed $project Current project metadata, if available.
     * @param bool $showFavorite Whether the favorite-team legend should be included.
     * @return string Escaped ranking legend markup.
     */
    public static function render(mixed $colors, mixed $divisions = null, mixed $project = null, bool $showFavorite = true): string
    {
        if (!class_exists(RankingPresentationHelper::class)) {
            require_once __DIR__ . '/RankingPresentationHelper.php';
        }
        if (!class_exists(RankingColorRules::class)) {
            require_once dirname(__DIR__) . '/Service/RankingColorRules.php';
        }

        $colors = is_array($colors) ? $colors : [];
        if ($showFavorite && is_object($project) && !empty($project->fav_team)) {
            $colors[] = [
                'color' => $project->fav_team_color ?? '',
                'description' => Text::_('COM_SPORTSMANAGEMENT_RANKING_FAVTEAM'),
            ];
        }

        if (!is_iterable($divisions)) {
            return self::cells($colors);
        }

        $html = '';
        $hasDivision = false;
        foreach ($divisions as $division) {
            $hasDivision = true;
            if (!is_object($division) || !is_string($division->rankingparams ?? null)) {
                continue;
            }

            $html .= '<tr><td align="center" style=""><b>' . self::escape($division->name ?? '') . '</b>&nbsp;</td>';
            $html .= self::cells(self::divisionColors($division->rankingparams)) . '</tr>';
        }

        return $hasDivision ? $html : self::cells($colors);
    }

    /**
     * Decode the historic per-division registry, ignoring malformed optional rules.
     * @param string $serialized Saved division registry JSON.
     * @return array Structured legacy colour ranges.
     */
    private static function divisionColors(string $serialized): array
    {
        try {
            $registry = new Registry();
            $registry->loadString($serialized);
            $rules = $registry->toArray()['rankingparams'] ?? [];
            if (!is_array($rules)) {
                return [];
            }

            $rows = [];
            foreach ($rules as $rule) {
                if (!is_array($rule) || count($rule) !== 4
                    || count(array_filter($rule, 'is_scalar')) !== 4) {
                    break;
                }
                $rows[] = implode(',', $rule);
            }

            return RankingColorRules::legacy(implode(';', $rows));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Build escaped table cells using the same CSS colour validation as native rankings.
     * @param array $colors Colour and description records.
     * @return string Legacy legend cell markup.
     */
    private static function cells(array $colors): string
    {
        $html = '';
        foreach ($colors as $row) {
            if (!is_array($row) || !is_scalar($row['description'] ?? null)
                || trim((string) $row['description']) === '') {
                continue;
            }
            $color = RankingPresentationHelper::safeColor(is_scalar($row['color'] ?? null) ? (string) $row['color'] : '');
            $html .= '<td align="center" style="background-color:' . self::escape($color) . ';"><b>'
                . self::escape($row['description']) . '</b>&nbsp;</td>';
        }

        return $html;
    }

    /**
     * Escape imported or translated text before it is inserted into the legend.
     * @param mixed $text Raw project, division or legend text.
     * @return string Safe markup text.
     */
    private static function escape(mixed $text): string
    {
        return htmlspecialchars(is_scalar($text) ? (string) $text : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
