<?php
/**
 * Native Joomla 5/6 result receipt presentation for historical prediction callers.
 *
 * @version    5.6.0
 * @author     diddipoeler
 * @copyright  Copyright (C) diddipoeler
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Service;

\defined('_JEXEC') or die;

use Diddipoeler\Component\SportsManagement\Site\Helper\CountryPresentationHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

final class PredictionResultReceiptService
{
    /**
     * Render results, submitted tips, points, optional statistics and help.
     * The caller supplies only the fixtures of the authorised member/project/round.
     *
     * @param object $project Selected prediction project.
     * @param array $matches Prepared native prediction entry fixtures.
     * @param array $config Effective prediction entry configuration.
     * @param callable $score Native points calculation.
     * @param callable $help Native help-text renderer.
     * @return string HTML email body.
     */
    public function render(object $project, array $matches, array $config, callable $score, callable $help): string
    {
        $mode = (int) ($project->mode ?? 0);
        $separator = self::escape($config['seperator'] ?? ':');
        $body = '<h3>' . self::escape($project->projectName ?? '') . '</h3><table><thead><tr>';
        foreach ([
            'DATE_TIME', 'MATCH', 'RESULT', 'YOURS', 'POINTS',
        ] as $label) {
            $body .= '<th>' . self::escape(Text::_('COM_SPORTSMANAGEMENT_PRED_ENTRY_' . $label)) . '</th>';
        }
        $body .= '</tr></thead><tbody>';
        $totalPoints = 0;

        foreach ($matches as $match) {
            $result = clone $match;
            // The common scoring service expects the historical round field.
            $result->matchRoundId = (int) ($match->round_id ?? 0);
            $points = (int) $score($project, $result);
            $totalPoints += $points;
            $actual = self::escape($match->team1_result_decision ?? $match->team1_result ?? '-')
                . $separator . self::escape($match->team2_result_decision ?? $match->team2_result ?? '-');
            $tip = $mode === 0
                ? self::escape($match->tipp_home ?? '-') . $separator . self::escape($match->tipp_away ?? '-')
                : self::escape($match->tipp ?? '-');

            $body .= '<tr><td>' . self::escape($match->display_match_date ?? $match->match_date ?? '')
                . '</td><td>' . $this->team($match, 'home', $config) . ' – ' . $this->team($match, 'away', $config)
                . '</td><td>' . $actual . '</td><td>' . $tip . '</td><td>' . $points . '</td></tr>';

            // The entry model already hides other members' tendencies before
            // the deadline. Never fetch unrestricted counts from a mail view.
            $stats = $match->tendency ?? [];
            $total = max(0, (int) ($stats['total'] ?? 0));
            if (!empty($config['show_tipp_tendence']) && $total > 0) {
                $body .= '<tr><td colspan="5">';
                foreach (['home' => 'HOME_WIN', 'draw' => 'DRAW', 'away' => 'GUEST_WIN'] as $side => $label) {
                    $count = max(0, (int) ($stats[$side] ?? 0));
                    $body .= self::escape(Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_PERCENT_' . $label, round($count * 100 / $total, 2), $count)) . '<br>';
                }
                $body .= '</td></tr>';
            }
        }

        $body .= '<tr><td colspan="4"></td><td>'
            . self::escape(Text::sprintf('COM_SPORTSMANAGEMENT_PRED_ENTRY_TOTAL_POINTS_COUNT', $totalPoints))
            . '</td></tr></tbody></table>';
        if (in_array((int) ($config['show_help'] ?? 3), [1, 2], true)) {
            $body .= $help($mode);
        }

        return '<html><body>' . $body . '</body></html>';
    }

    /** Format a team name and an optional existing site image or country flag. */
    private function team(object $match, string $side, array $config): string
    {
        $name = self::escape($match->{$side . '_display_name'} ?? $match->{$side . '_name'} ?? '');
        $choice = (string) ($config['show_logo_small'] ?? '');
        if ($choice === '2') {
            if (!class_exists(CountryPresentationHelper::class)) {
                require_once __DIR__ . '/../Helper/CountryPresentationHelper.php';
            }
            return CountryPresentationHelper::flag((string) ($match->{$side . '_country'} ?? '')) . ' ' . $name;
        }

        if ($choice === '1') {
            $path = (string) ($match->{$side . '_logo_small'} ?? '');
        } else {
            $path = (string) ($match->{$side . '_logo'} ?? '');
        }
        if ($choice === '1' || in_array($choice, ['logo_small', 'logo_middle', 'logo_big'], true)) {
            $path = ltrim($path, '/');
            if (!str_starts_with($path, 'images/') || str_contains($path, '..')
                || str_contains($path, chr(92)) || str_contains($path, '%')
                || preg_match('/[\x00-\x1f\x7f?#]/', $path)
                || !is_file(JPATH_SITE . '/' . $path)) {
                $path = 'images/com_sportsmanagement/database/placeholders/placeholder_small.gif';
            }
            $name = '<img src="' . self::escape(rtrim(Uri::root(), '/') . '/' . $path)
                . '" alt="" height="20"> ' . $name;
        }

        return $name;
    }

    /** Escape database values and translated text before inserting them into HTML. */
    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
