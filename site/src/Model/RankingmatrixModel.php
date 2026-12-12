<?php
/**
 * SportsManagement Joomla 5/6 native implementation.
 * @version 5.6.0
 * @author SportsManagement contributors
 * @copyright Copyright (C) SportsManagement contributors
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
namespace Diddipoeler\Component\SportsManagement\Site\Model;
\defined('_JEXEC') or die;

/** Shared project-scoped ranking and matrix data. */
final class RankingmatrixModel extends ResultsrankingmatrixModel
{
    /**
     * Keep the cross-table complete even when the ranking selects a round.
     * @return bool Always true for the ranking and matrix combination.
     */
    protected function usesFullSeasonMatrix(): bool
    {
        return true;
    }
}
